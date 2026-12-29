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
                ->orderByDesc('is_active')
                ->orderByDesc('id')
                ->limit(150)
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
            $validated['profit'] = max(0, (float) $validated['selling_price'] - (float) $product->taager_wholesale_price);
        }

        $product->update($validated);

        return response()->json([
            'ok' => true,
            'product' => $product->fresh('category'),
        ]);
    }
}
