<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ShopController;
use Illuminate\Support\Facades\Route;

// Public Storefront & High-Converting Landing Page APIs
Route::get('/bootstrap', [ShopController::class, 'bootstrap']);
Route::get('/products', [ShopController::class, 'products']);
Route::get('/products/{slug}', [ShopController::class, 'productLanding']);
Route::get('/cart/cross-sells', [ShopController::class, 'cartCrossSells']);
Route::post('/coupons/validate', [ShopController::class, 'validateCoupon'])->middleware('throttle:20,1');

// Fast 1-Step COD Checkout, Post-Purchase 1-Click Upsell & Order Tracking (Rate-Limited)
Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:15,1');
Route::post('/orders/{orderNumber}/upsell', [OrderController::class, 'acceptUpsell'])->middleware('throttle:15,1');
Route::get('/orders/track', [OrderController::class, 'track'])->middleware('throttle:20,1');

// Safka Official Webhooks (Order status updates + Direct product push) & 4-Hour Auto-Sync Cron
Route::post('/webhooks/safka', [AdminDashboardController::class, 'safkaOrderWebhook']);
Route::post('/webhooks/safka/product', [AdminDashboardController::class, 'safkaProductWebhook']);
Route::get('/cron/safka-sync', [AdminDashboardController::class, 'cronSafkaSync'])->middleware('throttle:6,1');

// Admin Authentication (Brute-Force Protected: max 5 attempts/min)
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');

// Protected Admin Dashboard & Safka Public API Controls (Requires Admin Token)
Route::prefix('admin')->middleware('admin.auth')->group(function () {
    Route::get('/me', [AdminAuthController::class, 'me']);
    Route::post('/logout', [AdminAuthController::class, 'logout']);
    Route::post('/change-password', [AdminAuthController::class, 'changePassword']);

    Route::get('/dashboard', [AdminDashboardController::class, 'dashboard']);
    Route::post('/settings', [AdminDashboardController::class, 'updateSettings']);
    Route::post('/safka/test', [AdminDashboardController::class, 'testSafka']);
    Route::post('/safka/sync/all', [AdminDashboardController::class, 'syncSafkaAll']);
    Route::post('/orders/{order}/push-safka', [AdminDashboardController::class, 'pushOrderToSafka']);
    Route::patch('/orders/{order}/status', [AdminDashboardController::class, 'updateOrderStatus']);
    Route::patch('/products/{product}', [AdminDashboardController::class, 'updateProduct']);
    Route::post('/products/bulk-price', [AdminDashboardController::class, 'bulkUpdatePrices']);
});
