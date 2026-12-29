<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\TaagerSetting;
use App\Services\TaagerService;
use App\Services\WooCommerceBridgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function store(Request $request, TaagerService $taager, WooCommerceBridgeService $wcBridge): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'min:3', 'max:120'],
            'customer_phone' => ['required', 'regex:/^01[0125][0-9]{8}$/'],
            'customer_alt_phone' => ['nullable', 'regex:/^01[0125][0-9]{8}$/'],
            'governorate_id' => ['required', 'exists:governorates,id'],
            'city_zone' => ['nullable', 'string', 'max:120'],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'source_product_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.variant_label' => ['nullable', 'string', 'max:120'],
            'items.*.is_bump' => ['nullable', 'boolean'],
            'items.*.discount_percent' => ['nullable', 'integer', 'min:0', 'max:60'],
        ], [
            'customer_name.required' => 'من فضلك اكتب اسمك بالكامل.',
            'customer_phone.required' => 'من فضلك اكتب رقم الموبايل.',
            'customer_phone.regex' => 'رقم الموبايل المصري لازم يكون 11 رقم ويبدأ بـ 010 أو 011 أو 012 أو 015.',
            'customer_alt_phone.regex' => 'الرقم البديل لازم يكون رقم موبايل مصري صحيح (11 رقم).',
            'governorate_id.required' => 'اختار المحافظة لحساب الشحن.',
            'address.required' => 'اكتب العنوان بالتفصيل عشان المندوب يوصلك بسرعة.',
        ]);

        $settings = TaagerSetting::current();
        $governorate = Governorate::findOrFail($validated['governorate_id']);

        $order = DB::transaction(function () use ($validated, $governorate, $settings, $taager) {
            $subtotal = 0;
            $totalWholesale = 0;
            $bundleFreeShipping = false;
            $lineItemsData = [];

            foreach ($validated['items'] as $row) {
                $product = Product::findOrFail($row['product_id']);
                // Live pre-order alignment with Taager if product hasn't been verified in the last 5 minutes
                if ($product->taager_product_id && $taager->hasCredentials() && (!$product->synced_at || $product->synced_at->lt(now()->subMinutes(5)))) {
                    $product = $taager->enrichProductDetails($product);
                }
                if (!$product->is_active || $product->stock <= 0) {
                    abort(422, "عذراً، المنتج ({$product->title}) غير متاح حالياً في المخزن.");
                }
                if (!empty($row['variant_label']) && is_array($product->variants)) {
                    foreach ($product->variants as $v) {
                        if (($v['label'] ?? '') === $row['variant_label'] && ($v['in_stock'] ?? true) === false) {
                            abort(422, "عذراً، الخيار ({$row['variant_label']}) غير متوفر حالياً. يرجى اختيار مقاس أو لون آخر متاح.");
                        }
                    }
                }
                $qty = (int) $row['quantity'];
                $isBump = (bool) ($row['is_bump'] ?? false);
                $extraDiscount = (int) ($row['discount_percent'] ?? 0);

                $unitPrice = (float) $product->selling_price;

                // Apply bundle offer pricing if matching quantity and not a bump item
                if (!$isBump && is_array($product->bundle_offers)) {
                    foreach ($product->bundle_offers as $bundle) {
                        if ((int) ($bundle['qty'] ?? 0) === $qty) {
                            $unitPrice = (float) ($bundle['unit_price'] ?? $unitPrice);
                            if (!empty($bundle['free_shipping'])) {
                                $bundleFreeShipping = true;
                            }
                            break;
                        }
                    }
                }

                // Apply bump / cross-sell discount (clamped above Taager minimum selling price floor)
                if ($isBump || $extraDiscount > 0) {
                    $disc = min(50, max(0, $extraDiscount ?: 25));
                    $rawDisc = ceil(($product->selling_price * (1 - $disc / 100)) / 5) * 5;
                    $minSafe = $product->taager_wholesale_price > 0
                        ? ceil(max($product->taager_wholesale_price + 40, $product->taager_wholesale_price * 1.15) / 5) * 5
                        : $rawDisc;
                    $unitPrice = max($rawDisc, $minSafe);
                }

                $lineTotal = round($unitPrice * $qty, 2);
                $subtotal += $lineTotal;
                $totalWholesale += ((float) $product->taager_wholesale_price * $qty);

                $lineItemsData[] = [
                    'product_id' => $product->id,
                    'taager_sku' => $product->taager_sku,
                    'title' => $product->title,
                    'variant_label' => $row['variant_label'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'wholesale_price' => (float) $product->taager_wholesale_price,
                    'line_total' => $lineTotal,
                    'is_upsell' => $isBump,
                ];

                if ($product->stock >= $qty) {
                    $product->decrement('stock', $qty);
                }
            }

            // Coupon calculation
            $discountAmount = 0;
            $couponFreeShipping = false;
            $appliedCouponCode = null;

            if (!empty($validated['coupon_code'])) {
                $coupon = Coupon::where('code', strtoupper(trim($validated['coupon_code'])))
                    ->where('is_active', true)
                    ->first();

                if ($coupon && $subtotal >= (float) $coupon->min_order && (!$coupon->max_uses || $coupon->uses < $coupon->max_uses)) {
                    $appliedCouponCode = $coupon->code;
                    if ($coupon->type === 'percent') {
                        $discountAmount = round($subtotal * ($coupon->value / 100), 2);
                    } elseif ($coupon->type === 'fixed') {
                        $discountAmount = min($subtotal, (float) $coupon->value);
                    } elseif ($coupon->type === 'free_shipping') {
                        $couponFreeShipping = true;
                    }
                    $coupon->increment('uses');
                }
            }

            $afterDiscount = max(0, $subtotal - $discountAmount);
            $freeShipping = $bundleFreeShipping
                || $couponFreeShipping
                || ($afterDiscount >= (float) $settings->free_shipping_threshold);

            $shippingFee = $freeShipping ? 0 : (float) $governorate->shipping_fee;
            $total = round($afterDiscount + $shippingFee, 2);
            $profit = max(0, round($afterDiscount - $totalWholesale, 2));

            $orderNumber = 'PN-' . now()->format('ymd') . '-' . strtoupper(Str::random(4));

            $order = Order::create([
                'order_number' => $orderNumber,
                'taager_sync_status' => 'pending',
                'customer_name' => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'],
                'customer_alt_phone' => $validated['customer_alt_phone'] ?? null,
                'governorate_id' => $governorate->id,
                'governorate_name' => $governorate->name,
                'city_zone' => $validated['city_zone'] ?? null,
                'address' => $validated['address'],
                'notes' => $validated['notes'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'shipping_fee' => $shippingFee,
                'total' => $total,
                'total_profit' => $profit,
                'coupon_code' => $appliedCouponCode,
                'status' => 'pending',
                'source_product_id' => $validated['source_product_id'] ?? ($lineItemsData[0]['product_id'] ?? null),
            ]);

            foreach ($lineItemsData as $itemData) {
                $order->items()->create($itemData);
            }

            return $order->load('items');
        });

        // 1. Primary: Auto-push order directly to Taager Egypt API (/api/order/makeOrderByCart) for guaranteed real orderID!
        $taagerResult = null;
        if ($settings->auto_push_orders && $taager->hasCredentials()) {
            $taagerResult = $taager->pushOrder($order);
        }

        // 2. Fallback: Dispatch WooCommerce Bridge Webhook only if direct Taager API push didn't succeed
        if (!($taagerResult['ok'] ?? false)) {
            $wcBridge->dispatchOrderWebhook('order.created', $order);
        }

        $order->refresh()->load('items');

        // Prepare Post-Purchase 1-Click Upsell offer
        $upsellOffer = $this->findPostPurchaseUpsell($order);

        return response()->json([
            'ok' => true,
            'order' => $order,
            'taager' => $taagerResult,
            'upsell_offer' => $upsellOffer,
            'message' => 'تم استلام طلبك بنجاح! هنتواصل معاك خلال ساعات للتأكيد والشحن.',
        ], 201);
    }

    /**
     * 1-Click Post-Purchase Upsell: adds discounted product directly to the existing order with 0 extra shipping!
     */
    public function acceptUpsell(Request $request, string $orderNumber, TaagerService $taager, WooCommerceBridgeService $wcBridge): JsonResponse
    {
        $order = Order::with('items')->where('order_number', $orderNumber)->firstOrFail();

        if ($order->upsell_accepted) {
            return response()->json(['ok' => false, 'message' => 'تم إضافة عرض ما بعد الشراء لهذا الطلب بالفعل.'], 422);
        }

        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'discount_percent' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $discount = (int) ($validated['discount_percent'] ?? 30);
        $rawOffer = ceil(($product->selling_price * (1 - $discount / 100)) / 5) * 5;
        $minSafe = $product->taager_wholesale_price > 0
            ? ceil(max($product->taager_wholesale_price + 40, $product->taager_wholesale_price * 1.15) / 5) * 5
            : $rawOffer;
        $offerPrice = max($rawOffer, $minSafe);

        DB::transaction(function () use ($order, $product, $offerPrice) {
            $order->items()->create([
                'product_id' => $product->id,
                'taager_sku' => $product->taager_sku,
                'title' => $product->title,
                'variant_label' => 'عرض حصري بعد الطلب',
                'quantity' => 1,
                'unit_price' => $offerPrice,
                'wholesale_price' => (float) $product->taager_wholesale_price,
                'line_total' => $offerPrice,
                'is_upsell' => true,
            ]);

            $newSubtotal = (float) $order->subtotal + $offerPrice;
            $newTotal = (float) $order->total + $offerPrice;
            $addedProfit = max(0, $offerPrice - (float) $product->taager_wholesale_price);

            $order->update([
                'subtotal' => $newSubtotal,
                'total' => $newTotal,
                'total_profit' => (float) $order->total_profit + $addedProfit,
                'upsell_accepted' => true,
            ]);
        });

        $order->refresh()->load('items');

        $wcBridge->dispatchOrderWebhook('order.updated', $order);

        // Re-sync with Taager if configured
        if ($taager->hasCredentials()) {
            $taager->pushOrder($order);
            $order->refresh();
        }

        return response()->json([
            'ok' => true,
            'order' => $order,
            'message' => 'مبروك! تم إضافة العرض لطلبك بنجاح بدون أي مصاريف شحن إضافية 🎉',
        ]);
    }

    public function track(Request $request, TaagerService $taager): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return response()->json(['ok' => false, 'message' => 'أدخل رقم الطلب أو رقم الموبايل للمتابعة.'], 422);
        }

        $orders = Order::with('items')
            ->where('order_number', $query)
            ->orWhere('customer_phone', $query)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        if ($orders->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'لم يتم العثور على طلبات بهذا الرقم.'], 404);
        }

        // Refresh live status from Taager for synced orders when credentials exist
        if ($taager->hasCredentials()) {
            foreach ($orders as $o) {
                if ($o->taager_order_id) {
                    $taager->trackOrder($o);
                }
            }
        }

        $masked = $orders->fresh(['items'])->map(function ($o) {
            $arr = $o->toArray();
            $arr['customer_phone'] = substr($o->customer_phone, 0, 3) . '••••' . substr($o->customer_phone, -3);
            $arr['customer_alt_phone'] = null;
            $arr['address'] = mb_substr($o->address, 0, 18) . '...';
            unset($arr['taager_response'], $arr['total_profit']);
            return $arr;
        });

        return response()->json([
            'ok' => true,
            'orders' => $masked,
        ]);
    }

    protected function findPostPurchaseUpsell(Order $order): ?array
    {
        $boughtIds = $order->items->pluck('product_id')->filter()->all();
        $sourceProduct = $order->source_product_id
            ? Product::with('crossSellLinks.crossSellProduct')->find($order->source_product_id)
            : null;

        $upsellLink = $sourceProduct?->crossSellLinks
            ->where('type', 'upsell')
            ->first(fn ($l) => $l->crossSellProduct && !in_array($l->crossSellProduct->id, $boughtIds, true));

        if ($upsellLink && $upsellLink->crossSellProduct) {
            $p = $upsellLink->crossSellProduct;
            $disc = (int) $upsellLink->discount_percent;
            $rawOffer = ceil(($p->selling_price * (1 - $disc / 100)) / 5) * 5;
            $minSafe = $p->taager_wholesale_price > 0
                ? ceil(max($p->taager_wholesale_price + 40, $p->taager_wholesale_price * 1.15) / 5) * 5
                : $rawOffer;
            $offerPrice = max($rawOffer, $minSafe);

            return [
                'product_id' => $p->id,
                'title' => $p->title,
                'primary_image' => $p->primary_image,
                'original_price' => (float) $p->selling_price,
                'offer_price' => (float) $offerPrice,
                'discount_percent' => $disc,
                'pitch' => $upsellLink->pitch,
            ];
        }

        $fallback = Product::where('is_active', true)
            ->when(!empty($boughtIds), fn ($q) => $q->whereNotIn('id', $boughtIds))
            ->orderByDesc('is_featured')
            ->first();

        if (!$fallback) {
            return null;
        }

        $rawOffer = ceil(($fallback->selling_price * 0.70) / 5) * 5;
        $minSafe = $fallback->taager_wholesale_price > 0
            ? ceil(max($fallback->taager_wholesale_price + 40, $fallback->taager_wholesale_price * 1.15) / 5) * 5
            : $rawOffer;
        $offerPrice = max($rawOffer, $minSafe);

        return [
            'product_id' => $fallback->id,
            'title' => $fallback->title,
            'primary_image' => $fallback->primary_image,
            'original_price' => (float) $fallback->selling_price,
            'offer_price' => (float) $offerPrice,
            'discount_percent' => 30,
            'pitch' => 'عرض حصري لمرة واحدة! أضف هذا المنتج لنفس الشحنة بخصم 30% بدون مصاريف شحن إضافية',
        ];
    }
}
