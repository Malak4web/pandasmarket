<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaagerSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $settings = TaagerSetting::current();

        $totalOrders = Order::count();
        $pendingOrders = Order::where('status', 'pending')->count();
        $totalRevenue = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total');
        $totalProfit = (float) Order::whereNotIn('status', ['cancelled', 'returned'])->sum('total_profit');
        $upsellCount = Order::where('upsell_accepted', true)->count();

        return response()->json([
            'kpis' => [
                'total_orders' => $totalOrders,
                'pending_orders' => $pendingOrders,
                'total_revenue' => round($totalRevenue, 2),
                'total_profit' => round($totalProfit, 2),
                'upsell_rate' => $totalOrders > 0 ? round(($upsellCount / $totalOrders) * 100, 1) : 0,
                'products_count' => Product::where('is_active', true)->count(),
                'categories_count' => Category::where('is_active', true)->count(),
            ],
            'settings' => [
                'free_shipping_threshold' => (float) $settings->free_shipping_threshold,
            ],
            'orders' => Order::with('items.product:id,slug,primary_image,taager_sku')
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
            'products' => Product::with('category:id,name,icon')
                ->orderByDesc('is_active')
                ->orderByDesc('id')
                ->limit(150)
                ->get(),
            'categories' => Category::where('is_active', true)
                ->orderBy('sort_order')
                ->limit(200)
                ->get(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = TaagerSetting::current();

        $data = $request->validate([
            'free_shipping_threshold' => ['required', 'numeric', 'min:0'],
        ]);

        $settings->update($data);

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ إعدادات المتجر بنجاح ✅',
        ]);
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
