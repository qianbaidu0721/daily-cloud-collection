<?php

namespace App\Http\Middleware;

use App\Services\FeatureFlagService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSocialFeatureEnabled
{
    public function __construct(private readonly FeatureFlagService $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->features->isSocialEnabled()) {
            return response()->json([
                'code' => 40301,
                'msg' => '广场与分享功能暂未开放',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
