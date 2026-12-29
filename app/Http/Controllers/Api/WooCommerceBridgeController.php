<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaagerSyncLog;
use App\Models\User;
use App\Models\WcApiKey;
use App\Models\WcWebhook;
use App\Services\WooCommerceBridgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WooCommerceBridgeController extends Controller
{
    /**
     * Step 1 of Taager WooCommerce Store Connect:
     * GET /wc-auth/v1/authorize?app_name=Taager&scope=read_write&user_id=...&return_url=...&callback_url=...
     */
    public function authorizeForm(Request $request): Response
    {
        $appName = e($request->query('app_name', 'Taager'));
        $scope = e($request->query('scope', 'read_write'));
        $userId = e($request->query('user_id', ''));
        $returnUrl = e($request->query('return_url', url('/admin')));
        $callbackUrl = e($request->query('callback_url', ''));

        $isAdminLoggedIn = Auth::check() && Auth::user()?->is_admin;
        $authFieldsHtml = $isAdminLoggedIn
            ? '<p style="color:#16a34a;font-weight:800;font-size:13px;">🔒 مسجل الدخول كأدمن (' . e(Auth::user()->email) . ')</p>'
            : '<div style="text-align:right;margin:14px 0;"><label style="font-size:13px;font-weight:800;">بريد الأدمن</label><input name="admin_email" type="email" required style="width:100%;padding:10px;border:1.5px solid #cbd5e1;border-radius:10px;margin:4px 0 10px;box-sizing:border-box;"><label style="font-size:13px;font-weight:800;">كلمة مرور الأدمن</label><input name="admin_password" type="password" required style="width:100%;padding:10px;border:1.5px solid #cbd5e1;border-radius:10px;margin-top:4px;box-sizing:border-box;"></div>';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ربط متجر باندا مع {$appName}</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Cairo', sans-serif; background: #f1f5f9; display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 16px; }
        .box { background: #fff; max-width: 480px; width: 100%; border-radius: 22px; padding: 30px; box-shadow: 0 20px 50px rgba(15,23,42,0.12); text-align: center; }
        h1 { font-size: 22px; margin: 10px 0 8px; color: #0f172a; }
        p { color: #64748b; font-size: 14px; line-height: 1.7; }
        ul { text-align: right; background: #f8fafc; border-radius: 14px; padding: 14px 28px; color: #334155; font-size: 13.5px; margin: 18px 0; }
        .btn { display: block; width: 100%; padding: 14px; border: none; border-radius: 12px; font-family: inherit; font-weight: 900; font-size: 16px; cursor: pointer; margin-top: 10px; }
        .btn-approve { background: linear-gradient(135deg, #0f766e, #16a34a); color: #fff; }
        .btn-cancel { background: #e2e8f0; color: #334155; text-decoration: none; box-sizing: border-box; }
    </style>
</head>
<body>
    <div class="box">
        <div style="font-size:44px;">🐼 🔗 🛍️</div>
        <h1>طلب ربط متجر باندا مع {$appName}</h1>
        <p>تطبيق <strong>{$appName}</strong> يطلب صلاحية <code>{$scope}</code> للربط التلقائي مع متجرك:</p>
        <ul>
            <li>استيراد وتحديث المنتجات والأسعار والصور تلقائياً إلى متجرك</li>
            <li>استقبال طلبات العملاء وإرسالها لتاجر فوراً عبر Webhooks</li>
            <li>تحديث حالات الشحن والتوصيل تلقائياً</li>
        </ul>
        <form method="POST" action="/wc-auth/v1/approve">
            <input type="hidden" name="app_name" value="{$appName}">
            <input type="hidden" name="scope" value="{$scope}">
            <input type="hidden" name="user_id" value="{$userId}">
            <input type="hidden" name="return_url" value="{$returnUrl}">
            <input type="hidden" name="callback_url" value="{$callbackUrl}">
            {$authFieldsHtml}
            <button type="submit" class="btn btn-approve">✅ موافقة وربط المتجر الآن</button>
        </form>
        <a href="{$returnUrl}" class="btn btn-cancel">إلغاء</a>
    </div>
</body>
</html>
HTML;

        return response($html, 200)->header('Content-Type', 'text/html; charset=utf-8');
    }

    protected function cleanBaseUrl(): string
    {
        $url = rtrim(url('/'), '/');
        if (str_ends_with($url, '/public')) {
            $url = substr($url, 0, -7);
        }
        return $url;
    }

    /**
     * Step 2 of Taager WooCommerce Store Connect:
     * Generates exact WooCommerce hex ck_ / cs_ keys, POSTs them to Taager's callback_url, and redirects back.
     */
    public function approveAuth(Request $request): RedirectResponse|Response
    {
        // Security: Require authenticated admin session OR valid admin credentials
        if (!Auth::check() || !Auth::user()?->is_admin) {
            $email = strtolower(trim((string) $request->input('admin_email', '')));
            $pass = (string) $request->input('admin_password', '');
            $admin = User::where('email', $email)->where('is_admin', true)->first();
            if (!$admin || !Hash::check($pass, $admin->password)) {
                return response('<h2 style="font-family:sans-serif;text-align:center;margin-top:60px;color:#dc2626;">⛔ غير مصرح — بيانات الأدمن غير صحيحة</h2>', 403);
            }
            Auth::login($admin);
        }
        $appName = (string) $request->input('app_name', 'Taager');
        $scope = (string) $request->input('scope', 'read_write');
        $userId = (string) $request->input('user_id', '');
        $returnUrl = (string) $request->input('return_url', $this->cleanBaseUrl() . '/admin');
        $callbackUrl = (string) $request->input('callback_url', '');

        // Exact WooCommerce wc_rand_hash() format: 40 lowercase hex characters
        $consumerKey = 'ck_' . bin2hex(random_bytes(20));
        $consumerSecret = 'cs_' . bin2hex(random_bytes(20));

        $key = WcApiKey::create([
            'app_name' => $appName,
            'external_user_id' => $userId,
            'consumer_key' => $consumerKey,
            'consumer_secret' => $consumerSecret,
            'permissions' => $scope,
            'callback_url' => $callbackUrl,
            'return_url' => $returnUrl,
        ]);

        $callbackOk = true;
        if ($callbackUrl !== '') {
            $baseUrl = $this->cleanBaseUrl();
            $headers = [
                'Content-Type' => 'application/json;charset=UTF-8',
                'Accept' => 'application/json',
                'User-Agent' => 'WordPress/6.6.2; ' . $baseUrl,
            ];

            $payloads = [
                [
                    'key_id' => (int) $key->id,
                    'user_id' => $userId,
                    'consumer_key' => $consumerKey,
                    'consumer_secret' => $consumerSecret,
                    'key_permissions' => $scope,
                ],
            ];

            $callbackOk = false;
            foreach ($payloads as $attempt => $payload) {
                try {
                    $res = Http::withHeaders($headers)->timeout(25)->post($callbackUrl, $payload);
                    $callbackOk = $res->successful();

                    TaagerSyncLog::create([
                        'action' => 'wc_auth_callback',
                        'status' => $callbackOk ? 'success' : 'error',
                        'summary' => "محاولة #" . ($attempt + 1) . " ربط {$appName} -> HTTP {$res->status()}",
                        'request_payload' => [
                            'callback_url' => $callbackUrl,
                            'user_id' => $payload['user_id'],
                            'key_id' => $payload['key_id'],
                            'key_permissions' => $scope,
                            'referer' => $baseUrl . '/',
                        ],
                        'response_payload' => [
                            'status' => $res->status(),
                            'body' => Str::limit($res->body(), 400),
                            'headers' => $res->headers(),
                        ],
                    ]);

                    if ($callbackOk) {
                        break;
                    }
                } catch (Throwable $e) {
                    TaagerSyncLog::create([
                        'action' => 'wc_auth_callback',
                        'status' => 'error',
                        'summary' => "خطأ أثناء إرسال مفاتيح الربط إلى {$callbackUrl}",
                        'error_message' => $e->getMessage(),
                    ]);
                }
            }
        }

        $sep = str_contains($returnUrl, '?') ? '&' : '?';
        $redirectTo = $returnUrl . $sep . http_build_query([
            'success' => $callbackOk ? 1 : 0,
            'user_id' => $userId,
        ]);

        return redirect()->away($redirectTo);
    }

    /**
     * Authenticate WooCommerce REST API v3 requests (Basic Auth or query consumer_key/consumer_secret).
     */
    protected function authenticateWc(Request $request): ?WcApiKey
    {
        $ck = $request->getUser() ?: $request->query('consumer_key');
        $cs = $request->getPassword() ?: $request->query('consumer_secret');

        // Fallback 1: manually decode Authorization: Basic header (for Apache/Hostinger)
        if (!$ck || !$cs) {
            $authHeader = $request->header('Authorization')
                ?: $request->server('HTTP_AUTHORIZATION')
                ?: $request->server('REDIRECT_HTTP_AUTHORIZATION');
            if ($authHeader && str_starts_with($authHeader, 'Basic ')) {
                $decoded = base64_decode(substr($authHeader, 6), true);
                if ($decoded && str_contains($decoded, ':')) {
                    [$ck, $cs] = explode(':', $decoded, 2);
                }
            }
        }

        // Fallback 2: WooCommerce OAuth 1.0a (oauth_consumer_key in query or Authorization: OAuth header)
        $oauthCk = $request->query('oauth_consumer_key');
        if (!$oauthCk) {
            $authHeader = $request->header('Authorization') ?: '';
            if (preg_match('/oauth_consumer_key="([^"]+)"/', $authHeader, $m)) {
                $oauthCk = $m[1];
            }
        }

        $key = null;
        if ($ck && $cs) {
            $key = WcApiKey::where('consumer_key', $ck)->where('consumer_secret', $cs)->first();
        } elseif ($oauthCk) {
            $key = WcApiKey::where('consumer_key', $oauthCk)->first();
        }

        TaagerSyncLog::create([
            'action' => 'wc_incoming_request',
            'status' => $key ? 'success' : 'error',
            'summary' => ($key ? 'AUTH_OK ' : 'AUTH_FAIL ') . $request->method() . ' ' . $request->path(),
            'request_payload' => [
                'method' => $request->method(),
                'path' => $request->path(),
                'user_agent' => $request->userAgent(),
            ],
        ]);

        if ($key) {
            $key->update(['last_used_at' => now()]);
        }
        return $key;
    }

    protected function unauthorized(): JsonResponse
    {
        return response()->json([
            'code' => 'woocommerce_rest_cannot_view',
            'message' => 'Sorry, you cannot list resources.',
            'data' => ['status' => 401],
        ], 401);
    }

    /**
     * GET /wp-json/ (WordPress / WooCommerce API discovery)
     */
    public function discovery(): JsonResponse
    {
        $base = $this->cleanBaseUrl();
        return response()->json([
            'name' => 'Panda Shop Egypt',
            'description' => 'Panda Shop — Laravel Native WooCommerce Bridge for Taager Egypt',
            'url' => $base,
            'home' => $base,
            'namespaces' => ['wc/v3', 'wc/v2', 'wp/v2'],
            'authentication' => [],
            'routes' => [
                '/wc/v3' => ['namespace' => 'wc/v3'],
                '/wc/v3/products' => ['namespace' => 'wc/v3'],
                '/wc/v3/orders' => ['namespace' => 'wc/v3'],
                '/wc/v3/webhooks' => ['namespace' => 'wc/v3'],
                '/wc/v3/settings/general' => ['namespace' => 'wc/v3'],
                '/wc/v3/shipping/zones' => ['namespace' => 'wc/v3'],
            ],
        ]);
    }

    public function systemStatus(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();

        $base = $this->cleanBaseUrl();
        return response()->json([
            'environment' => [
                'home_url' => $base,
                'site_url' => $base,
                'version' => '9.0.0',
                'wp_version' => '6.6.0',
                'php_version' => PHP_VERSION,
            ],
            'settings' => [
                'currency' => 'EGP',
                'currency_symbol' => 'ج.م',
                'default_country' => 'EG',
            ],
        ]);
    }

    public function generalSettings(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();

        return response()->json([
            ['id' => 'woocommerce_currency', 'value' => 'EGP'],
            ['id' => 'woocommerce_default_country', 'value' => 'EG'],
            ['id' => 'woocommerce_allowed_countries', 'value' => 'specific'],
            ['id' => 'woocommerce_specific_allowed_countries', 'value' => ['EG']],
        ]);
    }

    public function listProducts(Request $request, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();

        $query = Product::with('category');
        if ($sku = $request->query('sku')) {
            $query->where('taager_sku', $sku);
        }
        if ($search = $request->query('search')) {
            $query->where('title', 'like', "%{$search}%");
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $products = $query->orderByDesc('id')->paginate($perPage);

        return response()->json(
            $products->getCollection()->map(fn ($p) => $bridge->formatProduct($p))->values()
        )->header('X-WP-Total', (string) $products->total())
         ->header('X-WP-TotalPages', (string) $products->lastPage());
    }

    public function getProduct(Request $request, int $id, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $product = Product::findOrFail($id);
        return response()->json($bridge->formatProduct($product));
    }

    public function createProduct(Request $request, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $product = $bridge->upsertProductFromWcPayload($request->all());
        return response()->json($bridge->formatProduct($product), 201);
    }

    public function updateProduct(Request $request, int $id, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $existing = Product::findOrFail($id);
        $product = $bridge->upsertProductFromWcPayload($request->all(), $existing);
        return response()->json($bridge->formatProduct($product));
    }

    public function deleteProduct(Request $request, int $id, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $product = Product::findOrFail($id);
        $formatted = $bridge->formatProduct($product);
        $product->update(['is_active' => false]);
        return response()->json($formatted);
    }

    public function batchProducts(Request $request, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();

        $created = [];
        $updated = [];
        foreach ((array) $request->input('create', []) as $row) {
            $created[] = $bridge->formatProduct($bridge->upsertProductFromWcPayload($row));
        }
        foreach ((array) $request->input('update', []) as $row) {
            $existing = !empty($row['id']) ? Product::find($row['id']) : null;
            $updated[] = $bridge->formatProduct($bridge->upsertProductFromWcPayload($row, $existing));
        }

        return response()->json(['create' => $created, 'update' => $updated, 'delete' => []]);
    }

    public function createVariation(Request $request, int $productId): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $product = Product::findOrFail($productId);

        $variants = is_array($product->variants) ? $product->variants : [];
        $label = collect((array) $request->input('attributes', []))->pluck('option')->filter()->implode(' / ') ?: ($request->input('sku') ?: 'Variant');
        $variants[] = [
            'label' => $label,
            'sku' => (string) ($request->input('sku') ?: $product->taager_sku),
            'in_stock' => ($request->input('stock_status', 'instock') !== 'outofstock'),
        ];
        $product->update(['variants' => $variants]);

        return response()->json([
            'id' => count($variants),
            'sku' => $request->input('sku', $product->taager_sku),
            'price' => (string) ($request->input('regular_price') ?: $product->selling_price),
            'attributes' => $request->input('attributes', []),
        ], 201);
    }

    protected function formatCategory(Category $cat): array
    {
        return [
            'id' => (int) $cat->id,
            'name' => $cat->name,
            'slug' => $cat->slug,
            'parent' => 0,
            'description' => $cat->description ?? '',
            'display' => 'default',
            'image' => null,
            'menu_order' => (int) $cat->sort_order,
            'count' => $cat->products()->count(),
        ];
    }

    public function listCategories(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $cats = Category::orderBy('sort_order')->get()->map(fn ($c) => $this->formatCategory($c))->values();
        return response()->json($cats);
    }

    public function createCategory(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $name = trim((string) $request->input('name', 'تصنيف جديد'));
        $cat = Category::firstOrCreate(
            ['name' => $name],
            ['slug' => $this->uniqueCatSlug($name), 'icon' => '🛍️', 'is_active' => true]
        );
        return response()->json($this->formatCategory($cat), 201);
    }

    public function batchCategories(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();

        $created = [];
        foreach ((array) $request->input('create', []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $cat = Category::firstOrCreate(
                ['name' => $name],
                [
                    'slug' => $this->uniqueCatSlug($name),
                    'icon' => '🛍️',
                    'is_active' => true,
                ]
            );
            $created[] = $this->formatCategory($cat);
        }

        $updated = [];
        foreach ((array) $request->input('update', []) as $row) {
            $cat = !empty($row['id']) ? Category::find($row['id']) : null;
            if ($cat) {
                if (!empty($row['name'])) {
                    $cat->update(['name' => trim((string) $row['name'])]);
                }
                $updated[] = $this->formatCategory($cat);
            }
        }

        return response()->json([
            'create' => $created,
            'update' => $updated,
            'delete' => [],
        ], 200);
    }

    protected function uniqueCatSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'cat-' . substr(md5($name), 0, 8);
        }
        $slug = $base;
        $i = 1;
        while (Category::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public function listOrders(Request $request, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $orders = Order::with('items')->orderByDesc('id')->limit(50)->get();
        return response()->json($orders->map(fn ($o) => $bridge->formatOrder($o))->values());
    }

    public function getOrder(Request $request, int $id, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $order = Order::with('items')->findOrFail($id);
        return response()->json($bridge->formatOrder($order));
    }

    public function updateOrder(Request $request, int $id, WooCommerceBridgeService $bridge): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $order = Order::with('items')->findOrFail($id);

        if ($wcStatus = $request->input('status')) {
            $mapped = match ($wcStatus) {
                'completed' => 'delivered',
                'cancelled' => 'cancelled',
                'refunded', 'failed' => 'returned',
                'processing' => 'confirmed',
                default => $order->status,
            };
            $order->update([
                'status' => $mapped,
                'taager_status' => 'WC: ' . $wcStatus,
                'taager_sync_status' => 'synced',
            ]);
        }

        return response()->json($bridge->formatOrder($order->fresh('items')));
    }

    protected function formatWebhook(WcWebhook $wh): array
    {
        $parts = explode('.', $wh->topic ?: 'order.created');
        $resource = $parts[0] ?? 'order';
        $event = $parts[1] ?? 'created';
        $hookMap = [
            'order.created' => ['woocommerce_new_order'],
            'order.updated' => ['woocommerce_update_order'],
            'order.deleted' => ['wp_trash_post'],
            'product.created' => ['woocommerce_new_product'],
            'product.updated' => ['woocommerce_update_product'],
        ];
        $created = ($wh->created_at ?? now())->format('Y-m-d\TH:i:s');
        $updated = ($wh->updated_at ?? now())->format('Y-m-d\TH:i:s');
        $base = $this->cleanBaseUrl();

        return [
            'id' => (int) $wh->id,
            'name' => $wh->name,
            'status' => $wh->status,
            'topic' => $wh->topic,
            'resource' => $resource,
            'event' => $event,
            'hooks' => $hookMap[$wh->topic] ?? ["woocommerce_{$event}_{$resource}"],
            'delivery_url' => $wh->delivery_url,
            'secret' => (string) $wh->secret,
            'date_created' => $created,
            'date_created_gmt' => $created,
            'date_modified' => $updated,
            'date_modified_gmt' => $updated,
            '_links' => [
                'self' => [['href' => "{$base}/wp-json/wc/v3/webhooks/{$wh->id}"]],
                'collection' => [['href' => "{$base}/wp-json/wc/v3/webhooks"]],
            ],
        ];
    }

    public function listWebhooks(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        return response()->json(WcWebhook::all()->map(fn ($w) => $this->formatWebhook($w))->values());
    }

    public function createWebhook(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $topic = (string) $request->input('topic', 'order.created');
        $deliveryUrl = (string) $request->input('delivery_url', '');
        $wh = WcWebhook::updateOrCreate(
            ['topic' => $topic, 'delivery_url' => $deliveryUrl],
            [
                'name' => (string) $request->input('name', 'Taager Webhook'),
                'status' => (string) $request->input('status', 'active'),
                'secret' => (string) $request->input('secret', Str::random(32)),
                'api_version' => (string) $request->input('api_version', 'wp_api_v3'),
            ]
        );

        // Real WooCommerce pings delivery_url with webhook_id upon creation
        if (!empty($wh->delivery_url)) {
            try {
                Http::asForm()
                    ->withHeaders(['User-Agent' => 'WooCommerce/9.0.0 Hookshot (WordPress/6.6.2)'])
                    ->timeout(5)
                    ->post($wh->delivery_url, ['webhook_id' => $wh->id]);
            } catch (Throwable) {
                // Non-fatal
            }
        }

        TaagerSyncLog::create([
            'action' => 'wc_webhook_registered',
            'status' => 'success',
            'summary' => "Taager سجّل Webhook جديد: {$wh->topic}",
            'request_payload' => ['topic' => $wh->topic, 'delivery_url' => $wh->delivery_url],
        ]);

        return response()->json($this->formatWebhook($wh), 201);
    }

    public function deleteWebhook(Request $request, int $id): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $wh = WcWebhook::findOrFail($id);
        $formatted = $this->formatWebhook($wh);
        $wh->delete();
        return response()->json($formatted);
    }

    public function shippingZones(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $govs = Governorate::where('is_active', true)->get()->map(fn ($g) => [
            'id' => $g->id,
            'name' => $g->name,
            'order' => $g->id,
            'shipping_fee' => (float) $g->shipping_fee,
        ]);
        return response()->json($govs);
    }

    public function createShippingZone(Request $request): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $name = trim((string) $request->input('name', 'مصر'));
        $gov = Governorate::firstOrCreate(
            ['name' => $name],
            ['shipping_fee' => 95, 'delivery_days' => '2-4 أيام عمل', 'is_active' => true]
        );
        return response()->json(['id' => (int) $gov->id, 'name' => $gov->name, 'order' => (int) $gov->id], 201);
    }

    public function updateShippingZoneLocations(Request $request, int $zoneId): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $locations = $request->all();
        return response()->json(array_is_list($locations) ? $locations : [], 200);
    }

    public function listShippingZoneMethods(Request $request, int $zoneId): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $gov = Governorate::find($zoneId);
        $fee = (string) ($gov?->shipping_fee ?? 95);

        return response()->json([[
            'id' => $zoneId,
            'instance_id' => $zoneId,
            'title' => 'سعر الشحن',
            'order' => 1,
            'enabled' => true,
            'method_id' => 'flat_rate',
            'method_title' => 'Flat rate',
            'settings' => [
                'title' => ['id' => 'title', 'value' => 'سعر الشحن'],
                'cost' => ['id' => 'cost', 'value' => $fee],
            ],
        ]]);
    }

    public function createShippingZoneMethod(Request $request, int $zoneId): JsonResponse
    {
        if (!$this->authenticateWc($request)) return $this->unauthorized();
        $gov = Governorate::find($zoneId);
        $cost = $request->input('settings.cost');
        if ($gov && is_numeric($cost)) {
            $gov->update(['shipping_fee' => (float) $cost]);
        }

        return response()->json([
            'id' => $zoneId,
            'instance_id' => $zoneId,
            'title' => (string) $request->input('settings.title', 'سعر الشحن'),
            'order' => 1,
            'enabled' => (bool) $request->input('enabled', true),
            'method_id' => (string) $request->input('method_id', 'flat_rate'),
            'method_title' => 'Flat rate',
            'settings' => [
                'title' => ['id' => 'title', 'value' => (string) $request->input('settings.title', 'سعر الشحن')],
                'cost' => ['id' => 'cost', 'value' => (string) ($cost ?? ($gov?->shipping_fee ?? 95))],
            ],
        ], 201);
    }

    public function updateShippingZoneMethod(Request $request, int $zoneId, int $instanceId): JsonResponse
    {
        return $this->createShippingZoneMethod($request, $zoneId);
    }

    public function fallbackWc(Request $request, string $any = ''): JsonResponse
    {
        $key = $this->authenticateWc($request);
        if (!$key) return $this->unauthorized();

        if ($request->isMethod('get')) {
            return response()->json([]);
        }
        return response()->json(['id' => 1, 'status' => 'ok', ...$request->all()], 200);
    }

    public function logUnmatchedWpJson(Request $request, string $any = ''): JsonResponse
    {
        TaagerSyncLog::create([
            'action' => 'wp_json_unmatched',
            'status' => 'error',
            'summary' => "UNMATCHED {$request->method()} /wp-json/{$any}",
            'request_payload' => [
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'user_agent' => $request->userAgent(),
                'body' => $request->all(),
            ],
        ]);
        return response()->json(['ok' => true, 'path' => $any], 200);
    }
}
