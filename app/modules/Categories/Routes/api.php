<?php

use App\Http\Middleware\LogRequestInstance;
use Illuminate\Support\Facades\Route;
use App\Modules\Categories\Controllers\CategoryController;

Route::prefix('api/v1/categories')
    ->middleware(['auth:api',LogRequestInstance::class])
    ->group(function () {

        // عرض التصنيفات
        Route::get('/', [CategoryController::class, 'index']);

        // إضافة تصنيف
        Route::post('/', [CategoryController::class, 'store']);

        // تعديل تصنيف
        Route::patch('/{id}', [CategoryController::class, 'update']);

        // حذف تصنيف
        Route::delete('/{id}', [CategoryController::class, 'destroy']);
    });