<?php

use App\Http\Middleware\LogRequestInstance;
use Illuminate\Support\Facades\Route;
use App\Modules\Users\Controllers\AuthController;

Route::prefix('api/v1/users')->group(function () {
    Route::middleware(['throttle:5,1', LogRequestInstance::class])->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // مسارات محمية تحتاج توكن JWT
    Route::middleware(['auth:api', LogRequestInstance::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});