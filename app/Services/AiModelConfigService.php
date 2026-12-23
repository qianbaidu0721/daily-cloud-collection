<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AiModelConfigService
{
    /** @var array<string, array{label: string, base_url: string, apply_url: string, models: list<array{value: string, label: string}>}> */
    public const PROVIDERS = [
        'dashscope' => [
            'label' => '阿里云百炼 DashScope',
            'base_url' => 'https://dashscope.aliyuncs.com/compatible-mode/v1',
            'apply_url' => 'https://bailian.console.aliyun.com/',
            'models' => [
                ['value' => 'qwen3.6-flash', 'label' => 'Qwen3.6-Flash（项目原有模型）'],
                ['value' => 'qwen3-vl-flash', 'label' => 'Qwen3-VL-Flash（速度优先）'],
                ['value' => 'qwen3-vl-plus', 'label' => 'Qwen3-VL-Plus（均衡）'],
                ['value' => 'qwen-vl-max', 'label' => 'Qwen-VL-Max（效果优先）'],
            ],
        ],
        'openai' => [
            'label' => 'OpenAI',
            'base_url' => 'https://api.openai.com/v1',
            'apply_url' => 'https://platform.openai.com/api-keys',
            'models' => [
                ['value' => 'gpt-4o-mini', 'label' => 'GPT-4o mini（性价比）'],
                ['value' => 'gpt-4o', 'label' => 'GPT-4o（效果优先）'],
            ],
        ],
        'doubao' => [
            'label' => '火山方舟 豆包',
            'base_url' => 'https://ark.cn-beijing.volces.com/api/v3',
            'apply_url' => 'https://console.volcengine.com/ark/',
            'models' => [
                ['value' => 'doubao-seed-1-6-vision-250815', 'label' => 'Doubao-Seed-1.6-vision'],
                ['value' => 'doubao-1-5-vision-pro-32k-250115', 'label' => 'Doubao-1.5-vision-pro'],
            ],
        ],
        'siliconflow' => [
            'label' => '硅基流动 SiliconFlow',
            'base_url' => 'https://api.siliconflow.cn/v1',
            'apply_url' => 'https://cloud.siliconflow.cn/account/ak',
            'models' => [
                ['value' => 'Qwen/Qwen2.5-VL-72B-Instruct', 'label' => 'Qwen2.5-VL-72B-Instruct'],
                ['value' => 'Pro/Qwen/Qwen2.5-VL-7B-Instruct', 'label' => 'Qwen2.5-VL-7B-Instruct'],
            ],
        ],
    ];

    private const KEY_PROVIDER = 'ai.provider';
    private const KEY_MODEL = 'ai.model';

    /** @return array{provider: string, model: string, base_url: string, api_key: string, api_key_configured: bool} */
    public function current(): array
    {
        $settings = $this->readSettings();
        $storedProvider = (string) ($settings[self::KEY_PROVIDER] ?? '');
        $provider = $storedProvider !== '' ? $storedProvider : 'dashscope';
        if (! isset(self::PROVIDERS[$provider])) {
            throw new \RuntimeException('已保存的模型服务商无效');
        }

        $preset = self::PROVIDERS[$provider];
        $model = (string) ($settings[self::KEY_MODEL] ?? config('dashscope.model', $preset['models'][0]['value']));
        // 已保存的服务商只使用预设域名，环境变量兼容原有部署。
        $baseUrl = $storedProvider === ''
            ? (string) config('dashscope.base_url', $preset['base_url'])
            : $preset['base_url'];
        $apiKey = $this->providerSecret($settings, $provider);

        return [
            'provider' => $provider,
            'model' => $model,
            'base_url' => $baseUrl ?: $preset['base_url'],
            'api_key' => $apiKey,
            'api_key_configured' => filled($apiKey),
        ];
    }

    public function update(string $provider, string $model, ?string $apiKey = null): array
    {
        if (! isset(self::PROVIDERS[$provider])) {
            throw new \InvalidArgumentException('请选择有效的模型服务商');
        }

        $model = trim($model);
        if (str_contains($model, '://') || strlen($model) > 128 || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/:\-]*$/', $model)) {
            throw new \InvalidArgumentException('请输入有效的视觉模型 ID');
        }

        if (! $this->settingsTableReady()) {
            throw new \RuntimeException('settings 表不存在，请先执行 php artisan migrate');
        }

        $apiKey = $apiKey !== null ? trim($apiKey) : null;
        if (filled($apiKey) && (strlen($apiKey) > 2048 || preg_match('/\s/', $apiKey))) {
            throw new \InvalidArgumentException('API Key 格式无效');
        }

        if (blank($apiKey) && blank($this->providerSecret($this->readSettings(), $provider))) {
            throw new \InvalidArgumentException('首次使用此服务商，请填写对应平台的 API Key');
        }

        DB::transaction(function () use ($provider, $model, $apiKey): void {
            $this->write(self::KEY_PROVIDER, $provider, '视觉模型服务商');
            $this->write(self::KEY_MODEL, $model, '视觉模型名称');
            if (filled($apiKey)) {
                $this->write('ai.api_key.'.$provider, Crypt::encryptString($apiKey), '视觉模型 API Key（加密）');
            }
        });

        return $this->current();
    }

    /** @return array<string, mixed> */
    public function publicSettings(): array
    {
        $current = $this->current();
        $provider = self::PROVIDERS[$current['provider']];
        $settings = $this->readSettings();

        return [
            'provider' => $current['provider'],
            'model' => $current['model'],
            'base_url' => $current['base_url'],
            'api_key_configured' => $current['api_key_configured'],
            'api_key_preview' => $current['api_key_configured'] ? $this->previewSecret($current['api_key']) : '',
            'application_url' => $provider['apply_url'],
            'settings_table_ready' => $this->settingsTableReady(),
            'providers' => collect(self::PROVIDERS)->map(function (array $item, string $key) use ($settings): array {
                $secret = $this->providerSecret($settings, $key);

                return [
                    'value' => $key,
                    'label' => $item['label'],
                    'application_url' => $item['apply_url'],
                    'models' => $item['models'],
                    'api_key_configured' => filled($secret),
                    'api_key_preview' => filled($secret) ? $this->previewSecret($secret) : '',
                ];
            })->values()->all(),
        ];
    }

    private function settingsTableReady(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (\Throwable) {
            return false;
        }
    }

    private function readSettings(): array
    {
        if (! $this->settingsTableReady()) {
            return [];
        }

        return Setting::query()->where('key', 'like', 'ai.%')->pluck('value', 'key')->all();
    }

    private function providerSecret(array $settings, string $provider): string
    {
        $stored = (string) ($settings['ai.api_key.'.$provider] ?? '');
        if ($stored === '') {
            return $provider === 'dashscope' ? (string) config('dashscope.api_key', '') : '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable) {
            throw new \RuntimeException('模型密钥无法解密，请重新填写该平台的 API Key');
        }
    }

    private function write(string $key, string $value, string $description): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'description' => $description]
        );
    }

    private function previewSecret(string $secret): string
    {
        return strlen($secret) <= 8 ? '••••••••' : '••••••••'.substr($secret, -4);
    }
}
