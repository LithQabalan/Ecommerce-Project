<?php

namespace App\modules\Orders\Providers;

use App\modules\Orders\Models\Order;

use Illuminate\Support\ServiceProvider;

class OrderServiceProvider extends ServiceProvider
{
  public function register(): void
    {
        //
    }

  public function boot(): void
    {
        // 1. المسارات (Routes)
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
