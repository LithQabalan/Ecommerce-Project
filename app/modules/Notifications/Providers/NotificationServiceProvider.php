<?php

namespace App\Modules\Notifications\Providers;

use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
   public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 1. المسارات
        $routePath = __DIR__ . '/../Routes/api.php';
        if (file_exists($routePath)) {
            $this->loadRoutesFrom($routePath);
        }

        // 2. الـ Migrations
        $migrationPath = __DIR__ . '/../Migrations';
        if (is_dir($migrationPath)) {
            $this->loadMigrationsFrom($migrationPath);
        }

        $viewPath = __DIR__ . '/../Resources/views';
        if (is_dir($viewPath)) {
            $this->loadViewsFrom($viewPath, 'notifications');
        }
    }
}
