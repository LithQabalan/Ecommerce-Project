<?php

namespace App\modules\Users\Providers;

use App\Modules\Users\Interfaces\UserServiceInterface;
use App\Modules\Users\Services\UserService;
use Illuminate\Support\ServiceProvider;

class UserServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserServiceInterface::class, UserService::class);
    }

    public function boot(): void
    {
        // 1. مسارات الـ API الخاصة بالمستخدمين
        $routePath = __DIR__ . '/../Routes/api.php';
        if (file_exists($routePath)) {
            $this->loadRoutesFrom($routePath);
        }

        // 2. الجداول الخاصة بالمستخدمين
        $migrationPath = __DIR__ . '/../Migrations';
        if (is_dir($migrationPath)) {
            $this->loadMigrationsFrom($migrationPath);
        }
    }
}
