<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCrossSell;
use App\Models\TaagerSetting;
use App\Models\TaagerSyncLog;
use App\Models\WcWebhook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WooCommerceBridgeService
{
    /**
     * Format a Panda Shop Product into exact WooCommerce REST API v3 Product JSON.
     */
    public function formatProduct(Product $product): array
    {
        $product->loadMissing('category');

        $images = [];
        $gallery = is_array($product->gallery) && count($product->gallery)
            ? $product->gallery
            : array_filter([$product->primary_image]);

        foreach ($gallery as $idx => $src) {
            $images[] = [
                'id' => ($product->id * 100) + $idx + 1,
                'src' => $src,
                'name' => $product->title,
                'alt' => $product->title,
            ];
        }

        return [
            'id' => $product->id,
            'name' => $product->title,
            'slug' => $product->slug,
            'permalink' => preg_replace('#/public(?=/|$)#', '', url('/p/' . $product->slug)),
            'type' => (!empty($product->variants) && count($product->variants) > 1) ? 'variable' : 'simple',
            'status' => $product->is_active ? 'publish' : 'draft',
            'description' => $product->description ?? '',
            'short_description' => $product->short_pitch ?? '',
            'sku' => $product->taager_sku ?? ('PN-' . $product->id),
            'price' => (string) $product->selling_price,
            'regular_price' => (string) ($product->compare_at_price ?: $product->selling_price),
            'sale_price' => $product->compare_at_price ? (string) $product->selling_price : '',
            'stock_quantity' => $product->stock,
            'stock_status' => $product->stock > 0 ? 'instock' : 'outofstock',
            'manage_stock' => true,
            'categories' => $product->category ? [[
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ]] : [],
            'images' => $images,
            'meta_data' => [
                ['key' => 'taager_product', 'value' => '1'],
                ['key' => '_ta_product_price', 'value' => (string) $product->taager_wholesale_price],
                ['key' => '_ta_product_profit', 'value' => (string) $product->profit],
            ],
        ];
    }

    /**
     * Ingest a product pushed by Taager via POST /wp-json/wc/v3/products into MySQL
     * and auto-build its dedicated high-converting landing page, bundles & cross-sells!
     */
    public function upsertProductFromWcPayload(array $data, ?Product $existing = null): Product
    {
        $settings = TaagerSetting::current();

        // Resolve category
        $category = null;
        if (!empty($data['categories']) && is_array($data['categories'])) {
            $firstCat = $data['categories'][0];
            if (!empty($firstCat['id'])) {
                $category = Category::find($firstCat['id']);
            }
            if (!$category && !empty($firstCat['name'])) {
                $category = Category::firstOrCreate(
                    ['name' => $firstCat['name']],
                    ['slug' => Str::slug($firstCat['name']) ?: ('cat-' . Str::random(6)), 'icon' => '🛍️', 'is_active' => true]
                );
            }
        }
        $category ??= Category::firstOrCreate(
            ['slug' => 'taager-imports'],
            ['name' => 'منتجات تاجر', 'icon' => '🔥', 'is_active' => true]
        );

        $sku = trim((string) ($data['sku'] ?? ($existing?->taager_sku ?? 'TG-WC-' . Str::upper(Str::random(8)))));
        $title = trim((string) ($data['name'] ?? ($existing?->title ?? 'منتج جديد من تاجر')));

        // Extract Taager wholesale/profit from WooCommerce meta_data if sent
        $metaWholesale = null;
        $metaProfit = null;
        if (!empty($data['meta_data']) && is_array($data['meta_data'])) {
            foreach ($data['meta_data'] as $m) {
                $k = $m['key'] ?? '';
                if ($k === '_ta_product_price') $metaWholesale = (float) ($m['value'] ?? 0);
                if ($k === '_ta_product_profit') $metaProfit = (float) ($m['value'] ?? 0);
            }
        }

        $regular = (float) ($data['regular_price'] ?? $data['price'] ?? ($existing?->selling_price ?? 350));
        $sale = !empty($data['sale_price']) ? (float) $data['sale_price'] : null;
        $sellingPrice = $sale && $sale > 0 ? $sale : $regular;
        $wholesale = $metaWholesale ?? ($existing?->taager_wholesale_price ?? round($sellingPrice * 0.72, 2));
        $compareAt = $sale && $regular > $sale ? $regular : (ceil(($sellingPrice * 1.25) / 5) * 5);

        $images = [];
        if (!empty($data['images']) && is_array($data['images'])) {
            foreach ($data['images'] as $img) {
                $src = is_string($img) ? $img : ($img['src'] ?? null);
                if ($src) $images[] = $src;
            }
        }
        $primaryImage = $images[0] ?? ($existing?->primary_image ?? 'https://media.taager.com/4e13e66d-379e-4126-bfe5-0884a50e2726.jpg');
        $gallery = count($images) ? $images : ($existing?->gallery ?? [$primaryImage]);

        $description = strip_tags((string) ($data['description'] ?? ($existing?->description ?? $title)));
        $shortPitch = strip_tags((string) ($data['short_description'] ?? ''))
            ?: Str::limit($description, 180)
            ?: 'منتج أصلي مستورد مباشرة من مخازن تاجر مصر — شحن سريع والدفع عند الاستلام مع المعاينة!';

        $twoTotal = ceil(($sellingPrice * 2 * 0.88) / 5) * 5;
        $threeTotal = ceil(($sellingPrice * 3 * 0.80) / 5) * 5;
        $bundles = [
            ['qty' => 1, 'label' => 'قطعة واحدة', 'badge' => null, 'unit_price' => $sellingPrice, 'total_price' => $sellingPrice, 'savings' => 0, 'free_shipping' => false],
            ['qty' => 2, 'label' => 'قطعتين (وفر 12%)', 'badge' => 'الأكثر طلباً 🔥', 'unit_price' => round($twoTotal / 2, 2), 'total_price' => $twoTotal, 'savings' => max(0, ($sellingPrice * 2) - $twoTotal), 'free_shipping' => false],
            ['qty' => 3, 'label' => '3 قطع (وفر 20% + شحن مجاني)', 'badge' => 'أفضل قيمة 🎁', 'unit_price' => round($threeTotal / 3, 2), 'total_price' => $threeTotal, 'savings' => max(0, ($sellingPrice * 3) - $threeTotal), 'free_shipping' => true],
        ];

        $stock = isset($data['stock_quantity']) && is_numeric($data['stock_quantity'])
            ? (int) $data['stock_quantity']
            : (($data['stock_status'] ?? 'instock') === 'outofstock' ? 0 : 80);

        $slug = $existing?->slug ?: ((Str::slug($title) ?: 'product') . '-' . strtolower(Str::substr(preg_replace('/[^a-zA-Z0-9]/', '', $sku), -6)));

        $attributesVariants = [];
        if (!empty($data['attributes']) && is_array($data['attributes'])) {
            foreach ($data['attributes'] as $attr) {
                foreach (($attr['options'] ?? []) as $opt) {
                    $attributesVariants[] = ['label' => (string) $opt, 'sku' => $sku, 'in_stock' => true];
                }
            }
        }

        $product = Product::updateOrCreate(
            ['taager_sku' => $sku],
            [
                'category_id' => $category->id,
                'title' => $title,
                'slug' => $slug,
                'short_pitch' => $shortPitch,
                'description' => $description,
                'features' => $existing?->features ?? [
                    'منتج أصلي 100% من مخازن تاجر مصر',
                    'توصيل سريع لباب البيت لجميع محافظات مصر',
                    'الدفع عند الاستلام مع حق المعاينة الكاملة',
                    'ضمان استبدال واسترجاع لمدة 14 يوم',
                ],
                'faqs' => $existing?->faqs ?? [
                    ['q' => 'هل متاح المعاينة قبل الاستلام؟', 'a' => 'نعم بالتأكيد، يمكنك معاينة المنتج بالكامل قبل دفع أي مبلغ للمندوب.'],
                    ['q' => 'مدة التوصيل قد إيه؟', 'a' => 'القاهرة والجيزة والإسكندرية 1-3 أيام عمل، وباقي المحافظات 2-5 أيام عمل.'],
                ],
                'reviews' => $existing?->reviews ?? [
                    ['name' => 'أحمد محمود', 'city' => 'القاهرة', 'rating' => 5, 'comment' => 'المنتج ممتاز جداً والتوصيل سريع جداً!'],
                    ['name' => 'سارة إبراهيم', 'city' => 'الإسكندرية', 'rating' => 5, 'comment' => 'خامة تحفة ونفس الصور بالظبط.'],
                ],
                'primary_image' => $primaryImage,
                'gallery' => $gallery,
                'variants' => count($attributesVariants) ? $attributesVariants : ($existing?->variants ?? []),
                'taager_wholesale_price' => $wholesale,
                'selling_price' => $sellingPrice,
                'compare_at_price' => $compareAt,
                'profit' => $metaProfit ?? max(0, $sellingPrice - $wholesale),
                'bundle_offers' => $bundles,
                'stock' => $stock,
                'badge' => $existing?->badge ?? 'مستورد من تاجر ⚡',
                'is_featured' => true,
                'is_active' => ($data['status'] ?? 'publish') !== 'trash',
                'taager_raw' => $data,
                'synced_at' => now(),
            ]
        );

        // Auto-wire Cross-Sell & Upsell if new
        if ($product->crossSellLinks()->count() === 0) {
            $others = Product::where('is_active', true)->where('id', '!=', $product->id)->limit(3)->get();
            if ($others->isNotEmpty()) {
                ProductCrossSell::updateOrCreate(
                    ['product_id' => $product->id, 'cross_sell_product_id' => $others[0]->id, 'type' => 'bump'],
                    ['discount_percent' => 25, 'pitch' => 'أضف هذا المنتج بخصم 25% بدون شحن إضافي!', 'sort_order' => 1]
                );
                ProductCrossSell::updateOrCreate(
                    ['product_id' => $product->id, 'cross_sell_product_id' => ($others[1] ?? $others[0])->id, 'type' => 'upsell'],
                    ['discount_percent' => 30, 'pitch' => 'عرض حصري لمرة واحدة بعد الطلب بخصم 30%!', 'sort_order' => 1]
                );
            }
        }

        TaagerSyncLog::create([
            'action' => 'wc_bridge_product_import',
            'status' => 'success',
            'summary' => "Taager WooCommerce Bridge: تم استيراد/تحديث المنتج {$product->title} ({$product->taager_sku})",
            'request_payload' => ['sku' => $sku, 'title' => $title],
            'response_payload' => ['product_id' => $product->id, 'slug' => $product->slug],
        ]);

        return $product;
    }

    /**
     * Format a Panda Shop Order into exact WooCommerce REST API v3 Order JSON.
     */
    public function formatOrder(Order $order): array
    {
        $order->loadMissing('items');

        $nameParts = explode(' ', trim($order->customer_name), 2);
        $firstName = $nameParts[0] ?? $order->customer_name;
        $lastName = $nameParts[1] ?? '';

        $wcStatus = match ($order->status) {
            'confirmed' => 'processing',
            'shipping' => 'processing',
            'delivered' => 'completed',
            'cancelled' => 'cancelled',
            'returned' => 'refunded',
            default => 'processing',
        };

        $lineItems = $order->items->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->title,
            'product_id' => $item->product_id,
            'variation_id' => 0,
            'quantity' => (int) $item->quantity,
            'sku' => $item->taager_sku ?? '',
            'price' => (float) $item->unit_price,
            'subtotal' => (string) $item->line_total,
            'total' => (string) $item->line_total,
        ])->values()->all();

        return [
            'id' => $order->id,
            'number' => $order->order_number,
            'status' => $wcStatus,
            'currency' => 'EGP',
            'date_created' => $order->created_at?->toIso8601String(),
            'date_modified' => $order->updated_at?->toIso8601String(),
            'discount_total' => (string) $order->discount_amount,
            'shipping_total' => (string) $order->shipping_fee,
            'total' => (string) $order->total,
            'payment_method' => 'cod',
            'payment_method_title' => 'الدفع عند الاستلام',
            'customer_note' => $order->notes ?? '',
            'billing' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'address_1' => $order->address,
                'address_2' => $order->city_zone ?? '',
                'city' => $order->city_zone ?: $order->governorate_name,
                'state' => $order->governorate_name,
                'country' => 'EG',
                'phone' => $order->customer_phone,
                'email' => 'customer@pandashop.eg',
            ],
            'shipping' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'address_1' => $order->address,
                'address_2' => $order->city_zone ?? '',
                'city' => $order->city_zone ?: $order->governorate_name,
                'state' => $order->governorate_name,
                'country' => 'EG',
            ],
            'line_items' => $lineItems,
            'meta_data' => [
                ['key' => '_billing_phone2', 'value' => $order->customer_alt_phone ?? ''],
                ['key' => 'panda_order_number', 'value' => $order->order_number],
            ],
        ];
    }

    /**
     * Dispatch signed WooCommerce Webhooks (e.g., order.created / order.updated) to Taager!
     */
    public function dispatchOrderWebhook(string $topic, Order $order): int
    {
        $webhooks = WcWebhook::where('status', 'active')
            ->where('topic', $topic)
            ->orderByDesc('id')
            ->get()
            ->unique('delivery_url')
            ->values();
        if ($webhooks->isEmpty()) {
            return 0;
        }

        $payload = $this->formatOrder($order);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $dispatched = 0;

        foreach ($webhooks as $wh) {
            try {
                $signature = base64_encode(hash_hmac('sha256', $json, (string) $wh->secret, true));
                $res = Http::withHeaders([
                    'Content-Type' => 'application/json',
                    'X-WC-Webhook-Source' => rtrim(preg_replace('#/public(?=/|$)#', '', url('/')), '/') . '/',
                    'X-WC-Webhook-Topic' => $topic,
                    'X-WC-Webhook-Resource' => explode('.', $topic)[0] ?? 'order',
                    'X-WC-Webhook-Event' => explode('.', $topic)[1] ?? 'created',
                    'X-WC-Webhook-Signature' => $signature,
                    'X-WC-Webhook-ID' => (string) $wh->id,
                    'X-WC-Webhook-Delivery-ID' => Str::uuid()->toString(),
                    'User-Agent' => 'WooCommerce/9.0 Hookshot (WordPress/6.6)',
                ])->timeout(15)->withBody($json, 'application/json')->post($wh->delivery_url);

                $ok = $res->successful();
                if ($ok) {
                    $dispatched++;
                    $order->update([
                        'taager_sync_status' => 'synced',
                        'taager_status' => 'تم الإرسال عبر WooCommerce Bridge',
                    ]);
                }

                TaagerSyncLog::create([
                    'action' => 'wc_webhook_' . $topic,
                    'status' => $ok ? 'success' : 'error',
                    'summary' => "WooCommerce Webhook ({$topic}) للطلب {$order->order_number} -> HTTP {$res->status()}",
                    'request_payload' => ['delivery_url' => $wh->delivery_url, 'order_number' => $order->order_number],
                    'response_payload' => ['http_status' => $res->status(), 'body' => Str::limit($res->body(), 300)],
                    'error_message' => $ok ? null : ('HTTP ' . $res->status()),
                ]);
            } catch (Throwable $e) {
                TaagerSyncLog::create([
                    'action' => 'wc_webhook_' . $topic,
                    'status' => 'error',
                    'summary' => "فشل إرسال Webhook ({$topic}) للطلب {$order->order_number}",
                    'request_payload' => ['delivery_url' => $wh->delivery_url],
                    'error_message' => $e->getMessage(),
                ]);
            }
        }

        return $dispatched;
    }
}
