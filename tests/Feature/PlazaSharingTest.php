<?php

namespace Tests\Feature;

use App\Models\Cloud;
use App\Models\User;
use App\Services\WechatContentSecurityService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

final class PlazaSharingTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'features.social_enabled' => true,
            'database.default' => 'plaza_test',
            'database.connections.plaza_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        foreach (['*create_users_table', '*create_clouds_table', '*add_is_public_to_clouds_table',
            '*add_sec_check_fields_to_clouds_table', '*add_plaza_fields_to_clouds_table'] as $name) {
            (require glob(database_path("migrations/$name.php"))[0])->up();
        }
        Storage::fake('public');
        $this->owner = User::create(['openid' => 'owner']);
        $this->actingAs($this->owner, 'api');
    }

    private function record(array $attributes = []): Cloud
    {
        return Cloud::create($attributes + [
            'user_id' => $this->owner->id, 'image_path' => 'sky.jpg', 'mood' => 3,
            'mood_label' => '私有标签', 'note' => '私人日志', 'collect_date' => '2026-07-14',
            'location_lat' => 41.8, 'location_lng' => 123.4,
            'sec_check_status' => 'pass',
        ]);
    }

    public function test_owner_can_publish_edit_clear_and_hide_without_changing_private_data(): void
    {
        $this->mock(WechatContentSecurityService::class, function (MockInterface $mock) {
            $mock->shouldReceive('checkText')->twice()->withArgs(
                fn ($text, $openid, $scene) => in_array($text, ['晚霞', '云海'], true) && $openid === 'owner' && $scene === 4
            )->andReturn(['ok' => true, 'suggest' => 'pass']);
        });
        $cloud = $this->record();
        $url = "/api/v1/clouds/{$cloud->id}/visibility";
        $detail = "/api/v1/clouds/public/{$cloud->id}";
        $this->postJson($url, ['is_public' => true, 'public_caption' => ' 晚霞 ', 'public_mood' => 5])
            ->assertOk()->assertJsonPath('data.public_caption', '晚霞')->assertJsonPath('data.mood', 3);
        $this->assertSame('私人日志', $cloud->fresh()->note);
        $this->assertSame(5, $cloud->fresh()->public_mood);

        $visitor = User::create(['openid' => 'visitor']);
        $this->actingAs($visitor, 'api');
        $this->patchJson($url, ['is_public' => true, 'public_caption' => '冒用'])->assertNotFound();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.public_caption', '晚霞')
            ->assertJsonPath('data.mood', 5)->assertJsonPath('data.mood_label', '超开心')
            ->assertJsonMissingPath('data.note')->assertJsonMissingPath('data.location_lat')
            ->assertJsonMissingPath('data.location_lng')->assertJsonMissingPath('data.user_id');
        $this->getJson('/api/v1/clouds/public?mood=5')->assertOk()->assertJsonPath('data.items.0.public_caption', '晚霞')
            ->assertJsonMissingPath('data.items.0.note')->assertJsonMissingPath('data.items.0.location_lat');
        $this->getJson('/api/v1/clouds/public?mood=3')->assertJsonCount(0, 'data.items');
        $this->actingAs($this->owner, 'api');
        $this->patchJson($url, ['is_public' => true, 'public_caption' => '云海'])->assertOk();
        $this->getJson($detail)->assertJsonPath('data.public_caption', '云海')->assertJsonPath('data.mood', 5);
        $this->patchJson($url, ['is_public' => true, 'public_caption' => '  ', 'public_mood' => null])->assertOk();
        $this->getJson('/api/v1/clouds/public?mood=3')->assertJsonPath('data.items.0.public_caption', null)
            ->assertJsonPath('data.items.0.mood_label', '平静');
        $this->patchJson($url, ['is_public' => false])->assertOk();
        $this->getJson($detail)->assertNotFound();
    }

    public function test_unapproved_or_invalid_edits_leave_previous_public_version_intact(): void
    {
        $cloud = $this->record(['is_public' => true, 'public_caption' => '原文']);
        $url = "/api/v1/clouds/{$cloud->id}/visibility";
        $this->mock(WechatContentSecurityService::class, function (MockInterface $mock) {
            $mock->shouldReceive('checkText')->times(3)->andReturn(
                ['ok' => false, 'suggest' => 'review'], ['ok' => false, 'suggest' => 'error'], ['ok' => true, 'suggest' => 'skipped']
            );
        });
        foreach ([400, 503, 503] as $status) {
            $this->patchJson($url, ['is_public' => true, 'public_caption' => '未通过', 'public_mood' => 1])->assertStatus($status);
        }
        $this->patchJson($url, ['is_public' => true, 'public_caption' => str_repeat('云', 161), 'public_mood' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors(['public_caption', 'public_mood']);
        $this->assertSame('原文', $cloud->fresh()->public_caption);
        $this->assertNull($cloud->fresh()->public_mood);
    }

    public function test_upload_checks_image_before_saving_and_publishes_only_after_image_passes(): void
    {
        $this->mock(WechatContentSecurityService::class, function (MockInterface $mock) {
            $mock->shouldReceive('checkText')->once()->with('落日', 'owner', 4)->andReturn(['ok' => true, 'suggest' => 'pass']);
            $mock->shouldReceive('checkImage')->twice()->andReturn(['ok' => true, 'suggest' => 'pass']);
        });
        $payload = ['mood' => '2', 'public_caption' => '落日', 'public_mood' => '4'];
        $this->postJson('/api/v1/clouds/upload', $payload + [
            'collect_date' => '2026-06-11', 'is_public' => '1', 'image' => UploadedFile::fake()->image('sun.jpg'),
        ])->assertOk()->assertJsonPath('data.public_caption', '落日')->assertJsonPath('data.public_mood', 4)
            ->assertJsonPath('data.sec_check_status', 'pass');
        $this->getJson('/api/v1/clouds/public?mood=4')->assertJsonCount(1, 'data.items');
        $this->postJson('/api/v1/clouds/upload', $payload + [
            'collect_date' => '2026-06-12', 'is_public' => '0', 'image' => UploadedFile::fake()->image('sky.jpg'),
        ])->assertOk()->assertJsonPath('data.public_caption', null)->assertJsonPath('data.public_mood', null);
        $this->assertSame(2, $this->owner->fresh()->total_days);
        foreach (Cloud::all() as $cloud) {
            Storage::disk('public')->assertExists($cloud->image_path);
        }
    }

    public function test_upload_stays_private_when_the_client_still_requests_sharing_after_shutdown(): void
    {
        (require glob(database_path('migrations/*create_settings_table.php'))[0])->up();
        app(\App\Services\FeatureFlagService::class)->setSocialEnabled(false);
        $this->mock(WechatContentSecurityService::class, function (MockInterface $mock) {
            $mock->shouldReceive('checkImage')->once()->andReturn(['ok' => true, 'suggest' => 'skipped']);
        });
        $this->postJson('/api/v1/clouds/upload', [
            'collect_date' => '2026-06-11', 'mood' => '2', 'is_public' => '1',
            'public_caption' => '落日', 'public_mood' => '4', 'image' => UploadedFile::fake()->image('sun.jpg'),
        ])->assertOk()->assertJsonPath('data.is_public', false);
        $this->assertDatabaseHas('clouds', [
            'user_id' => $this->owner->id, 'is_public' => false, 'public_caption' => null, 'public_mood' => null,
            'sec_check_status' => 'skipped',
        ]);
    }

    public function test_upload_does_not_save_or_increment_user_when_image_check_fails(): void
    {
        $this->mock(WechatContentSecurityService::class, function (MockInterface $mock) {
            $mock->shouldReceive('checkImage')->once()->andReturn([
                'ok' => false, 'suggest' => 'risky', 'message' => '图片未通过安全审核，请更换图片后重试',
            ]);
        });

        $this->postJson('/api/v1/clouds/upload', [
            'collect_date' => '2026-06-11', 'mood' => '2', 'image' => UploadedFile::fake()->image('blocked.jpg'),
        ])->assertStatus(400)->assertJsonPath('msg', '图片未通过安全审核，请更换图片后重试');

        $this->assertDatabaseCount('clouds', 0);
        $this->assertSame(0, $this->owner->fresh()->total_days);
    }

    public function test_bulk_share_never_copies_notes_and_excludes_blocked_photos(): void
    {
        $this->record();
        $blocked = $this->record(['collect_date' => '2026-06-12', 'sec_check_status' => 'risky']);
        $this->postJson('/api/v1/clouds/batch-share', ['scope' => 'all'])->assertOk()->assertJsonPath('data.updated_count', 1);
        $this->getJson('/api/v1/clouds/public')->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.public_caption', null)->assertJsonMissingPath('data.items.0.note');
        $this->patchJson("/api/v1/clouds/{$blocked->id}/visibility", ['is_public' => true])->assertStatus(400);
    }
}
