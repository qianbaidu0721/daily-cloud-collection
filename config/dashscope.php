<?php

return [
    /*
    |--------------------------------------------------------------------------
    | 阿里云百炼（DashScope）视觉识别
    |--------------------------------------------------------------------------
    | 文档：https://help.aliyun.com/zh/model-studio/vision
    | 默认使用 OpenAI 兼容模式 + qwen3.6-flash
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
