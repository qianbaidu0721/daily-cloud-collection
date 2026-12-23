<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 阿里云百炼（DashScope）视觉识别
    |--------------------------------------------------------------------------
    | 文档：https://help.aliyun.com/zh/model-studio/vision
    | 尚未在管理后台保存模型配置时使用以下环境变量。
    | 超时及置信度阈值继续适用于后台选择的视觉服务商。
    */
    'api_key' => env('DASHSCOPE_API_KEY'),

    'base_url' => env(
        'DASHSCOPE_BASE_URL',
        'https://dashscope.aliyuncs.com/compatible-mode/v1'
    ),

    'model' => env('DASHSCOPE_VL_MODEL', 'qwen3.6-flash'),

    'timeout' => (int) env('DASHSCOPE_TIMEOUT', 30),

    /** 关闭思考模式，降低延迟与费用 */
    'enable_thinking' => (bool) env('DASHSCOPE_ENABLE_THINKING', false),

    /** 置信度低于此值时前端提示可改 */
    'confidence_threshold' => (float) env('DASHSCOPE_CONFIDENCE_THRESHOLD', 0.7),
];
