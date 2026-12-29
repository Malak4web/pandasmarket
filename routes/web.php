<?php

use Illuminate\Support\Facades\Route;

// Serve the Vue 3 SPA shell for storefront, product landing pages (/p/{slug}), order tracking (/track), and admin (/admin)
Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
