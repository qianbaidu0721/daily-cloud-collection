<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;

final class UserNicknameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'jwt.secret' => str_repeat('fixture-jwt-secret-', 4),
            'cache.default' => 'array',
            'wechat.app_id' => 'test-app',
            'wechat.secret' => 'test-secret',
            'database.default' => 'nickname_test',
            'database.connections.nickname_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        (require glob(database_path('migrations/*create_users_table.php'))[0])->up();
    }

    public function test_login_uses_plain_default_and_preserves_a_numeric_custom_name(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.weixin.qq.com/sns/jscode2session*' => Http::response(['openid' => 'fixture-login'])]);
        $this->postJson('/api/v1/auth/login', ['code' => 'first'])
            ->assertOk()->assertJsonPath('data.user.nickname', '云朵旅人');
        $user = User::where('openid', 'fixture-login')->firstOrFail();
        $this->assertSame('云朵旅人', $user->nickname);

        $user->update(['nickname' => '0']);
        $this->postJson('/api/v1/auth/login', ['code' => 'again'])
            ->assertOk()->assertJsonPath('data.user.nickname', '0');
        $this->assertSame('0', $user->fresh()->nickname);
    }

    public function test_profile_response_uses_the_plain_default_and_custom_names_are_preserved(): void
    {
        $user = User::create(['openid' => 'nickname-profile']);
        $this->actingAs($user, 'api');
        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath(
            'data.nickname', '云朵旅人'
        );

        $this->patchJson('/api/v1/profile', ['nickname' => '晚霞旅人'])
            ->assertOk()->assertJsonPath('data.nickname', '晚霞旅人');
        $this->assertSame('晚霞旅人', $user->fresh()->nickname);
    }

    public function test_migration_removes_only_the_exact_old_generated_nickname(): void
    {
        $legacy = User::create(['openid' => 'nickname-legacy', 'nickname' => '云朵旅人']);
        $empty = User::create(['openid' => 'nickname-empty']);
        $custom = User::create(['openid' => 'nickname-custom', 'nickname' => '晚霞2026']);
        $similar = User::create(['openid' => 'nickname-similar', 'nickname' => '云朵旅人123456']);

        (require database_path('migrations/2026_12_23_000002_backfill_unique_default_nicknames.php'))->up();
        $this->assertSame('云朵旅人000001', $legacy->fresh()->nickname);
        $migration = require database_path('migrations/2026_12_23_000003_remove_default_nickname_suffixes.php');
        $migration->up();
        $migration->up();

        $this->assertSame('云朵旅人', $legacy->fresh()->nickname);
        $this->assertSame('云朵旅人', $empty->fresh()->nickname);
        $this->assertSame('晚霞2026', $custom->fresh()->nickname);
        $this->assertSame('云朵旅人123456', $similar->fresh()->nickname);
    }
}
