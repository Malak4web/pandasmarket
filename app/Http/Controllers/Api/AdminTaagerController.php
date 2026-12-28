<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaagerSetting;
use App\Models\TaagerSyncLog;
use App\Models\WcApiKey;
use App\Models\WcWebhook;
use App\Services\TaagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTaagerController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $settings = TaagerSetting::current();

        $totalOrders = Order::count();
        $totalRevenue = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total');
        $totalProfit = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total_profit');
        $syncedOrders = Order::where('taager_sync_status', 'synced')->count();
        $upsellCount = Order::where('upsell_accepted', true)->count();

        return response()->json([
            'kpis' => [
                'total_orders' => $totalOrders,
                'total_revenue' => round($totalRevenue, 2),
                'total_profit' => round($totalProfit, 2),
                'synced_orders' => $syncedOrders,
                'upsell_rate' => $totalOrders > 0 ? round(($upsellCount / $totalOrders) * 100, 1) : 0,
                'products_count' => Product::count(),
                'categories_count' => Category::count(),
            ],
            'settings' => [
                'api_base_url' => $settings->api_base_url,
                'country_code' => $settings->country_code,
                'email' => $settings->email,
                'taager_id' => $settings->taager_id,
                'has_api_key' => !empty($settings->api_key),
                'has_bearer_token' => !empty($settings->bearer_token),
                'default_markup_percent' => $settings->default_markup_percent,
                'min_profit_egp' => $settings->min_profit_egp,
                'free_shipping_threshold' => (float) $settings->free_shipping_threshold,
                'auto_push_orders' => (bool) $settings->auto_push_orders,
                'webhook_secret' => $settings->webhook_secret,
                'webhook_url' => url('/api/webhooks/taager'),
                'last_sync_at' => $settings->last_sync_at?->toDateTimeString(),
                'last_sync_status' => $settings->last_sync_status,
            ],
            'wc_bridge' => [
                'store_url' => url('/'),
                'auth_url' => url('/wc-auth/v1/authorize'),
                'wp_json_url' => url('/wp-json/wc/v3'),
                'connected' => WcApiKey::count() > 0,
                'keys' => WcApiKey::orderByDesc('id')->get(['id', 'app_name', 'external_user_id', 'consumer_key', 'permissions', 'last_used_at', 'created_at']),
                'webhooks' => WcWebhook::orderByDesc('id')->get(),
            ],
            'orders' => Order::with('items')->orderByDesc('id')->limit(30)->get(),
            'products' => Product::with('category:id,name,icon')->orderByDesc('id')->limit(40)->get(),
            'categories' => Category::orderBy('sort_order')->get(),
            'sync_logs' => TaagerSyncLog::orderByDesc('id')->limit(25)->get(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = TaagerSetting::current();

        $data = $request->validate([
            'api_base_url' => ['nullable', 'url'],
            'email' => ['nullable', 'email'],
            'taager_id' => ['nullable', 'string', 'max:64'],
            'api_key' => ['nullable', 'string'],
            'bearer_token' => ['nullable', 'string'],
            'default_markup_percent' => ['nullable', 'integer', 'min:5', 'max:300'],
            'min_profit_egp' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'free_shipping_threshold' => ['nullable', 'numeric', 'min:0'],
            'auto_push_orders' => ['nullable', 'boolean'],
            'webhook_secret' => ['nullable', 'string', 'max:128'],
        ]);

        // Don't overwrite existing secrets if left blank
        if (array_key_exists('api_key', $data) && $data['api_key'] === '') {
            unset($data['api_key']);
        }
        if (array_key_exists('bearer_token', $data) && $data['bearer_token'] === '') {
            unset($data['bearer_token']);
        }

        $data['country_code'] = 'EGY';
        $settings->update($data);

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ إعدادات الربط مع Taager مصر بنجاح!',
        ]);
    }

    public function taagerLogin(Request $request, TaagerService $taager): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $res = $taager->login($validated['email'], $validated['password']);
        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function testConnection(TaagerService $taager): JsonResponse
    {
        $res = $taager->testConnection();
        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function syncCategories(TaagerService $taager): JsonResponse
    {
        $res = $taager->syncCategories();
        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function syncProvinces(TaagerService $taager): JsonResponse
    {
        $res = $taager->syncProvinces();
        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function syncProducts(Request $request, TaagerService $taager): JsonResponse
    {
        $res = $taager->syncProducts(
            $request->input('category_id') ?: null,
            max(1, (int) $request->input('page', 1)),
            min(50, max(5, (int) $request->input('page_size', 25))),
            (string) $request->input('query', '')
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function pushOrder(Order $order, TaagerService $taager): JsonResponse
    {
        $res = $taager->pushOrder($order);
        return response()->json([
            ...$res,
            'order' => $order->fresh('items'),
        ], ($res['ok'] ?? false) ? 200 : 422);
    }

    public function trackOrder(Order $order, TaagerService $taager): JsonResponse
    {
        $res = $taager->trackOrder($order);
        return response()->json([
            ...$res,
            'order' => $order->fresh('items'),
        ], ($res['ok'] ?? false) ? 200 : 422);
    }

    public function updateOrderStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,shipping,delivered,cancelled,returned'],
        ]);

        $order->update(['status' => $validated['status']]);
        return response()->json(['ok' => true, 'order' => $order->fresh('items')]);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'selling_price' => ['sometimes', 'numeric', 'min:1'],
            'compare_at_price' => ['nullable', 'numeric', 'min:1'],
            'badge' => ['nullable', 'string', 'max:64'],
            'short_pitch' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['selling_price'])) {
            $validated['profit'] = max(0, (float) $validated['selling_price'] - (float) $product->taager_wholesale_price);
        }

        $product->update($validated);
        return response()->json(['ok' => true, 'product' => $product->fresh('category')]);
    }

    public function webhook(Request $request, TaagerService $taager): JsonResponse
    {
        $settings = TaagerSetting::current();
        if (!empty($settings->webhook_secret)) {
            $provided = $request->header('X-Webhook-Secret') ?? $request->query('secret');
            if ($provided && $provided !== $settings->webhook_secret) {
                return response()->json(['ok' => false, 'message' => 'Invalid webhook secret'], 403);
            }
        }

        $res = $taager->handleWebhook($request->all());
        return response()->json($res, ($res['ok'] ?? false) ? 200 : 404);
    }
}
