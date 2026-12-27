<?php

use App\Http\Middleware\LogRequestInstance;
use Illuminate\Support\Facades\Route;
use App\modules\Orders\Controllers\OrderController ;



Route::prefix('api/v1/orders')
    ->middleware(['auth:api', LogRequestInstance::class])
    ->group(function () {

        Route::post('/', [OrderController::class, 'store']);

   
        Route::get('/', [OrderController::class, 'index']);

        Route::get('/{order}', [OrderController::class, 'show']);

    });
    Route::prefix('api/v1/orders')
    ->middleware(['auth:api', 'admin', LogRequestInstance::class])
    ->group(function () {
        Route::patch('/{order}', [OrderController::class, 'updateStatus']);

    
      });
  