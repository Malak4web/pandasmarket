<?php

use App\Http\Controllers\Api\WooCommerceBridgeController;
use Illuminate\Support\Facades\Route;

// Native Laravel WooCommerce Bridge for Taager (no WordPress required!)
Route::get('/wc-auth/v1/authorize', [WooCommerceBridgeController::class, 'authorizeForm']);
Route::post('/wc-auth/v1/approve', [WooCommerceBridgeController::class, 'approveAuth']);

$registerWcRoutes = function (string $versionPrefix) {
    Route::prefix($versionPrefix)->group(function () {
        Route::get('/', [WooCommerceBridgeController::class, 'discovery']);
        Route::get('/system_status', [WooCommerceBridgeController::class, 'systemStatus']);
        Route::get('/settings/general', [WooCommerceBridgeController::class, 'generalSettings']);

        Route::get('/products', [WooCommerceBridgeController::class, 'listProducts']);
        Route::post('/products', [WooCommerceBridgeController::class, 'createProduct']);
        Route::post('/products/batch', [WooCommerceBridgeController::class, 'batchProducts']);
        Route::get('/products/categories', [WooCommerceBridgeController::class, 'listCategories']);
        Route::post('/products/categories', [WooCommerceBridgeController::class, 'createCategory']);
        Route::post('/products/categories/batch', [WooCommerceBridgeController::class, 'batchCategories']);
        Route::get('/products/{id}', [WooCommerceBridgeController::class, 'getProduct'])->whereNumber('id');
        Route::put('/products/{id}', [WooCommerceBridgeController::class, 'updateProduct'])->whereNumber('id');
        Route::post('/products/{id}', [WooCommerceBridgeController::class, 'updateProduct'])->whereNumber('id');
        Route::delete('/products/{id}', [WooCommerceBridgeController::class, 'deleteProduct'])->whereNumber('id');
        Route::post('/products/{productId}/variations', [WooCommerceBridgeController::class, 'createVariation'])->whereNumber('productId');

        Route::get('/orders', [WooCommerceBridgeController::class, 'listOrders']);
        Route::get('/orders/{id}', [WooCommerceBridgeController::class, 'getOrder'])->whereNumber('id');
        Route::put('/orders/{id}', [WooCommerceBridgeController::class, 'updateOrder'])->whereNumber('id');
        Route::post('/orders/{id}', [WooCommerceBridgeController::class, 'updateOrder'])->whereNumber('id');

        Route::get('/webhooks', [WooCommerceBridgeController::class, 'listWebhooks']);
        Route::post('/webhooks', [WooCommerceBridgeController::class, 'createWebhook']);
        Route::delete('/webhooks/{id}', [WooCommerceBridgeController::class, 'deleteWebhook'])->whereNumber('id');

        Route::get('/shipping/zones', [WooCommerceBridgeController::class, 'shippingZones']);
        Route::post('/shipping/zones', [WooCommerceBridgeController::class, 'createShippingZone']);
        Route::put('/shipping/zones/{zoneId}/locations', [WooCommerceBridgeController::class, 'updateShippingZoneLocations'])->whereNumber('zoneId');
        Route::get('/shipping/zones/{zoneId}/methods', [WooCommerceBridgeController::class, 'listShippingZoneMethods'])->whereNumber('zoneId');
        Route::post('/shipping/zones/{zoneId}/methods', [WooCommerceBridgeController::class, 'createShippingZoneMethod'])->whereNumber('zoneId');
        Route::put('/shipping/zones/{zoneId}/methods/{instanceId}', [WooCommerceBridgeController::class, 'updateShippingZoneMethod'])->whereNumber('zoneId')->whereNumber('instanceId');
        Route::any('/{any}', [WooCommerceBridgeController::class, 'fallbackWc'])->where('any', '.*');
    });
};

Route::prefix('wp-json')->group(function () use ($registerWcRoutes) {
    Route::get('/', [WooCommerceBridgeController::class, 'discovery']);
    $registerWcRoutes('wc/v3');
    $registerWcRoutes('wc/v2');
    Route::any('/{any}', [WooCommerceBridgeController::class, 'logUnmatchedWpJson'])->where('any', '.*');
});

// Serve the Vue 3 SPA shell for storefront, product landing pages (/p/{slug}), order tracking (/track), and admin (/admin)
Route::view('/{any?}', 'app')->where('any', '^(?!api|wp-json|wc-auth).*$');
