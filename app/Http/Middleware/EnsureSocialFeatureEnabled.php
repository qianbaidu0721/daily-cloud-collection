<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSocialFeatureEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('features.social_enabled', true)) {
            return response()->json([
                'code' => 40301,
                'msg' => '广场与分享功能暂未开放',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
