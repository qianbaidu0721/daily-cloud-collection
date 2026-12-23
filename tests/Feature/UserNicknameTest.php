<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;

final class UserNicknameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'nickname_test',
            'database.connections.nickname_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        (require glob(database_path('migrations/*create_users_table.php'))[0])->up();
    }

    public function test_default_nickname_has_a_stable_unique_numeric_suffix(): void
    {
        $first = User::create(['openid' => 'nickname-one']);
        $second = User::create(['openid' => 'nickname-two']);

        $this->assertSame('云朵旅人'.str_pad((string) $first->id, 6, '0', STR_PAD_LEFT), $first->resolvedNickname());
        $this->assertSame('云朵旅人'.str_pad((string) $second->id, 6, '0', STR_PAD_LEFT), $second->resolvedNickname());
        $this->assertNotSame($first->resolvedNickname(), $second->resolvedNickname());
    }

    public function test_profile_response_uses_the_unique_default_and_custom_names_are_preserved(): void
    {
        $user = User::create(['openid' => 'nickname-profile']);
        $this->actingAs($user, 'api');
        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath(
            'data.nickname', User::defaultNicknameFor($user->id)
        );

        $this->patchJson('/api/v1/profile', ['nickname' => '晚霞旅人'])
            ->assertOk()->assertJsonPath('data.nickname', '晚霞旅人');
        $this->assertSame('晚霞旅人', $user->fresh()->nickname);
    }

    public function test_migration_backfills_only_empty_and_shared_default_nicknames(): void
    {
        $legacy = User::create(['openid' => 'nickname-legacy', 'nickname' => '云朵旅人']);
        $empty = User::create(['openid' => 'nickname-empty']);
        $custom = User::create(['openid' => 'nickname-custom', 'nickname' => '自定义昵称']);

        (require database_path('migrations/2026_12_23_000002_backfill_unique_default_nicknames.php'))->up();

        $this->assertSame(User::defaultNicknameFor($legacy->id), $legacy->fresh()->nickname);
        $this->assertSame(User::defaultNicknameFor($empty->id), $empty->fresh()->nickname);
        $this->assertSame('自定义昵称', $custom->fresh()->nickname);
    }
}
