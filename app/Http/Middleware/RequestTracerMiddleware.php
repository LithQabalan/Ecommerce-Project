<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RequestTracerMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // 0. استثناء مسار الميكريكس عشان ما يعبي ملف اللوق بلا داعي
        if ($request->is('metrics')) {
            return $next($request);
        }

        // 1. التقاط الـ Trace ID القادم أو توليد واحد جديد كلياً
        $traceId = $request->header('X-Trace-ID', 'TRACE-' . strtoupper(Str::random(8)));
        
        // تثبيته في الـ Request ليبقى مرافقاً للطلب بكل مراحله
        $request->headers->set('X-Trace-ID', $traceId);

        // 2. تنفيذ الطلب الفعلي بالكونترولر والحصول على الرد
        $response = $next($request);

        // 3. قراءة الرد (إذا كان JSON) لتسجيل المخرجات
        $responseData = json_decode($response->getContent(), true) ?? $response->getContent();

        // 4. صياغة سجل الحدث بصيغة JSON مرتبة ومميزة
        $logPayload = [
            'timestamp'           => now()->format('Y-m-d H:i:s.v'),
            'trace_id'            => $traceId,
            'service'             => 'ECOMMERCE-API (' . gethostname() . ')',
            'endpoint'            => $request->method() . ' /' . $request->path(),
            'parameters_received' => $request->except(['password', 'token', '_token']),
            'output_returned'     => $responseData,
            'status'              => 'Processed successfully'
        ];

        // تسجيل اللوق مع JSON_PRETTY_PRINT ليظهر منسقاً ومرتباً تماماً للمعيد
        Log::channel('single')->info("TRACE_JSON::\n" . json_encode($logPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // 5. إرجاع الـ Trace ID ضمن ترويسة الرد (Response Headers) للعميل
        return $response->header('X-Trace-ID', $traceId);
    }
}