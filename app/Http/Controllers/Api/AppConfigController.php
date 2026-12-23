<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Concerns\ApiResponse;
use Illuminate\Http\JsonResponse;

class AppConfigController extends Controller
{
    use ApiResponse;

    /**
     * 小程序启动配置（含功能开关）
     */
    public function __invoke(): JsonResponse
    {
        $socialEnabled = (bool) config('features.social_enabled', true);

        return $this->success([
            'features' => [
                'social_enabled' => $socialEnabled,
                'plaza_enabled' => $socialEnabled,
                'public_share_enabled' => $socialEnabled,
                'share_card_enabled' => $socialEnabled,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
