<?php

use App\Modules\Users\Middlewares\AdminMiddleware;

use App\Http\Middleware\RequestTracerMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Validation\ValidationException;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 2. تسجيل الـ Correlation ID Middleware ليتم تطبيقه على الطلبات
       
        $middleware->append(RequestTracerMiddleware::class);
        
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        
        
        // تسجيل الـ Alias هنا
        $middleware->alias([
            'admin' => AdminMiddleware::class,
         
        ]);
      
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->render(function (\Throwable $e, Request $request) {

            // تطبيق الـ Uniform Error Response فقط على طلبات الـ API
            if ($request->is('api/*') || $request->expectsJson()) {

                // 1. تجاوز الحد المسموح (Rate Limiting / Throttle)
                if ($e instanceof ThrottleRequestsException) {
                    $retryAfter = (int) ($e->getHeaders()['Retry-After'] ?? 60);
                    return response()->json([
                        'status' => false,
                        'message' => "لقد تجاوزت الحد المسموح من المحاولات. يرجى المحاولة بعد {$retryAfter} ثانية.",
                        'errors' => null,
                        'retry_after_seconds' => $retryAfter,
                        'status_code' => 429
                    ], 429);
                }

                // 2. أخطاء الصلاحيات (403)
                if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                    return response()->json([
                        'status' => false,
                        'message' => 'ليس لديك صلاحية للقيام بهذه العملية، هذه الصلاحية للمسؤولين',
                        'errors' => null,
                        'status_code' => 403
                    ], 403);
                }

                // 3. أخطاء التحقق من البيانات (Validation Errors - 422)
                if ($e instanceof ValidationException) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Validation failed',
                        'errors' => $e->errors(),
                        'status_code' => 422
                    ], 422);
                }

                // 4. خطأ عدم وجود المورد (404)
                if ($e instanceof NotFoundHttpException) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Requested resource not found',
                        'errors' => null,
                        'status_code' => 404
                    ], 404);
                }

                // 5. الأخطاء العامة الأخرى (Server Error - 500)
                $statusCode = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;

                return response()->json([
                    'status' => false,
                    'message' => $e->getMessage() ?: 'Internal Server Error',
                    'errors' => null,
                    'status_code' => $statusCode
                ], $statusCode);
            }
        });

    })->create();