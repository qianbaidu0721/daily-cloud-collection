<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 广场与分享功能开关
    |--------------------------------------------------------------------------
    | false 时隐藏广场、公开共享及分享卡片入口，并拒绝相关请求。
    |
    | 运行时优先读数据库 settings 表（管理后台可改）。
    | social_enabled_fallback 仅在无表/无记录时使用，且不会被 runtime 覆盖。
    */
    'social_enabled' => filter_var(env('FEATURE_SOCIAL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'social_enabled_fallback' => filter_var(env('FEATURE_SOCIAL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
];
