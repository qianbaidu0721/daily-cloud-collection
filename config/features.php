<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 社交/广场能力开关（个人主体过审可关闭）
    |--------------------------------------------------------------------------
    | false 时：小程序隐藏广场与共享入口；接口拒绝公开相关操作
    |
    | 运行时优先读数据库 settings 表（管理后台可改）。
    | social_enabled_fallback 仅在无表/无记录时使用，且不会被 runtime 覆盖。
    */
    'social_enabled' => filter_var(env('FEATURE_SOCIAL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'social_enabled_fallback' => filter_var(env('FEATURE_SOCIAL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
];
