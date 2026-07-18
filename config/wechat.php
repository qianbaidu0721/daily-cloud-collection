<?php

return [
    'app_id' => env('WECHAT_APPID', env('WECHAT_MINI_APP_ID')),
    'secret' => env('WECHAT_SECRET', env('WECHAT_MINI_APP_SECRET')),

    /*
    |--------------------------------------------------------------------------
    | 消息推送（多媒体安全异步回调）
    |--------------------------------------------------------------------------
    | 公众平台 → 开发管理 → 开发设置 → 消息推送
    | URL 示例：https://你的域名/wechat/callback
    */
    'msg_token' => env('WECHAT_MSG_TOKEN'),
    'msg_aes_key' => env('WECHAT_MSG_AES_KEY'),

    /*
    |--------------------------------------------------------------------------
    | 内容安全（msgSecCheck / mediaCheckAsync）
    |--------------------------------------------------------------------------
    | 文档：https://developers.weixin.qq.com/miniprogram/dev/api-backend/open-api/sec-check/security.msgSecCheck.html
    | scene: 1 资料；2 评论；3 论坛；4 社交日志
    */
    'sec_check_enabled' => (bool) env('WECHAT_SEC_CHECK_ENABLED', true),
    'sec_check_scene' => (int) env('WECHAT_SEC_CHECK_SCENE', 4),
    'sec_check_timeout' => (int) env('WECHAT_SEC_CHECK_TIMEOUT', 8),

    /** access_token 缓存秒数（官方约 7200，提前刷新） */
    'access_token_ttl' => (int) env('WECHAT_ACCESS_TOKEN_TTL', 7000),
];
