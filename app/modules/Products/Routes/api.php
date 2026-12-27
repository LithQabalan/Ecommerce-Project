<?php

use App\Http\Middleware\LogRequestInstance;
use App\modules\Products\Controllers\ProductController;
use Illuminate\Support\Facades\Route;


Route::prefix('api/v1/products')
    ->middleware(['auth:api', 'admin', LogRequestInstance::class])
    ->group(function () {

      

        // إضافة منتج
        Route::post('/', [ProductController::class, 'store']);

        // تعديل منتج
        Route::patch('/{id}', [ProductController::class, 'update']);

        // حذف منتج
        Route::delete('/{id}', [ProductController::class, 'destroy']);

       
    });
    Route::prefix('api/v1/products')->middleware([LogRequestInstance::class])->group(function () {
        // عرض المنتجات بدون الحاجة لتسجيل الدخول
        Route::get('/', [ProductController::class, 'index']);
    }); 


  