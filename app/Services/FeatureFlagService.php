<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FeatureFlagService
{
    public const KEY_SOCIAL_ENABLED = 'features.social_enabled';

    private const CACHE_TTL = 86400;

    public function isSocialEnabled(): bool
    {
        try {
            return $this->getBoolean(
                self::KEY_SOCIAL_ENABLED,
                $this->envDefaultSocialEnabled()
            );
        } catch (\Throwable $e) {
            Log::warning('FeatureFlagService::isSocialEnabled failed, fallback to default', [
                'message' => $e->getMessage(),
            ]);

            return $this->envDefaultSocialEnabled();
        }
    }

    public function setSocialEnabled(bool $enabled): void
    {
        if (! $this->settingsTableReady()) {
            throw new \RuntimeException('settings 表不存在，请先执行 php artisan migrate');
        }

        Setting::query()->updateOrCreate(
            ['key' => self::KEY_SOCIAL_ENABLED],
            [
                'value' => $enabled ? '1' : '0',
                'description' => '广场与共享功能开关',
            ]
        );

        $this->forgetCache(self::KEY_SOCIAL_ENABLED);
        config(['features.social_enabled' => $enabled]);
    }

    /**
     * 将数据库开关同步到运行时 config（请求启动时调用）
     */
    public function syncRuntimeConfig(): void
    {
        if (! $this->settingsTableReady()) {
            return;
        }

        config([
            'features.social_enabled' => $this->isSocialEnabled(),
        ]);
    }

    public function forgetAllFeatureCaches(): void
    {
        $this->forgetCache(self::KEY_SOCIAL_ENABLED);
    }

    private function getBoolean(string $key, bool $default): bool
    {
        if (! $this->settingsTableReady()) {
            return $default;
        }

        $cacheKey = $this->cacheKey($key);

        try {
            $raw = Cache::store('file')->remember($cacheKey, self::CACHE_TTL, function () use ($key, $default): string {
                return $this->readSettingRaw($key, $default);
            });
        } catch (\Throwable) {
            $raw = $this->readSettingRaw($key, $default);
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    private function readSettingRaw(string $key, bool $default): string
    {
        $value = Setting::query()->where('key', $key)->value('value');

        if ($value === null) {
            return $default ? '1' : '0';
        }

        return (string) $value;
    }

    private function forgetCache(string $key): void
    {
        try {
            Cache::store('file')->forget($this->cacheKey($key));
        } catch (\Throwable) {
            // ignore
        }
    }

    private function cacheKey(string $key): string
    {
        return 'setting:'.$key;
    }

    private function settingsTableReady(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (\Throwable) {
            return false;
        }
    }

    private function envDefaultSocialEnabled(): bool
    {
        // 避免被 syncRuntimeConfig 覆盖后的循环依赖：优先读配置文件原始值
        return filter_var(config('features.social_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }
}
