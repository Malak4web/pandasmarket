<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminTaagerController;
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

// Taager Egypt Webhook Receiver & Secured Daily Auto-Sync Cron Endpoint
Route::post('/webhooks/taager', [AdminTaagerController::class, 'webhook']);
Route::get('/cron/taager-daily-sync', [AdminTaagerController::class, 'cronDailySync'])->middleware('throttle:6,1');

// Admin Authentication (Brute-Force Protected: max 5 attempts/min)
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');

// Protected Admin & Full Taager Egypt API Integration Controls (Requires Admin Token!)
Route::prefix('admin')->middleware('admin.auth')->group(function () {
    Route::get('/me', [AdminAuthController::class, 'me']);
    Route::post('/logout', [AdminAuthController::class, 'logout']);
    Route::post('/change-password', [AdminAuthController::class, 'changePassword']);

    Route::get('/dashboard', [AdminTaagerController::class, 'dashboard']);
    Route::post('/taager/settings', [AdminTaagerController::class, 'updateSettings']);
    Route::post('/taager/login', [AdminTaagerController::class, 'taagerLogin']);
    Route::post('/taager/test', [AdminTaagerController::class, 'testConnection']);
    Route::post('/taager/sync/categories', [AdminTaagerController::class, 'syncCategories']);
    Route::post('/taager/sync/provinces', [AdminTaagerController::class, 'syncProvinces']);
    Route::post('/taager/sync/products', [AdminTaagerController::class, 'syncProducts']);
    Route::post('/taager/sync/all', [AdminTaagerController::class, 'syncAllProducts']);
    Route::post('/taager/bulk-import-categories', [AdminTaagerController::class, 'bulkImportCategories']);
    Route::post('/taager/bulk-import-products', [AdminTaagerController::class, 'bulkImportProducts']);
    Route::post('/taager/finalize-exact-sync', [AdminTaagerController::class, 'finalizeExactSync']);
    Route::post('/orders/{order}/push-taager', [AdminTaagerController::class, 'pushOrder']);
    Route::post('/orders/{order}/track-taager', [AdminTaagerController::class, 'trackOrder']);
    Route::patch('/orders/{order}/status', [AdminTaagerController::class, 'updateOrderStatus']);
    Route::patch('/products/{product}', [AdminTaagerController::class, 'updateProduct']);
});
