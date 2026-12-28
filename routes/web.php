<?php

use App\Http\Controllers\Api\WooCommerceBridgeController;
use Illuminate\Support\Facades\Route;

// Native Laravel WooCommerce Bridge for Taager (no WordPress required!)
Route::get('/wc-auth/v1/authorize', [WooCommerceBridgeController::class, 'authorizeForm']);
Route::post('/wc-auth/v1/approve', [WooCommerceBridgeController::class, 'approveAuth']);

Route::prefix('wp-json')->group(function () {
    Route::get('/', [WooCommerceBridgeController::class, 'discovery']);
    Route::get('/wc/v3', [WooCommerceBridgeController::class, 'discovery']);
    Route::get('/wc/v3/system_status', [WooCommerceBridgeController::class, 'systemStatus']);
    Route::get('/wc/v3/settings/general', [WooCommerceBridgeController::class, 'generalSettings']);

    Route::get('/wc/v3/products', [WooCommerceBridgeController::class, 'listProducts']);
    Route::post('/wc/v3/products', [WooCommerceBridgeController::class, 'createProduct']);
    Route::post('/wc/v3/products/batch', [WooCommerceBridgeController::class, 'batchProducts']);
    Route::get('/wc/v3/products/categories', [WooCommerceBridgeController::class, 'listCategories']);
    Route::post('/wc/v3/products/categories', [WooCommerceBridgeController::class, 'createCategory']);
    Route::get('/wc/v3/products/{id}', [WooCommerceBridgeController::class, 'getProduct'])->whereNumber('id');
    Route::put('/wc/v3/products/{id}', [WooCommerceBridgeController::class, 'updateProduct'])->whereNumber('id');
    Route::post('/wc/v3/products/{id}', [WooCommerceBridgeController::class, 'updateProduct'])->whereNumber('id');
    Route::delete('/wc/v3/products/{id}', [WooCommerceBridgeController::class, 'deleteProduct'])->whereNumber('id');
    Route::post('/wc/v3/products/{productId}/variations', [WooCommerceBridgeController::class, 'createVariation'])->whereNumber('productId');

    Route::get('/wc/v3/orders', [WooCommerceBridgeController::class, 'listOrders']);
    Route::get('/wc/v3/orders/{id}', [WooCommerceBridgeController::class, 'getOrder'])->whereNumber('id');
    Route::put('/wc/v3/orders/{id}', [WooCommerceBridgeController::class, 'updateOrder'])->whereNumber('id');
    Route::post('/wc/v3/orders/{id}', [WooCommerceBridgeController::class, 'updateOrder'])->whereNumber('id');

    Route::get('/wc/v3/webhooks', [WooCommerceBridgeController::class, 'listWebhooks']);
    Route::post('/wc/v3/webhooks', [WooCommerceBridgeController::class, 'createWebhook']);
    Route::delete('/wc/v3/webhooks/{id}', [WooCommerceBridgeController::class, 'deleteWebhook'])->whereNumber('id');

    Route::get('/wc/v3/shipping/zones', [WooCommerceBridgeController::class, 'shippingZones']);
    Route::post('/wc/v3/shipping/zones', [WooCommerceBridgeController::class, 'createShippingZone']);
    Route::any('/wc/v3/{any}', [WooCommerceBridgeController::class, 'fallbackWc'])->where('any', '.*');
});

// Serve the Vue 3 SPA shell for storefront, product landing pages (/p/{slug}), order tracking (/track), and admin (/admin)
Route::view('/{any?}', 'app')->where('any', '^(?!api|wp-json|wc-auth).*$');
