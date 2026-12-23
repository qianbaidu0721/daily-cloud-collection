<?php

namespace App\Http\Controllers\Admin;

use App\Http\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\AiModelConfigService;
use App\Services\FeatureFlagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SystemController extends Controller
{
    use ApiResponse;

    /** @var array<string, string> */
    private const CLEAR_COMMANDS = [
        'cache' => 'cache:clear',
        'config' => 'config:clear',
        'route' => 'route:clear',
        'view' => 'view:clear',
    ];

    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly AiModelConfigService $aiModelConfigService
    ) {}

    /**
     * 读取系统功能开关
     */
    public function settings(): JsonResponse
    {
        try {
            $tableReady = $this->featureFlagService->settingsTableReady();

            return $this->success([
                'social_enabled' => $this->featureFlagService->isSocialEnabled(true),
                'settings_table_ready' => $tableReady,
            ]);
        } catch (\Throwable $e) {
            Log::error('Admin settings read failed', [
                'message' => $e->getMessage(),
            ]);

            return $this->error(
                '读取设置失败：'.$e->getMessage().'（若未迁移请执行 php artisan migrate）',
                50021,
                500
            );
        }
    }

    /**
     * 更新系统功能开关
     */
    public function updateSettings(Request $request): JsonResponse
    {
        /** @var AdminUser|null $admin */
        $admin = auth('admin')->user();

        $validated = $request->validate([
            'social_enabled' => ['required', 'boolean'],
        ]);

        $enabled = $request->boolean('social_enabled');

        try {
            $this->featureFlagService->setSocialEnabled($enabled);
        } catch (\Throwable $e) {
            Log::error('Admin settings update failed', [
                'message' => $e->getMessage(),
            ]);

            return $this->error(
                $e->getMessage() ?: '保存设置失败，请稍后重试',
                50022,
                500
            );
        }

        Log::info('Admin updated feature settings', [
            'admin_id' => $admin?->id,
            'admin_email' => $admin?->email,
            'social_enabled' => $enabled,
        ]);

        return $this->success([
            'social_enabled' => $this->featureFlagService->isSocialEnabled(true),
            'settings_table_ready' => true,
        ], $enabled ? '已开启广场与共享' : '已关闭广场与共享');
    }

    public function aiSettings(): JsonResponse
    {
        try {
            return $this->success($this->aiModelConfigService->publicSettings())
                ->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $e) {
            Log::error('AI settings read failed', ['exception_type' => get_class($e)]);

            return $this->error('读取模型配置失败，请检查数据库及应用加密密钥', 50023, 500);
        }
    }

    public function updateAiSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', Rule::in(array_keys(AiModelConfigService::PROVIDERS))],
            'model' => ['required', 'string', 'max:128'],
            'api_key' => ['nullable', 'string', 'max:2048'],
        ]);

        try {
            $this->aiModelConfigService->update(
                $validated['provider'], $validated['model'], $validated['api_key'] ?? null
            );
            $settings = $this->aiModelConfigService->publicSettings();
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 42223, 422);
        } catch (\Throwable $e) {
            Log::error('AI settings update failed', ['exception_type' => get_class($e)]);

            return $this->error('保存模型配置失败，请检查数据库及应用加密密钥', 50024, 500);
        }

        Log::info('Admin updated AI model settings', [
            'admin_id' => auth('admin')->id(),
            'provider' => $validated['provider'],
            'model' => $validated['model'],
        ]);

        return $this->success($settings, '模型配置已保存，下次识别立即生效')
            ->header('Cache-Control', 'no-store, private');
    }

    public function clearCache(): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $results = [];

        foreach (self::CLEAR_COMMANDS as $key => $command) {
            try {
                $exitCode = Artisan::call($command);
                $results[$key] = [
                    'command' => $command,
                    'success' => $exitCode === 0,
                    'output' => trim(Artisan::output()) ?: 'ok',
                ];
            } catch (\Throwable $e) {
                $results[$key] = [
                    'command' => $command,
                    'success' => false,
                    'output' => $e->getMessage(),
                ];
            }
        }

        $this->featureFlagService->forgetAllFeatureCaches();
        $this->featureFlagService->syncRuntimeConfig();

        $allSuccess = collect($results)->every(fn (array $item): bool => $item['success']);

        Log::info('Admin cleared application cache', [
            'admin_id' => $admin->id,
            'admin_email' => $admin->email,
            'results' => $results,
        ]);

        if (! $allSuccess) {
            return $this->error('部分缓存清除失败，请查看详情', 50020, 500);
        }

        return $this->success([
            'cleared_at' => now()->toDateTimeString(),
            'results' => $results,
        ], '缓存已更新');
    }
}
