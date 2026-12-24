<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureFlagService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class SocialFeaturesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'jwt.secret' => str_repeat('fixture-jwt-secret-', 4),
            'cache.default' => 'array',
            'cache.stores.file' => ['driver' => 'array'],
            'database.default' => 'social_test',
            'database.connections.social_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
    }

    public function test_admin_save_controls_configuration_and_access_despite_stale_file_cache(): void
    {
        foreach (['*create_settings_table', '*create_admin_users_table'] as $name) {
            (require glob(database_path("migrations/$name.php"))[0])->up();
        }
        $admin = AdminUser::create([
            'name' => 'Test administrator', 'email' => 'social@example.test',
            'password' => 'fixture-password', 'is_active' => true,
        ]);
        $this->withToken(auth('admin')->login($admin));
        $this->actingAs(new User(['openid' => 'test-user']), 'api');
        $url = '/api/admin/v1/system/settings';
        foreach ([false, true, false] as $enabled) {
            $this->postJson($url, ['social_enabled' => $enabled])
                ->assertOk()->assertJsonPath('data.social_enabled', $enabled);
            $this->assertSame($enabled ? '1' : '0', Setting::where('key', FeatureFlagService::KEY_SOCIAL_ENABLED)->value('value'));

            // 模拟新请求启动时遗留的相反状态。
            Cache::store('file')->put('setting:'.FeatureFlagService::KEY_SOCIAL_ENABLED, $enabled ? '0' : '1');
            config(['features.social_enabled' => ! $enabled]);
            $this->getJson($url)->assertOk()->assertJsonPath('data.social_enabled', $enabled);
            $this->getJson('/api/v1/config')->assertOk()
                ->assertJsonPath('data.features.social_enabled', $enabled)
                ->assertJsonPath('data.features.plaza_enabled', $enabled)
                ->assertJsonPath('data.features.public_share_enabled', $enabled)
                ->assertJsonPath('data.features.share_card_enabled', $enabled);
            $this->postJson('/api/v1/clouds/card')->assertStatus($enabled ? 422 : 403);
            if (! $enabled) {
                $this->getJson('/api/v1/clouds/public')->assertForbidden()->assertJsonPath('code', 40301);
            }
        }
    }

    public function test_unreadable_setting_does_not_enable_public_features(): void
    {
        config(['features.social_enabled' => true]);
        Schema::shouldReceive('hasTable')->with('settings')->andThrow(new \RuntimeException('Unavailable'));
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.features.plaza_enabled', false);
        $this->actingAs(new User(['openid' => 'test-user']), 'api');
        $this->getJson('/api/v1/clouds/public')->assertForbidden();
    }

    public function test_public_configuration_matches_the_server_switch(): void
    {
        foreach ([false, true] as $enabled) {
            config(['features.social_enabled' => $enabled]);

            $this->getJson('/api/v1/config')
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('data.features.social_enabled', $enabled)
                ->assertJsonPath('data.features.plaza_enabled', $enabled)
                ->assertJsonPath('data.features.public_share_enabled', $enabled)
                ->assertJsonPath('data.features.share_card_enabled', $enabled);
        }
    }

    public function test_disabled_social_endpoints_reject_authenticated_requests(): void
    {
        config(['features.social_enabled' => false]);
        $this->actingAs(new User(['name' => 'Test user']), 'api');

        foreach ([
            ['GET', '/public'],
            ['GET', '/public/1'],
            ['POST', '/batch-share'],
            ['POST', '/card'],
            ['PATCH', '/1/visibility'],
            ['POST', '/1/visibility'],
        ] as [$method, $path]) {
            $this->json($method, '/api/v1/clouds'.$path)
                ->assertForbidden()
                ->assertJsonPath('code', 40301);
        }
    }

    public function test_private_record_routes_do_not_depend_on_the_social_switch(): void
    {
        $routes = app('router')->getRoutes();

        foreach ([
            ['GET', ''],
            ['GET', '/1'],
            ['GET', '/today'],
            ['GET', '/calendar'],
            ['POST', '/upload'],
        ] as [$method, $path]) {
            $route = $routes->match(Request::create('/api/v1/clouds'.$path, $method));
            $this->assertContains('auth:api', $route->gatherMiddleware());
            $this->assertNotContains('feature.social', $route->gatherMiddleware());
        }
    }

    public function test_enabled_card_endpoint_reaches_request_validation(): void
    {
        config(['features.social_enabled' => true]);
        $this->actingAs(new User(['name' => 'Test user']), 'api');

        $this->postJson('/api/v1/clouds/card')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cloud_id');
    }
}
