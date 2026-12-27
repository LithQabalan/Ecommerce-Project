<?php

namespace App\modules\Categories\Providers;
use Illuminate\Support\ServiceProvider;

use App\Modules\Categories\Interfaces\CategoryServiceInterface;
use App\modules\Categories\Services\CategoryService;


class CategoryServiceProvider extends ServiceProvider
{
   public function register(): void
    {
        $this->app->bind(
    CategoryServiceInterface::class,
   CategoryService::class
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
