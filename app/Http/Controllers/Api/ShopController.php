<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\TaagerSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function bootstrap(): JsonResponse
    {
        $settings = TaagerSetting::current();

        $categories = Category::where('is_active', true)
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->get();

        $governorates = Governorate::where('is_active', true)
            ->orderBy('shipping_fee')
            ->orderBy('name')
            ->get();

        $featured = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        return response()->json([
            'store' => [
                'name' => 'باندا شوب | Panda Shop',
                'country' => 'مصر',
                'currency' => 'ج.م',
                'free_shipping_threshold' => (float) $settings->free_shipping_threshold,
                'taager_connected' => !empty($settings->api_key) || !empty($settings->bearer_token),
            ],
            'categories' => $categories,
            'governorates' => $governorates,
            'featured_products' => $featured,
            'promo_coupons' => Coupon::where('is_active', true)->get(['code', 'type', 'value', 'min_order']),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::with('category:id,name,slug,icon')
            ->where('is_active', true);

        if ($cat = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $cat)->orWhere('id', $cat));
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

        return response()->json([
            'products' => $query->limit(60)->get(),
        ]);
    }

    public function productLanding(string $slug): JsonResponse
    {
        $product = Product::with([
            'category:id,name,slug,icon',
            'crossSellLinks.crossSellProduct.category:id,name,slug,icon',
        ])->where('slug', $slug)->where('is_active', true)->firstOrFail();

        $bumpLink = $product->crossSellLinks->firstWhere('type', 'bump');
        $upsellLink = $product->crossSellLinks->firstWhere('type', 'upsell');
        $crossSellLinks = $product->crossSellLinks->where('type', 'cross_sell')->values();

        $formatOffer = function ($link) {
            if (!$link || !$link->crossSellProduct || !$link->crossSellProduct->is_active) {
                return null;
            }
            $target = $link->crossSellProduct;
            $discount = (int) $link->discount_percent;
            $offerPrice = ceil(($target->selling_price * (1 - $discount / 100)) / 5) * 5;

            return [
                'id' => $target->id,
                'slug' => $target->slug,
                'taager_sku' => $target->taager_sku,
                'title' => $target->title,
                'primary_image' => $target->primary_image,
                'original_price' => (float) $target->selling_price,
                'offer_price' => (float) $offerPrice,
                'discount_percent' => $discount,
                'pitch' => $link->pitch,
                'category' => $target->category,
            ];
        };

        $crossSells = $crossSellLinks->map($formatOffer)->filter()->values();

        // Fallback cross-sells if none wired yet
        if ($crossSells->isEmpty()) {
            $crossSells = Product::with('category:id,name,slug,icon')
                ->where('is_active', true)
                ->where('id', '!=', $product->id)
                ->orderByDesc('is_featured')
                ->limit(4)
                ->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'slug' => $t->slug,
                    'taager_sku' => $t->taager_sku,
                    'title' => $t->title,
                    'primary_image' => $t->primary_image,
                    'original_price' => (float) $t->selling_price,
                    'offer_price' => (float) (ceil(($t->selling_price * 0.85) / 5) * 5),
                    'discount_percent' => 15,
                    'pitch' => 'يُشترى معاً باستمرار',
                    'category' => $t->category,
                ]);
        }

        return response()->json([
            'product' => $product,
            'order_bump' => $formatOffer($bumpLink),
            'post_purchase_upsell' => $formatOffer($upsellLink),
            'cross_sells' => $crossSells,
        ]);
    }

    public function cartCrossSells(Request $request): JsonResponse
    {
        $exclude = array_map('intval', (array) $request->query('exclude', []));

        $items = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->when(!empty($exclude), fn ($q) => $q->whereNotIn('id', $exclude))
            ->orderByDesc('is_featured')
            ->limit(4)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'slug' => $t->slug,
                'taager_sku' => $t->taager_sku,
                'title' => $t->title,
                'primary_image' => $t->primary_image,
                'original_price' => (float) $t->selling_price,
                'offer_price' => (float) (ceil(($t->selling_price * 0.85) / 5) * 5),
                'discount_percent' => 15,
            ]);

        return response()->json(['items' => $items]);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $code = strtoupper(trim((string) $request->input('code', '')));
        $subtotal = (float) $request->input('subtotal', 0);

        $coupon = Coupon::where('code', $code)->where('is_active', true)->first();
        if (!$coupon) {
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
            'discount' => $discount,
            'free_shipping' => $freeShipping,
            'message' => $freeShipping ? 'مبروك! حصلت على شحن مجاني 🎉' : "تم تطبيق خصم {$discount} ج.م بنجاح 🎉",
        ]);
    }
}
