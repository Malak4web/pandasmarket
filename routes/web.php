<?php

use App\Http\Controllers\SeoDiscoveryController;
use App\Http\Controllers\SeoStorefrontController;
use Illuminate\Support\Facades\Route;

// SEO & AI Discovery Endpoints (XML Sitemaps, llms.txt, IndexNow)
Route::get('/sitemap.xml', [SeoDiscoveryController::class, 'sitemapIndex'])->name('seo.sitemap.index');
Route::get('/sitemap-pages.xml', [SeoDiscoveryController::class, 'sitemapPages'])->name('seo.sitemap.pages');
Route::get('/sitemap-categories.xml', [SeoDiscoveryController::class, 'sitemapCategories'])->name('seo.sitemap.categories');
Route::get('/sitemap-products.xml', [SeoDiscoveryController::class, 'sitemapProducts'])->name('seo.sitemap.products');
Route::get('/llms.txt', [SeoDiscoveryController::class, 'llmsTxt'])->name('seo.llms');
Route::get('/llms-full.txt', [SeoDiscoveryController::class, 'llmsFullTxt'])->name('seo.llms.full');
Route::get('/'.config('seo.indexnow_key').'.txt', [SeoDiscoveryController::class, 'indexNowKey'])->name('seo.indexnow.key');

// Storefront, Category, Product, Info & Utility Routes with Full Server-Side SEO/GEO/AEO Metadata & SSR Fallback
Route::get('/', [SeoStorefrontController::class, 'home'])->name('store.home');
Route::get('/category/{slug}', [SeoStorefrontController::class, 'category'])->name('store.category');
Route::get('/p/{slug}', [SeoStorefrontController::class, 'product'])->name('store.product');
Route::get('/track', [SeoStorefrontController::class, 'track'])->name('store.track');
Route::get('/admin', [SeoStorefrontController::class, 'admin'])->name('store.admin');
Route::get('/{page}', [SeoStorefrontController::class, 'infoPage'])
    ->whereIn('page', ['about', 'contact', 'returns', 'shipping', 'privacy', 'faq'])
    ->name('store.info');

// Unknown Non-API Routes Return Proper HTTP 404 (No Soft 404s)
Route::fallback([SeoStorefrontController::class, 'fallback']);
