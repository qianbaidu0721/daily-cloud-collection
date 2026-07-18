<?php

namespace App\Providers;

use App\Services\FeatureFlagService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        try {
            $this->app->make(FeatureFlagService::class)->syncRuntimeConfig();
        } catch (\Throwable) {
            // 迁移前或数据库不可用时忽略，回退到 .env / config
        }
    }
}
