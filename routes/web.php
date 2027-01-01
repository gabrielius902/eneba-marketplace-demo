<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/system/status', 'app');
Route::view('/store', 'app');
Route::view('/products/{slug}', 'app');
Route::middleware('guest')->group(function () {
    Route::view('/login', 'app')->name('login');
    Route::view('/register', 'app');
});

// Same-origin session endpoints use the web group's cookies and CSRF middleware.
Route::prefix('api')->middleware('cache.headers:private;no_store')->group(function () {
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:5,1,register');
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:10,1,login');
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'store']);
    Route::patch('/cart/items/{offer}', [CartController::class, 'update'])->where('offer', '[1-9][0-9]{0,17}');
    Route::delete('/cart/items/{offer}', [CartController::class, 'destroy'])->where('offer', '[1-9][0-9]{0,17}');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [SessionController::class, 'me']);
        Route::post('/logout', [SessionController::class, 'logout']);
        Route::get('/checkout', [CartController::class, 'show']);
        Route::post('/checkout', CheckoutController::class)->middleware('throttle:10,1,checkout');
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show'])->where('order', '[1-9][0-9]{0,17}');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::view('/checkout', 'app');
    Route::view('/orders', 'app');
    Route::view('/orders/{order}', 'app')->where('order', '[1-9][0-9]{0,17}');
});
