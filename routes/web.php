<?php

use App\Http\Controllers\WechatCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => config('app.name'),
        'version' => '1.0.0',
        'message' => '每日云彩收集 API',
    ]);
});

/** 微信消息推送（内容安全异步回调） */
Route::match(['GET', 'POST'], '/wechat/callback', WechatCallbackController::class);
