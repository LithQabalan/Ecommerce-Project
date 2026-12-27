<?php

namespace App\Modules\Products\Providers;

use App\Modules\Products\Interfaces\ProductServiceInterface;
use App\Modules\Products\Services\ProductService;
use Illuminate\Support\ServiceProvider;

class ProductServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            ProductServiceInterface::class,
            ProductService::class
        );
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
    }
}