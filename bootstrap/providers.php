<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Services\Inventory\InventoryServiceProvider::class,
    App\modules\Categories\Providers\CategoryServiceProvider::class,
    App\modules\Notifications\Providers\NotificationServiceProvider::class,
    App\modules\Orders\Providers\OrderServiceProvider::class,
    App\Modules\Products\Providers\ProductServiceProvider::class,
    App\modules\Users\Providers\UserServiceProvider::class,
];
