<?php

use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\CloudController;
use App\Http\Controllers\Api\CloudTypeController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 路由（小程序统一使用 /api/v1/*）
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
    ]));

    Route::get('/config', AppConfigController::class);
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/profile', [UserProfileController::class, 'show']);
        Route::patch('/profile', [UserProfileController::class, 'update']);
        Route::post('/profile/avatar', [UserProfileController::class, 'uploadAvatar']);
        Route::get('/cloud-types', [CloudTypeController::class, 'index']);
        Route::get('/location/reverse', [LocationController::class, 'reverse']);

        Route::prefix('clouds')->group(function () {
            Route::post('/upload', [CloudController::class, 'upload']);
            Route::post('/classify', [CloudController::class, 'classify']);
            Route::get('/today', [CloudController::class, 'today']);
            Route::get('/calendar', [CloudController::class, 'calendar']);
            Route::get('/public', [CloudController::class, 'publicPlaza'])
                ->middleware('feature.social');
            Route::get('/public/{id}', [CloudController::class, 'publicDetail'])
                ->whereNumber('id')
                ->middleware('feature.social');
            Route::post('/batch-share', [CloudController::class, 'batchShare'])
                ->middleware('feature.social');
            Route::post('/card', [CloudController::class, 'generateCard'])
                ->middleware('feature.social');
            // wx.request 部分客户端不支持 PATCH，保留原接口并允许 POST。
            Route::match(['PATCH', 'POST'], '/{id}/visibility', [CloudController::class, 'updateVisibility'])
                ->whereNumber('id')
                ->middleware('feature.social');
            Route::get('/', [CloudController::class, 'listClouds']);
            Route::get('/{id}', [CloudController::class, 'detail'])->whereNumber('id');
        });
    });
});

/*
|--------------------------------------------------------------------------
| 兼容旧路径（无 v1 前缀）
|--------------------------------------------------------------------------
*/
Route::get('/health', fn () => response()->json(['status' => 'ok', 'deprecated' => '请使用 /api/v1/health']));

Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:api')->group(function () {
    Route::get('/location/reverse', [LocationController::class, 'reverse']);

    Route::prefix('clouds')->group(function () {
        Route::post('/upload', [CloudController::class, 'upload']);
        Route::get('/today', [CloudController::class, 'today']);
        Route::get('/calendar', [CloudController::class, 'calendar']);
        Route::get('/', [CloudController::class, 'listClouds']);
        Route::get('/{id}', [CloudController::class, 'detail'])->whereNumber('id');
    });
});

require __DIR__.'/admin.php';
