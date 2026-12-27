<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogRequestInstance
{
    public function handle(Request $request, Closure $next)
    {
        $instanceName = env('APP_NAME', 'Unknown-Instance');
        $method = $request->method();
        $uri = $request->path();

        // طباعة رسالة واضحة في الـ Docker Logs مع اسم النسخة ورابط الطلب
        Log::info("🚀 [LOAD BALANCER LOG] Request handled by -> [{$instanceName}] | Method: {$method} | URI: {$uri}");

        return $next($request);
    }
}
