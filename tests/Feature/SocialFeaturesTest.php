<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;

final class SocialFeaturesTest extends TestCase
{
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
