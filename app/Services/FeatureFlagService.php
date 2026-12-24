<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FeatureFlagService
{
    public const KEY_SOCIAL_ENABLED = 'features.social_enabled';

    public function isSocialEnabled(): bool
    {
        try {
            return $this->readSocialSetting();
        } catch (\Throwable $e) {
            Log::warning('Cannot read social setting, disabling public features', [
                'exception_type' => get_class($e),
            ]);

            return false;
        }
    }

    /** 管理端需要区分读取失败和已关闭，不能把读取失败报告为保存成功。 */
    public function readSocialSetting(): bool
    {
        $default = (bool) config('features.social_enabled', false);
        if (! $this->settingsTableReady()) {
            return $default;
        }

        // 与管理端共用主库中的开关，避免文件缓存权限或副本延迟导致状态不一致。
        $value = Setting::query()->useWritePdo()->where('key', self::KEY_SOCIAL_ENABLED)->value('value');

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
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

        $saved = Setting::query()->useWritePdo()->where('key', self::KEY_SOCIAL_ENABLED)->value('value');
        if ($saved !== ($enabled ? '1' : '0')) {
            throw new \RuntimeException('设置写入失败，请检查数据库连接与 settings 表');
        }
    }

    public function settingsTableReady(): bool
    {
        return Schema::hasTable('settings');
    }
}
