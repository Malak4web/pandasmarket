<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaagerSetting;
use App\Models\TaagerSyncLog;
use App\Services\SafkaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminDashboardController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $settings = TaagerSetting::current();
        $base = preg_replace('#/public(?=/|$)#', '', rtrim(url('/'), '/'));
        if (empty($settings->cron_secret)) {
            $settings->update(['cron_secret' => 'cron_' . Str::random(36)]);
        }

        $totalOrders = Order::count();
        $pendingOrders = Order::where('status', 'pending')->count();
        $syncedOrders = Order::where('taager_sync_status', 'synced')->count();
        $totalRevenue = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total');
        $totalProfit = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total_profit');
        $upsellCount = Order::where('upsell_accepted', true)->count();

        return response()->json([
            'kpis' => [
                'total_orders' => $totalOrders,
                'pending_orders' => $pendingOrders,
                'synced_orders' => $syncedOrders,
                'total_revenue' => round($totalRevenue, 2),
                'total_profit' => round($totalProfit, 2),
                'upsell_rate' => $totalOrders > 0 ? round(($upsellCount / $totalOrders) * 100, 1) : 0,
                'products_count' => Product::where('is_active', true)->count(),
                'categories_count' => Category::where('is_active', true)->count(),
            ],
            'settings' => [
                'has_safka_key' => !empty($settings->api_key),
                'default_markup_percent' => (int) ($settings->default_markup_percent ?? 35),
                'min_profit_egp' => (int) ($settings->min_profit_egp ?? 60),
                'free_shipping_threshold' => (float) $settings->free_shipping_threshold,
                'auto_push_orders' => (bool) $settings->auto_push_orders,
                'order_webhook_url' => $base . '/api/webhooks/safka',
                'product_webhook_url' => $base . '/api/webhooks/safka/product',
                'cron_url' => $base . '/api/cron/safka-sync?secret=' . $settings->cron_secret,
                'last_sync_at' => $settings->last_sync_at?->toDateTimeString(),
                'last_sync_status' => $settings->last_sync_status,
            ],
            'orders' => Order::with('items.product:id,slug,primary_image,taager_sku')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(function (Order $o) {
                    $arr = $o->toArray();
                    $arr['sync_diagnosis'] = SafkaService::explainOrderSyncIssue($o);
                    return $arr;
                }),
            'products' => Product::with('category:id,name,icon')
                ->select(['id', 'category_id', 'title', 'slug', 'taager_sku', 'primary_image', 'taager_wholesale_price', 'selling_price', 'base_selling_price', 'compare_at_price', 'profit', 'stock', 'is_active', 'is_featured'])
                ->orderByDesc('is_active')
                ->orderByDesc('id')
                ->limit(600)
                ->get(),
            'categories' => Category::where('is_active', true)
                ->orderBy('sort_order')
                ->limit(200)
                ->get(),
            'sync_logs' => TaagerSyncLog::orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = TaagerSetting::current();

        $data = $request->validate([
            'safka_api_key' => ['nullable', 'string', 'max:255'],
            'default_markup_percent' => ['sometimes', 'integer', 'min:5', 'max:300'],
            'min_profit_egp' => ['sometimes', 'integer', 'min:10', 'max:5000'],
            'free_shipping_threshold' => ['sometimes', 'numeric', 'min:0'],
            'auto_push_orders' => ['sometimes', 'boolean'],
        ]);

        $update = [];
        if (!empty($data['safka_api_key'])) {
            $update['api_key'] = trim($data['safka_api_key']);
        }
        foreach (['default_markup_percent', 'min_profit_egp', 'free_shipping_threshold', 'auto_push_orders'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $data[$field];
            }
        }

        if (!empty($update)) {
            $settings->update($update);
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ إعدادات صفقة والمتجر بنجاح ✅',
        ]);
    }

    public function testSafka(SafkaService $safka): JsonResponse
    {
        $res = $safka->testConnection();
        return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
    }

    public function syncSafkaAll(SafkaService $safka): JsonResponse
    {
        $res = $safka->syncFullCatalog();
        return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
    }

    public function pushOrderToSafka(Order $order, SafkaService $safka): JsonResponse
    {
        $res = $safka->pushOrder($order);
        $fresh = $order->fresh('items.product:id,slug,primary_image,taager_sku');
        $arr = $fresh->toArray();
        $arr['sync_diagnosis'] = SafkaService::explainOrderSyncIssue($fresh);

        return response()->json([
            ...$res,
            'order' => $arr,
        ], ($res['ok'] ?? false) ? 200 : 422);
    }

    public function safkaOrderWebhook(Request $request, SafkaService $safka): JsonResponse
    {
        $res = $safka->handleOrderWebhook($request->all());
        return response()->json($res, 200);
    }

    public function safkaProductWebhook(Request $request, SafkaService $safka): JsonResponse
    {
        $res = $safka->handleProductWebhook($request->all());
        return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
    }

    public function cronSafkaSync(Request $request, SafkaService $safka): JsonResponse
    {
        $settings = TaagerSetting::current();
        $provided = (string) ($request->header('X-Cron-Secret') ?? $request->query('secret', ''));

        if (empty($settings->cron_secret) || $provided === '' || !hash_equals($settings->cron_secret, $provided)) {
            return response()->json(['ok' => false, 'message' => 'Forbidden'], 403);
        }

        $res = $safka->syncFullCatalog();
        return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
    }

    public function updateOrderStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,shipping,delivered,cancelled,returned'],
        ]);

        $order->update(['status' => $validated['status']]);

        return response()->json([
            'ok' => true,
            'order' => $order->fresh('items.product:id,slug,primary_image,taager_sku'),
        ]);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'selling_price' => ['sometimes', 'numeric', 'min:1'],
            'compare_at_price' => ['nullable', 'numeric', 'min:1'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'badge' => ['nullable', 'string', 'max:64'],
            'short_pitch' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['selling_price'])) {
            $newPrice = (float) $validated['selling_price'];
            $wholesale = (float) $product->taager_wholesale_price;
            if ($product->base_selling_price === null) {
                $validated['base_selling_price'] = (float) $product->selling_price;
            }
            $validated['profit'] = max(0, round($newPrice - $wholesale, 2));
            $validated['compare_at_price'] = ceil(($newPrice * 1.25) / 5) * 5;
            $validated['bundle_offers'] = $this->rebuildBundles($newPrice, $wholesale);
        }

        $product->update($validated);

        return response()->json([
            'ok' => true,
            'product' => $product->fresh('category'),
        ]);
    }

    /**
     * Bulk update prices (+% / +EGP / -% / -EGP / reset to original) across all, a category, or selected products.
     */
    public function bulkUpdatePrices(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:all,category,selected'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'action' => ['required', 'in:percent,fixed,reset'],
            'value' => ['nullable', 'numeric', 'min:-90', 'max:5000'],
            'base' => ['nullable', 'in:current,platform'],
        ]);

        $query = Product::query();

        if ($validated['scope'] === 'category') {
            if (empty($validated['category_id'])) {
                return response()->json(['ok' => false, 'message' => 'من فضلك اختر التصنيف أولاً.'], 422);
            }
            $query->where('category_id', (int) $validated['category_id']);
        } elseif ($validated['scope'] === 'selected') {
            $ids = array_values(array_filter(array_map('intval', (array) ($validated['product_ids'] ?? []))));
            if (empty($ids)) {
                return response()->json(['ok' => false, 'message' => 'من فضلك حدد منتجاً واحداً على الأقل من الجدول.'], 422);
            }
            $query->whereIn('id', $ids);
        } else {
            $query->where('is_active', true);
        }

        $action = $validated['action'];
        $value = (float) ($validated['value'] ?? 0);
        $baseMode = $validated['base'] ?? 'current';
        $settings = TaagerSetting::current();
        $defaultMarkup = max(25, (float) ($settings->default_markup_percent ?? 35));
        $minProfit = max(60, (float) ($settings->min_profit_egp ?? 60));

        $updated = 0;

        $query->chunkById(100, function ($products) use ($action, $value, $baseMode, $defaultMarkup, $minProfit, &$updated) {
            foreach ($products as $p) {
                $wholesale = (float) $p->taager_wholesale_price;
                $currentPrice = (float) $p->selling_price;

                // Preserve original selling price before first bulk edit
                $originalBase = $p->base_selling_price !== null
                    ? (float) $p->base_selling_price
                    : $currentPrice;

                if ($action === 'reset') {
                    // Restore saved base_selling_price, or recompute Safka default if never saved
                    if ($p->base_selling_price !== null) {
                        $newPrice = (float) $p->base_selling_price;
                    } else {
                        $newPrice = ceil(max($wholesale * (1 + $defaultMarkup / 100), $wholesale + $minProfit) / 5) * 5;
                    }
                    $newBase = null;
                } else {
                    $refPrice = $baseMode === 'platform' && $wholesale > 0 ? $wholesale : $currentPrice;
                    if ($action === 'percent') {
                        $raw = $refPrice * (1 + ($value / 100));
                    } else {
                        $raw = $refPrice + $value;
                    }
                    // Floor safely above platform cost (+20 EGP minimum) and round to nearest 5 EGP
                    $minSafe = $wholesale > 0 ? ($wholesale + 20) : 10;
                    $newPrice = ceil(max($minSafe, $raw) / 5) * 5;
                    $newBase = $originalBase;
                }

                $p->update([
                    'base_selling_price' => $newBase,
                    'selling_price' => $newPrice,
                    'compare_at_price' => ceil(($newPrice * 1.25) / 5) * 5,
                    'profit' => max(0, round($newPrice - $wholesale, 2)),
                    'bundle_offers' => $this->rebuildBundles($newPrice, $wholesale),
                ]);
                $updated++;
            }
        });

        $msg = $action === 'reset'
            ? "تم إرجاع {$updated} منتج للسعر الأصلي بنجاح ↩️"
            : "تم تحديث أسعار {$updated} منتج وحساب صافي الربح والباقات بنجاح ✅";

        return response()->json([
            'ok' => true,
            'updated' => $updated,
            'message' => $msg,
        ]);
    }

    protected function rebuildBundles(float $price, float $wholesale): array
    {
        $minSafe = $wholesale > 0 ? (ceil(max($wholesale + 40, $wholesale * 1.15) / 5) * 5) : 0;
        $twoUnit = max($minSafe, ceil(($price * 0.90) / 5) * 5);
        $threeUnit = max($minSafe, ceil(($price * 0.84) / 5) * 5);
        $twoTotal = $twoUnit * 2;
        $threeTotal = $threeUnit * 3;

        return [
            ['qty' => 1, 'label' => 'قطعة واحدة', 'badge' => null, 'unit_price' => $price, 'total_price' => $price, 'savings' => 0, 'free_shipping' => false],
            ['qty' => 2, 'label' => 'قطعتين (وفر 10%)', 'badge' => 'الأكثر طلباً 🔥', 'unit_price' => $twoUnit, 'total_price' => $twoTotal, 'savings' => max(0, ($price * 2) - $twoTotal), 'free_shipping' => false],
            ['qty' => 3, 'label' => '3 قطع (وفر 16% + شحن مجاني)', 'badge' => 'أفضل قيمة 🎁', 'unit_price' => $threeUnit, 'total_price' => $threeTotal, 'savings' => max(0, ($price * 3) - $threeTotal), 'free_shipping' => true],
        ];
    }
}
