<?php

use App\Http\Controllers\Api\AdminTaagerController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ShopController;
use Illuminate\Support\Facades\Route;

// Public Storefront & High-Converting Landing Page APIs
Route::get('/bootstrap', [ShopController::class, 'bootstrap']);
Route::get('/products', [ShopController::class, 'products']);
Route::get('/products/{slug}', [ShopController::class, 'productLanding']);
Route::get('/cart/cross-sells', [ShopController::class, 'cartCrossSells']);
Route::post('/coupons/validate', [ShopController::class, 'validateCoupon']);

// Fast 1-Step COD Checkout, Post-Purchase 1-Click Upsell & Order Tracking
Route::post('/orders', [OrderController::class, 'store']);
Route::post('/orders/{orderNumber}/upsell', [OrderController::class, 'acceptUpsell']);
Route::get('/orders/track', [OrderController::class, 'track']);

// Taager Egypt Webhook Receiver
Route::post('/webhooks/taager', [AdminTaagerController::class, 'webhook']);

// Admin & Full Taager Egypt API Integration Controls
Route::prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminTaagerController::class, 'dashboard']);
    Route::post('/taager/settings', [AdminTaagerController::class, 'updateSettings']);
    Route::post('/taager/login', [AdminTaagerController::class, 'taagerLogin']);
    Route::post('/taager/test', [AdminTaagerController::class, 'testConnection']);
    Route::post('/taager/sync/categories', [AdminTaagerController::class, 'syncCategories']);
    Route::post('/taager/sync/provinces', [AdminTaagerController::class, 'syncProvinces']);
    Route::post('/taager/sync/products', [AdminTaagerController::class, 'syncProducts']);
    Route::post('/orders/{order}/push-taager', [AdminTaagerController::class, 'pushOrder']);
    Route::post('/orders/{order}/track-taager', [AdminTaagerController::class, 'trackOrder']);
    Route::patch('/orders/{order}/status', [AdminTaagerController::class, 'updateOrderStatus']);
    Route::patch('/products/{product}', [AdminTaagerController::class, 'updateProduct']);
});
