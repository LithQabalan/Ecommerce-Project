<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

// 1. المسار الرئيسي (Requests + Latency)
Route::get('/', function () {
    $start = microtime(true);
    $instance = env('APP_NAME', 'Instance-1');
    
    Cache::increment("http_requests_{$instance}");

    $response = view('welcome');

    $durationMs = round((microtime(true) - $start) * 1000, 2);
    Cache::put("http_duration_ms_{$instance}", $durationMs, 300);

    return $response;
});

// 2. مسار اختبار أخطاء الخادم والاستثناءات (500 Server Error)
Route::get('/test-error', function () {
    $instance = env('APP_NAME', 'Instance-1');
    
    Cache::increment("http_requests_{$instance}");
    Cache::increment("http_errors_{$instance}"); // تسجيل خطأ الخادم 500

    return response("Simulated 500 Server Error on {$instance}", 500);
});

// 3. مسار المقاييس لبروميثيوس وجرافانا
Route::get('/metrics', function () {
    $instances = ['Instance-1', 'Instance-2', 'Instance-3'];

    // عداد الطلبات الكلي
    $output = "# HELP app_http_requests_total Total HTTP requests per app instance\n";
    $output .= "# TYPE app_http_requests_total counter\n";
    foreach ($instances as $inst) {
        $requests = Cache::get("http_requests_{$inst}", 0);
        $output .= "app_http_requests_total{app_instance=\"{$inst}\"} {$requests}\n";
    }

    // مقياس زمن الاستجابة بالمللي ثانية
    $output .= "\n# HELP app_http_request_duration_ms Last HTTP request response time in milliseconds\n";
    $output .= "# TYPE app_http_request_duration_ms gauge\n";
    foreach ($instances as $inst) {
        $duration = Cache::get("http_duration_ms_{$inst}", 0);
        $output .= "app_http_request_duration_ms{app_instance=\"{$inst}\"} {$duration}\n";
    }

    // عداد أخطاء السيرفر والاستثناءات (500 Errors)
    $output .= "\n# HELP app_http_errors_total Total HTTP server errors (500) per app instance\n";
    $output .= "# TYPE app_http_errors_total counter\n";
    foreach ($instances as $inst) {
        $errors = Cache::get("http_errors_{$inst}", 0);
        $output .= "app_http_errors_total{app_instance=\"{$inst}\"} {$errors}\n";
    }

    return response($output, 200)->header('Content-Type', 'text/plain; version=0.0.4');
});
Route::get('/dispatch-jobs', function () {
    for ($i = 1; $i <= 15; $i++) {
        \App\Modules\Notifications\Jobs\SendOrderEmailJob::dispatch(['id' => $i, 'total' => 100], 'test@example.com');
    }
    return "تم ضخ 15 مهمة في الطابور بنجاح!";
});