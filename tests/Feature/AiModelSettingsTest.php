<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\CloudType;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiModelConfigService;
use App\Services\CloudClassifyService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

final class AiModelSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'app.debug' => false,
            'jwt.secret' => str_repeat('fixture-jwt-secret-', 4),
            'cache.default' => 'array',
            'database.default' => 'ai_model_test',
            'database.connections.ai_model_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'dashscope.api_key' => 'fixture-env-dashscope-1234',
            'dashscope.model' => 'qwen3.6-flash',
            'dashscope.base_url' => 'https://dashscope.aliyuncs.com/compatible-mode/v1',
        ]);
        foreach (['*create_settings_table', '*create_admin_users_table', '*create_cloud_types_table'] as $name) {
            (require glob(database_path("migrations/$name.php"))[0])->up();
        }
        Http::preventStrayRequests();
    }

    private function signInAdmin(): void
    {
        $admin = AdminUser::create([
            'name' => 'Test administrator', 'email' => 'ai-test@example.test',
            'password' => 'fixture-password', 'is_active' => true,
        ]);
        $token = auth('admin')->login($admin);
        $this->withToken($token);
    }

    public function test_configuration_requires_admin_authentication(): void
    {
        $this->getJson('/api/admin/v1/system/ai-settings')->assertUnauthorized();
        $this->postJson('/api/admin/v1/system/ai-settings', [])->assertUnauthorized();
        $this->actingAs(new User(['openid' => 'ordinary-user']), 'api');
        $this->getJson('/api/admin/v1/system/ai-settings')->assertUnauthorized();
    }

    public function test_environment_configuration_remains_effective_before_first_save(): void
    {
        $service = app(AiModelConfigService::class);
        $this->assertSame('qwen3.6-flash', $service->current()['model']);
        $this->assertSame('fixture-env-dashscope-1234', $service->current()['api_key']);
        $this->signInAdmin();
        $response = $this->getJson('/api/admin/v1/system/ai-settings')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.provider', 'dashscope')
            ->assertJsonPath('data.api_key_configured', true)
            ->assertJsonCount(4, 'data.providers')
            ->assertJsonMissingPath('data.api_key');
        $this->assertStringNotContainsString('fixture-env-dashscope-1234', $response->getContent());
    }

    public function test_save_encrypts_the_key_preserves_it_when_blank_and_keeps_social_settings(): void
    {
        $this->signInAdmin();
        $socialBefore = Setting::where('key', 'features.social_enabled')->value('value');
        $response = $this->postJson('/api/admin/v1/system/ai-settings', [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'api_key' => 'fixture-openai-9876',
        ])->assertOk()->assertJsonPath('data.provider', 'openai')->assertJsonPath('data.api_key_configured', true);
        $ciphertext = Setting::where('key', 'ai.api_key.openai')->value('value');
        $this->assertNotSame('fixture-openai-9876', $ciphertext);
        $this->assertSame('fixture-openai-9876', Crypt::decryptString($ciphertext));
        $this->assertStringNotContainsString('fixture-openai-9876', $response->getContent());
        $this->assertSame($socialBefore, Setting::where('key', 'features.social_enabled')->value('value'));

        $this->postJson('/api/admin/v1/system/ai-settings', [
            'provider' => 'openai', 'model' => 'gpt-4o', 'api_key' => '',
        ])->assertOk()->assertJsonPath('data.model', 'gpt-4o');
        $this->assertSame($ciphertext, Setting::where('key', 'ai.api_key.openai')->value('value'));
    }

    public function test_new_provider_requires_its_own_key_and_switching_restores_saved_credentials(): void
    {
        $service = app(AiModelConfigService::class);
        $service->update('openai', 'gpt-4o-mini', 'fixture-openai-9876');
        $this->signInAdmin();
        $this->postJson('/api/admin/v1/system/ai-settings', [
            'provider' => 'doubao', 'model' => 'ep-fixture',
        ])->assertUnprocessable();
        $this->assertSame('openai', $service->current()['provider']);

        $service->update('doubao', 'ep-fixture', 'fixture-doubao-5678');
        $this->assertSame('fixture-doubao-5678', $service->current()['api_key']);
        $service->update('openai', 'gpt-4o-mini');
        $this->assertSame('fixture-openai-9876', $service->current()['api_key']);
        $this->assertSame('https://api.openai.com/v1', $service->current()['base_url']);
        $service->update('dashscope', 'qwen-vl-max');
        $this->assertSame('fixture-env-dashscope-1234', $service->current()['api_key']);
    }

    public function test_invalid_input_does_not_modify_saved_configuration(): void
    {
        $this->signInAdmin();
        foreach ([
            ['provider' => 'unknown', 'model' => 'gpt-4o'],
            ['provider' => 'openai', 'model' => 'https://untrusted.example/model'],
            ['provider' => 'openai', 'model' => 'gpt-4o', 'api_key' => 'invalid key'],
            ['provider' => 'openai', 'model' => str_repeat('a', 129)],
        ] as $input) {
            $this->postJson('/api/admin/v1/system/ai-settings', $input)->assertUnprocessable();
        }
        $this->assertSame(0, Setting::where('key', 'like', 'ai.%')->count());
    }

    public function test_settings_write_rolls_back_if_key_cannot_be_saved(): void
    {
        $service = app(AiModelConfigService::class);
        Setting::saving(function (Setting $setting): void {
            if ($setting->key === 'ai.api_key.openai') {
                throw new \RuntimeException('Fixture write failure');
            }
        });
        try {
            $service->update('openai', 'gpt-4o-mini', 'fixture-new-key-1234');
            $this->fail('Expected a write failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fixture write failure', $e->getMessage());
        } finally {
            Setting::flushEventListeners();
        }
        $this->assertSame(0, Setting::where('key', 'like', 'ai.%')->count());
        $this->assertSame('dashscope', $service->current()['provider']);
    }

    public function test_missing_settings_table_is_readable_but_prevents_save(): void
    {
        Schema::drop('settings');
        $this->signInAdmin();
        $this->getJson('/api/admin/v1/system/ai-settings')->assertOk()->assertJsonPath('data.settings_table_ready', false);
        $this->postJson('/api/admin/v1/system/ai-settings', [
            'provider' => 'openai', 'model' => 'gpt-4o-mini', 'api_key' => 'fixture-new-key',
        ])->assertStatus(500)->assertJsonPath('code', 50024);
    }

    public function test_all_providers_receive_selected_model_image_and_only_their_own_key(): void
    {
        CloudType::create(['name' => '积云', 'code' => 'cumulus', 'is_active' => true]);
        $service = app(AiModelConfigService::class);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'code' => 'cumulus', 'confidence' => 0.93, 'hint' => '天空中的积云',
        ])]]]], 200)]);

        foreach (AiModelConfigService::PROVIDERS as $provider => $preset) {
            $model = $preset['models'][0]['value'];
            $key = 'fixture-provider-'.$provider;
            $service->update($provider, $model, $key);
            $image = UploadedFile::fake()->createWithContent('sky.png', 'fixture-image');
            $result = app(CloudClassifyService::class)->classify($image);
            $this->assertSame('auto', $result['source']);
            $this->assertSame('cumulus', $result['code']);
            Http::assertSent(fn (Request $request): bool => $request->url() === $preset['base_url'].'/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer '.$key)
                && $request['model'] === $model
                && str_starts_with($request['messages'][0]['content'][0]['image_url']['url'], 'data:')
                && (array_key_exists('enable_thinking', $request->data()) === ($provider === 'dashscope')));
        }
        Http::assertSentCount(4);
    }

    public function test_encrypted_key_cannot_fall_back_to_plaintext_when_decryption_fails(): void
    {
        Setting::create(['key' => 'ai.api_key.dashscope', 'value' => 'invalid-ciphertext']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('模型密钥无法解密');
        app(AiModelConfigService::class)->current();
    }

    public function test_unavailable_provider_keeps_the_manual_classification_fallback(): void
    {
        CloudType::create(['name' => '其他', 'code' => 'other', 'is_active' => true]);
        app(AiModelConfigService::class)->update('openai', 'gpt-4o-mini', 'fixture-openai-1234');
        Http::fake(['*' => Http::response(['error' => ['message' => 'Fixture rate limit']], 429)]);
        $result = app(CloudClassifyService::class)->classify(UploadedFile::fake()->createWithContent('sky.png', 'fixture'));
        $this->assertSame('fallback', $result['source']);
        $this->assertSame('other', $result['code']);
    }
}
