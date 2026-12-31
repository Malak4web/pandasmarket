<?php

return [
    'site_name' => 'باندا | PANDA',
    'brand_ar' => 'باندا مصر',
    'brand_en' => 'Panda Market',
    'tagline_ar' => 'على ذوقك، في سلة واحدة',
    'tagline_en' => 'One cart. Your style.',
    'canonical_url' => rtrim((string) env('SEO_CANONICAL_URL', env('APP_URL', 'https://pandasmarket.com')), '/'),
    'country_code' => 'EG',
    'currency' => 'EGP',
    'locale' => 'ar_EG',
    'hreflang' => 'ar-EG',
    'default_og_image' => '/images/brand/panda-3d-ar-dark.png',
    'logo_path' => '/images/brand/panda-3d-avatar.png',
    'indexnow_key' => (string) env('INDEXNOW_KEY', 'panda8f4c2e9a7b1d6f3a5c8e2b4d9a1f7c3e'),
    'google_site_verification' => (string) env('GOOGLE_SITE_VERIFICATION', '37RFCZxjUFznG6u5Slh0KoxhKDsy-0LsqSs0K4X-hrc'),
    'return_days' => 14,
    'delivery_min_days' => 2,
    'delivery_max_days' => 5,
    'handling_max_days' => 1,
    'promo_code' => 'PANDA10',
    'promo_discount_percent' => 10,
];
