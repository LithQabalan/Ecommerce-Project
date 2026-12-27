<?php

namespace App\Providers;

use App\Modules\Categories\Models\Category;
use App\modules\Notifications\Models\DeviceToken;
use App\modules\Notifications\Models\NotificationRecord;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Products\Models\Product;
use App\Modules\Users\Models\User;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
 
    }

    public function boot(): void
    {
        $models = [
            User::class,
            Category::class,
            Product::class,
            Order::class,
            OrderItem::class,
            DeviceToken::class,
            NotificationRecord::class,
        ];

       
        // أسماء الموديولات الخاصة بك
        $modules = ['Users', 'Products', 'Orders','Notifications', 'Categories'];

        foreach ($modules as $module) {
            $providerClass = "App\\Modules\\{$module}\\Providers\\{$module}ServiceProvider";
            
            // إذا كان الـ ServiceProvider موجوداً للموديول، قم بتسجيله تلقائياً
            if (class_exists($providerClass)) {
                $this->app->register($providerClass);
            }
        }

        // تسجيل الـ HTTP Macro الخاص بتمرير الـ Trace-ID تلقائياً لأي خدمة ميكروسيرفس خارجية
        Http::macro('traced', function () {
            $traceId = Request::header('X-Trace-ID', 'TRACE-UNKNOWN');
            
            return Http::withHeaders([
                'X-Trace-ID' => $traceId,
                'Accept'     => 'application/json',
            ]);
        });

        if (!app()->runningInConsole() && !request()->is('metrics', 'api/metrics')) {
            $instance = gethostname();
            Cache::increment("http_requests_{$instance}");
        }
    }
}