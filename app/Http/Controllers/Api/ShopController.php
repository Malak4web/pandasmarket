<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\TaagerSetting;
use App\Services\SafkaService;
use App\Services\SeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function bootstrap(): JsonResponse
    {
        $settings = TaagerSetting::current();

        // Build clean category tree with recursive product counts (always excluding wholesale category)
        $allCats = Category::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('taager_id')
                    ->orWhereNotIn('taager_id', ['11', '135', '475']);
            })
            ->where('name', 'not like', '%تاجر جملة%')
            ->where('name', 'not like', '%تاجر جمله%')
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $byParent = $allCats->groupBy('parent_id');
        $calcTotal = function (int $catId) use (&$calcTotal, $byParent, $allCats): int {
            $cat = $allCats->firstWhere('id', $catId);
            $sum = (int) ($cat?->products_count ?? 0);
            foreach ($byParent->get($catId, collect()) as $child) {
                $sum += $calcTotal($child->id);
            }

            return $sum;
        };

        $topCategories = $allCats->whereNull('parent_id')->values()->map(function ($cat) use ($byParent, $calcTotal) {
            $children = $byParent->get($cat->id, collect())->map(function ($child) use ($byParent, $calcTotal) {
                $grandChildren = $byParent->get($child->id, collect())->map(fn ($gc) => [
                    'id' => $gc->id,
                    'taager_id' => $gc->taager_id,
                    'name' => $gc->name,
                    'slug' => $gc->slug,
                    'icon' => $gc->icon,
                    'products_count' => (int) $gc->products_count,
                ])->values();

                return [
                    'id' => $child->id,
                    'taager_id' => $child->taager_id,
                    'name' => $child->name,
                    'slug' => $child->slug,
                    'icon' => $child->icon,
                    'products_count' => $calcTotal($child->id),
                    'children' => $grandChildren,
                ];
            })->values();

            return [
                'id' => $cat->id,
                'taager_id' => $cat->taager_id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'icon' => $cat->icon,
                'products_count' => $calcTotal($cat->id),
                'children' => $children,
            ];
        });

        $governorates = Governorate::where('is_active', true)
            ->orderBy('shipping_fee')
            ->orderBy('name')
            ->get();

        $totalProducts = Product::where('is_active', true)->count();

        $candidates = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(120)
            ->get()
            ->filter(fn (Product $p) => ! SafkaService::isNicheOrSensitiveTitle((string) $p->title))
            ->values();

        $ranked = $candidates
            ->sortByDesc(fn (Product $p) => SafkaService::storefrontAppealScore($p))
            ->values();

        $featured = $ranked->take(12)->values();
        $featuredTopIds = $featured->take(4)->pluck('id')->all();

        // Curate 6 diverse, visually appealing mass-market products for Weekly Picks
        $weeklyPool = $ranked->reject(fn (Product $p) => in_array($p->id, $featuredTopIds, true))->values();
        $weeklyPicks = collect();
        $catCounts = [];
        foreach ($weeklyPool as $p) {
            $slug = $p->category?->slug ?? 'other';
            if (($catCounts[$slug] ?? 0) >= 2) {
                continue;
            }
            $weeklyPicks->push($p);
            $catCounts[$slug] = ($catCounts[$slug] ?? 0) + 1;
            if ($weeklyPicks->count() >= 6) {
                break;
            }
        }
        if ($weeklyPicks->count() < 6) {
            $pickedIds = $weeklyPicks->pluck('id')->all();
            foreach ($weeklyPool as $p) {
                if (! in_array($p->id, $pickedIds, true)) {
                    $weeklyPicks->push($p);
                    if ($weeklyPicks->count() >= 6) {
                        break;
                    }
                }
            }
        }

        return response()->json([
            'store' => [
                'name' => 'باندا | PANDA',
                'country' => 'مصر',
                'currency' => 'ج.م',
                'free_shipping_threshold' => (float) $settings->free_shipping_threshold,
                'total_products' => $totalProducts,
                'total_categories' => $allCats->count(),
            ],
            'categories' => $topCategories,
            'governorates' => $governorates,
            'featured_products' => $featured,
            'weekly_picks' => $weeklyPicks->values(),
            'promo_coupons' => Coupon::where('is_active', true)->get(['code', 'type', 'value', 'min_order']),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::with('category:id,name,slug,icon')
            ->where('is_active', true);

        if ($catParam = $request->query('category')) {
            $cat = Category::where('slug', $catParam)->orWhere('id', $catParam)->orWhere('taager_id', $catParam)->first();
            if ($cat) {
                // Include this category AND all its descendant subcategories!
                $ids = [$cat->id];
                $level1 = Category::where('parent_id', $cat->id)->pluck('id')->all();
                $ids = array_merge($ids, $level1);
                if (! empty($level1)) {
                    $level2 = Category::whereIn('parent_id', $level1)->pluck('id')->all();
                    $ids = array_merge($ids, $level2);
                }
                $query->whereIn('category_id', array_unique($ids));
            }
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('short_pitch', 'like', "%{$search}%")
                    ->orWhere('taager_sku', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        match ($request->query('sort', 'featured')) {
            'price_asc' => $query->orderBy('selling_price', 'asc'),
            'price_desc' => $query->orderBy('selling_price', 'desc'),
            'newest' => $query->orderByDesc('id'),
            default => $query->orderByDesc('is_featured')->orderByDesc('id'),
        };

        $perPage = min(60, max(12, (int) $request->query('per_page', 24)));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'products' => $paginated->items(),
            'total' => $paginated->total(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
        ]);
    }

    public function productLanding(string $slug, SafkaService $safka): JsonResponse
    {
        $product = Product::with([
            'category:id,name,slug,icon',
            'crossSellLinks.crossSellProduct.category:id,name,slug,icon',
        ])->where('slug', $slug)->where('is_active', true)->first();

        $redirectedFrom = null;
        if (! $product) {
            $product = $this->resolveReplacementProduct($slug);
            if (! $product) {
                abort(404, 'المنتج غير متاح حالياً.');
            }
            $redirectedFrom = $slug;
        }

        if ($product->taager_product_id && $safka->hasCredentials() && (! $product->synced_at || $product->synced_at->lt(now()->subMinutes(30)))) {
            $product = $safka->refreshProduct($product);
            $product->load(['category:id,name,slug,icon', 'crossSellLinks.crossSellProduct.category:id,name,slug,icon']);
        }

        $bumpLink = $product->crossSellLinks->firstWhere('type', 'bump');
        $upsellLink = $product->crossSellLinks->firstWhere('type', 'upsell');
        $crossSellLinks = $product->crossSellLinks->where('type', 'cross_sell')->values();

        $formatOffer = function ($link) {
            if (! $link || ! $link->crossSellProduct || ! $link->crossSellProduct->is_active) {
                return null;
            }
            $target = $link->crossSellProduct;
            $origPrice = (float) $target->selling_price;
            $discount = (int) $link->discount_percent;
            $rawOffer = ceil(($origPrice * (1 - $discount / 100)) / 5) * 5;
            $minSafe = $target->taager_wholesale_price > 0
                ? ceil(max($target->taager_wholesale_price + 40, $target->taager_wholesale_price * 1.15) / 5) * 5
                : $rawOffer;
            $offerPrice = min($origPrice, max($rawOffer, $minSafe));
            $actualDiscount = $origPrice > 0
                ? max(0, (int) round((($origPrice - $offerPrice) / $origPrice) * 100))
                : 0;

            return [
                'id' => $target->id,
                'slug' => $target->slug,
                'taager_sku' => $target->taager_sku,
                'title' => $target->title,
                'primary_image' => $target->primary_image,
                'original_price' => $origPrice,
                'offer_price' => (float) $offerPrice,
                'discount_percent' => $actualDiscount,
                'pitch' => $link->pitch,
                'category' => $target->category,
            ];
        };

        $crossSells = $crossSellLinks->map($formatOffer)->filter()->values();

        if ($crossSells->isEmpty()) {
            $crossSells = Product::with('category:id,name,slug,icon')
                ->where('is_active', true)
                ->where('id', '!=', $product->id)
                ->orderByDesc('is_featured')
                ->limit(4)
                ->get()
                ->map(function ($t) {
                    $origPrice = (float) $t->selling_price;
                    $rawOffer = ceil(($origPrice * 0.85) / 5) * 5;
                    $minSafe = $t->taager_wholesale_price > 0
                        ? ceil(max($t->taager_wholesale_price + 40, $t->taager_wholesale_price * 1.15) / 5) * 5
                        : 0;
                    $offerPrice = min($origPrice, max($rawOffer, $minSafe));
                    $actualDiscount = $origPrice > 0
                        ? max(0, (int) round((($origPrice - $offerPrice) / $origPrice) * 100))
                        : 0;

                    return [
                        'id' => $t->id,
                        'slug' => $t->slug,
                        'taager_sku' => $t->taager_sku,
                        'title' => $t->title,
                        'primary_image' => $t->primary_image,
                        'original_price' => $origPrice,
                        'offer_price' => (float) $offerPrice,
                        'discount_percent' => $actualDiscount,
                        'pitch' => 'يُشترى معاً باستمرار',
                        'category' => $t->category,
                    ];
                });
        }

        $seo = app(SeoService::class);
        if (! empty($product->faqs)) {
            $product->setAttribute('faqs', $seo->productFaqs($product));
        }

        return response()->json([
            'product' => $product,
            'redirected_from' => $redirectedFrom,
            'order_bump' => $formatOffer($bumpLink),
            'post_purchase_upsell' => $formatOffer($upsellLink),
            'cross_sells' => $crossSells,
        ]);
    }

    /**
     * Resolve deactivated/legacy ad links (e.g., old Taager slugs such as knives) to the closest active product.
     */
    protected function resolveReplacementProduct(string $slug): ?Product
    {
        $inactive = Product::where('slug', $slug)->first();
        $keywords = [];

        if ($inactive && $inactive->title) {
            $words = preg_split('/[\s\-_\/|]+/u', mb_strtolower($inactive->title));
            $keywords = array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, ['عرض', 'طقم', 'قطع', 'قطعة', 'ثلاث', 'جديد', 'اصلي', 'أصلي'], true)));
        }

        $slugLower = mb_strtolower($slug);
        $aliasMap = [
            'skakyn' => 'سكاكين',
            'skyn' => 'سكين',
            'knives' => 'سكاكين',
            'knife' => 'سكين',
            'shahn' => 'شاحن',
            'charger' => 'شاحن',
            'kshaf' => 'كشاف',
            'msaj' => 'مساج',
            'massage' => 'مساج',
        ];
        foreach ($aliasMap as $latin => $arabic) {
            if (str_contains($slugLower, $latin)) {
                array_unshift($keywords, $arabic);
            }
        }

        foreach (array_slice(array_unique($keywords), 0, 4) as $kw) {
            $match = Product::with([
                'category:id,name,slug,icon',
                'crossSellLinks.crossSellProduct.category:id,name,slug,icon',
            ])
                ->where('is_active', true)
                ->where('title', 'like', "%{$kw}%")
                ->orderByDesc('is_featured')
                ->orderByDesc('stock')
                ->first();
            if ($match) {
                return $match;
            }
        }

        if ($inactive && $inactive->category_id) {
            return Product::with([
                'category:id,name,slug,icon',
                'crossSellLinks.crossSellProduct.category:id,name,slug,icon',
            ])
                ->where('is_active', true)
                ->where('category_id', $inactive->category_id)
                ->orderByDesc('is_featured')
                ->orderByDesc('stock')
                ->first();
        }

        return null;
    }

    public function cartCrossSells(Request $request): JsonResponse
    {
        $exclude = array_map('intval', (array) $request->query('exclude', []));

        $items = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->when(! empty($exclude), fn ($q) => $q->whereNotIn('id', $exclude))
            ->orderByDesc('is_featured')
            ->limit(4)
            ->get()
            ->map(function ($t) {
                $origPrice = (float) $t->selling_price;
                $rawOffer = ceil(($origPrice * 0.85) / 5) * 5;
                $minSafe = $t->taager_wholesale_price > 0
                    ? ceil(max($t->taager_wholesale_price + 40, $t->taager_wholesale_price * 1.15) / 5) * 5
                    : 0;
                $offerPrice = min($origPrice, max($rawOffer, $minSafe));
                $actualDiscount = $origPrice > 0
                    ? max(0, (int) round((($origPrice - $offerPrice) / $origPrice) * 100))
                    : 0;

                return [
                    'id' => $t->id,
                    'slug' => $t->slug,
                    'taager_sku' => $t->taager_sku,
                    'title' => $t->title,
                    'primary_image' => $t->primary_image,
                    'original_price' => $origPrice,
                    'offer_price' => (float) $offerPrice,
                    'discount_percent' => $actualDiscount,
                ];
            });

        return response()->json(['items' => $items]);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $code = strtoupper(trim((string) $request->input('code', '')));
        $subtotal = (float) $request->input('subtotal', 0);

        $coupon = Coupon::where('code', $code)->where('is_active', true)->first();
        if (! $coupon) {
            return response()->json(['ok' => false, 'message' => 'كود الخصم غير صحيح أو منتهي الصلاحية.'], 422);
        }
        if ($coupon->max_uses && $coupon->uses >= $coupon->max_uses) {
            return response()->json(['ok' => false, 'message' => 'تم استنفاد الحد الأقصى لاستخدام هذا الكود.'], 422);
        }
        if ($subtotal < (float) $coupon->min_order) {
            return response()->json([
                'ok' => false,
                'message' => "الحد الأدنى لاستخدام الكود هو {$coupon->min_order} ج.م.",
            ], 422);
        }

        $discount = 0;
        $freeShipping = false;

        if ($coupon->type === 'percent') {
            $discount = round($subtotal * ($coupon->value / 100), 2);
        } elseif ($coupon->type === 'fixed') {
            $discount = min($subtotal, (float) $coupon->value);
        } elseif ($coupon->type === 'free_shipping') {
            $freeShipping = true;
        }

        return response()->json([
            'ok' => true,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => (float) $coupon->value,
            'min_order' => (float) $coupon->min_order,
            'discount' => $discount,
            'free_shipping' => $freeShipping,
            'message' => $freeShipping ? 'مبروك! حصلت على شحن مجاني 🎉' : "تم تطبيق خصم {$discount} ج.م بنجاح 🎉",
        ]);
    }
}
