<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureActiveBusinessUser;
use App\Http\Middleware\EnsureAdmin;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/user', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);

        Route::middleware(EnsureActiveBusinessUser::class)->apiResource('clients', ClientController::class);
        Route::middleware(EnsureActiveBusinessUser::class)->group(function (): void {
            Route::get('/products/options', [ProductController::class, 'options']);
            Route::apiResource('products', ProductController::class);
        });
        Route::middleware(EnsureAdmin::class)->apiResource('users', UserController::class);
    });
});
