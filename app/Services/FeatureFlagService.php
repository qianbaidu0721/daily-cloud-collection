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

    public function isSocialEnabled(bool $fresh = false): bool
    {
        try {
            return $this->getBoolean(
                self::KEY_SOCIAL_ENABLED,
                $this->fallbackSocialEnabled(),
                $fresh
            );
        } catch (\Throwable $e) {
            Log::warning('FeatureFlagService::isSocialEnabled failed, fallback to default', [
                'message' => $e->getMessage(),
            ]);

            return $this->fallbackSocialEnabled();
        }
    }

    public function setSocialEnabled(bool $enabled): void
    {
        if (! $this->settingsTableReady()) {
            throw new \RuntimeException('settings 表不存在，请先在服务器执行：php artisan migrate');
        }

        Setting::query()->updateOrCreate(
            ['key' => self::KEY_SOCIAL_ENABLED],
            [
                'value' => $enabled ? '1' : '0',
                'description' => '广场与共享功能开关',
            ]
        );

        $raw = $enabled ? '1' : '0';
        $this->writeCache(self::KEY_SOCIAL_ENABLED, $raw);
        config(['features.social_enabled' => $enabled]);

        // 写后回读校验，避免静默失败
        $saved = Setting::query()->where('key', self::KEY_SOCIAL_ENABLED)->value('value');
        if ($this->toBool((string) $saved) !== $enabled) {
            throw new \RuntimeException('设置写入失败，请检查数据库连接与 settings 表');
        }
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

    public function settingsTableReady(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (\Throwable) {
            return false;
        }
    }

    private function getBoolean(string $key, bool $default, bool $fresh = false): bool
    {
        if (! $this->settingsTableReady()) {
            return $default;
        }

        if ($fresh) {
            return $this->toBool($this->readSettingRaw($key, $default));
        }

        $cacheKey = $this->cacheKey($key);

        try {
            $raw = Cache::store('file')->remember($cacheKey, self::CACHE_TTL, function () use ($key, $default): string {
                return $this->readSettingRaw($key, $default);
            });
        } catch (\Throwable) {
            $raw = $this->readSettingRaw($key, $default);
        }

        return $this->toBool((string) $raw);
    }

    private function readSettingRaw(string $key, bool $default): string
    {
        $value = Setting::query()->where('key', $key)->value('value');

        if ($value === null) {
            return $default ? '1' : '0';
        }

        return (string) $value;
    }

    private function writeCache(string $key, string $raw): void
    {
        try {
            Cache::store('file')->put($this->cacheKey($key), $raw, self::CACHE_TTL);
        } catch (\Throwable) {
            $this->forgetCache($key);
        }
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

    private function toBool(string $raw): bool
    {
        $normalized = strtolower(trim($raw));

        return in_array($normalized, ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * 仅使用不会被 runtime 覆盖的兜底配置
     */
    private function fallbackSocialEnabled(): bool
    {
        return (bool) config('features.social_enabled_fallback', true);
    }
}
