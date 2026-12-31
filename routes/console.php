<?php

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Product;
use App\Services\SafkaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('panda:audit-fix', function (SafkaService $safka) {
    $catMap = Category::where('is_active', true)->get()->keyBy('slug')->all();
    $required = ['electronics', 'clothing', 'health-beauty', 'home', 'entertainment'];
    foreach ($required as $slug) {
        if (!isset($catMap[$slug])) {
            $this->error("Missing active category: {$slug}");
            return 1;
        }
    }

    $reclassified = 0;
    $bundlesFixed = 0;
    $featuredFixed = 0;

    Product::chunkById(100, function ($products) use ($safka, $catMap, &$reclassified, &$bundlesFixed, &$featuredFixed) {
        foreach ($products as $p) {
            $newCat = $safka->classifyCategory((string) $p->title, (string) $p->description, $catMap);
            $newBundles = SafkaService::calculateBundles((float) $p->selling_price, (float) $p->taager_wholesale_price);
            $updates = [];

            if ((int) $p->category_id !== (int) $newCat->id) {
                $updates['category_id'] = $newCat->id;
                $reclassified++;
            }
            if ($p->bundle_offers !== $newBundles) {
                $updates['bundle_offers'] = $newBundles;
                $bundlesFixed++;
            }
            if ($p->is_featured && SafkaService::isNicheOrSensitiveTitle((string) $p->title)) {
                $updates['is_featured'] = false;
                $featuredFixed++;
            }

            if (!empty($updates)) {
                $p->update($updates);
            }
        }
    });

    // Unify governorate delivery_days with Safka policy (2-5 business days)
    Governorate::chunkById(50, function ($govs) {
        foreach ($govs as $g) {
            $fee = (float) $g->shipping_fee;
            $days = $fee <= 85 ? '2-3 أيام عمل' : ($fee <= 95 ? '2-4 أيام عمل' : '3-5 أيام عمل');
            if ($g->delivery_days !== $days) {
                $g->update(['delivery_days' => $days]);
            }
        }
    });

    $this->info("Done! Reclassified: {$reclassified}, Bundles fixed: {$bundlesFixed}, Niche featured removed: {$featuredFixed}.");
    return 0;
})->purpose('Reclassify all products, recalculate exact bundle discounts, clean featured flags, and unify Safka delivery days');
