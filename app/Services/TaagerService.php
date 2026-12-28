<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCrossSell;
use App\Models\TaagerSetting;
use App\Models\TaagerSyncLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TaagerService
{
    protected TaagerSetting $settings;

    public function __construct()
    {
        $this->settings = TaagerSetting::current();
    }

    public function refreshSettings(): TaagerSetting
    {
        $this->settings = TaagerSetting::current()->fresh();
        return $this->settings;
    }

    public function hasCredentials(): bool
    {
        return !empty($this->settings->bearer_token) || !empty($this->settings->api_key);
    }

    protected function client(): PendingRequest
    {
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'country' => $this->settings->country_code ?: 'EGY',
            'X-Country' => $this->settings->country_code ?: 'EGY',
            'Accept-Language' => 'ar',
        ];

        if (!empty($this->settings->bearer_token)) {
            $token = $this->settings->bearer_token;
            $headers['Authorization'] = str_starts_with($token, 'Bearer ') ? $token : 'Bearer ' . $token;
        }

        if (!empty($this->settings->api_key)) {
            $headers['x-api-key'] = $this->settings->api_key;
            if (empty($headers['Authorization'])) {
                $headers['Authorization'] = 'Bearer ' . $this->settings->api_key;
            }
        }

        return Http::baseUrl(rtrim($this->settings->api_base_url ?: 'https://merchant.api.taager.com', '/'))
            ->withHeaders($headers)
            ->timeout((int) config('taager.timeout', 25));
    }

    protected function log(string $action, string $status, string $summary, ?array $req = null, ?array $res = null, ?string $err = null): TaagerSyncLog
    {
        return TaagerSyncLog::create([
            'action' => $action,
            'status' => $status,
            'summary' => $summary,
            'request_payload' => $req,
            'response_payload' => $res,
            'error_message' => $err,
        ]);
    }

    /**
     * Authenticate with Taager Egypt using merchant email & password to obtain a Bearer token.
     */
    public function login(string $email, string $password): array
    {
        $endpoints = ['/api/auth/login', '/auth/login', '/api/v1/auth/login'];
        $lastError = 'فشل الاتصال بخادم تاجر';

        foreach ($endpoints as $endpoint) {
            try {
                $response = Http::baseUrl(rtrim($this->settings->api_base_url, '/'))
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                        'country' => 'EGY',
                    ])
                    ->timeout(20)
                    ->post($endpoint, [
                        'email' => $email,
                        'username' => $email,
                        'password' => $password,
                    ]);

                if ($response->successful()) {
                    $json = $response->json() ?? [];
                    $token = $json['token']
                        ?? $json['accessToken']
                        ?? $json['access_token']
                        ?? ($json['data']['token'] ?? $json['data']['accessToken'] ?? null);

                    if ($token) {
                        $this->settings->update([
                            'email' => $email,
                            'bearer_token' => $token,
                            'taager_id' => (string) ($json['user']['TagerID'] ?? $json['user']['taagerId'] ?? $this->settings->taager_id),
                            'last_sync_at' => now(),
                            'last_sync_status' => 'authenticated',
                        ]);

                        $this->log('auth_login', 'success', 'تم تسجيل الدخول بنجاح وحفظ التوكن لحساب ' . $email, ['endpoint' => $endpoint, 'email' => $email], ['authenticated' => true]);

                        return ['ok' => true, 'message' => 'تم تسجيل الدخول وربط حساب تاجر مصر بنجاح'];
                    }
                }

                $lastError = $response->json('msg') ?? $response->json('message') ?? ('HTTP ' . $response->status());
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        $this->log('auth_login', 'error', 'فشل تسجيل الدخول في تاجر', ['email' => $email], null, $lastError);

        return ['ok' => false, 'message' => 'تعذر تسجيل الدخول: ' . $lastError . ' — يمكنك بدلاً من ذلك لصق API Key أو Bearer Token من حسابك على taager.com/eg/stores'];
    }

    /**
     * Test live connection to Taager Egypt API.
     */
    public function testConnection(): array
    {
        if (!$this->hasCredentials()) {
            return [
                'ok' => false,
                'message' => 'لم يتم إدخال API Key أو Bearer Token بعد. أدخل بيانات الربط من taager.com/eg/stores أو سجل الدخول بحسابك.',
            ];
        }

        try {
            $res = $this->client()->get('/api/categories', [
                'active' => 'true',
                'topLevel' => 'true',
                'country' => 'EGY',
            ]);

            if ($res->successful()) {
                $data = $res->json();
                $items = $this->extractList($data);
                $this->settings->update([
                    'last_sync_at' => now(),
                    'last_sync_status' => 'connected',
                ]);
                $this->log('test_connection', 'success', 'الاتصال بتاجر مصر ناجح (' . count($items) . ' تصنيف)', null, ['count' => count($items)]);

                return [
                    'ok' => true,
                    'message' => 'متصل بنجاح مع Taager Egypt API! تم رصد ' . count($items) . ' تصنيف نشط في مصر.',
                    'categories_count' => count($items),
                ];
            }

            $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 240);
            $this->log('test_connection', 'error', 'فشل اختبار الاتصال بتاجر مصر', null, null, $err);

            return ['ok' => false, 'message' => 'رفض الخادم الاتصال (' . $res->status() . '). تأكد من صلاحية API Key أو Bearer Token.'];
        } catch (Throwable $e) {
            $this->log('test_connection', 'error', 'خطأ في الاتصال بتاجر مصر', null, null, $e->getMessage());
            return ['ok' => false, 'message' => 'خطأ في الشبكة: ' . $e->getMessage()];
        }
    }

    /**
     * Sync Egypt categories from Taager API.
     */
    public function syncCategories(): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة API Key أو Bearer Token لتاجر أولاً.'];
        }

        try {
            $res = $this->client()->get('/api/categories', [
                'active' => 'true',
                'topLevel' => 'true',
                'country' => 'EGY',
            ]);

            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_categories', 'error', 'فشل سحب التصنيفات من تاجر', null, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب التصنيفات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $iconMap = [
                'إلكترونيات' => '⚡',
                'ملابس' => '👕',
                'منتجات ترفيهية' => '🎮',
                'الصحه والجمال' => '✨',
                'الصحة والجمال' => '✨',
                'المنزل' => '🏠',
                'تاجر جملة' => '📦',
            ];

            $synced = 0;
            foreach ($list as $idx => $row) {
                $taagerId = (string) ($row['id'] ?? $row['_id'] ?? '');
                $name = trim((string) ($row['arabicName'] ?? $row['name'] ?? $row['title'] ?? ''));
                if ($taagerId === '' || $name === '' || str_contains($name, 'اختبار')) {
                    continue;
                }

                Category::updateOrCreate(
                    ['taager_id' => $taagerId],
                    [
                        'name' => $name,
                        'slug' => $this->uniqueSlug(Category::class, $name, $taagerId),
                        'icon' => $iconMap[$name] ?? '🛍️',
                        'sort_order' => $idx + 1,
                        'is_active' => true,
                    ]
                );
                $synced++;
            }

            $this->settings->update(['last_sync_at' => now(), 'last_sync_status' => 'categories_synced']);
            $this->log('sync_categories', 'success', "تمت مزامنة {$synced} تصنيف من تاجر مصر", null, ['synced' => $synced]);

            return ['ok' => true, 'synced' => $synced, 'message' => "تمت مزامنة {$synced} تصنيف من Taager مصر بنجاح."];
        } catch (Throwable $e) {
            $this->log('sync_categories', 'error', 'استثناء أثناء مزامنة التصنيفات', null, null, $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Sync Egypt provinces & shipping rates from Taager API.
     */
    public function syncProvinces(): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة API Key أو Bearer Token لتاجر أولاً.'];
        }

        try {
            $res = $this->client()->get('/provinces', ['country' => 'EGY']);
            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_provinces', 'error', 'فشل سحب المحافظات من تاجر', null, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب المحافظات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $synced = 0;

            foreach ($list as $row) {
                $provId = (string) ($row['id'] ?? $row['_id'] ?? '');
                $name = trim((string) ($row['location'] ?? $row['arabicName'] ?? $row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $fee = (float) ($row['shippingRevenue'] ?? $row['shippingCost'] ?? $row['shippingFee'] ?? $this->defaultEgyptShippingFee($name));

                Governorate::updateOrCreate(
                    ['name' => $name],
                    [
                        'taager_province_id' => $provId ?: null,
                        'shipping_fee' => $fee > 0 ? $fee : $this->defaultEgyptShippingFee($name),
                        'delivery_days' => $fee <= 95 ? '1-3 أيام عمل' : ($fee <= 100 ? '2-4 أيام عمل' : '3-5 أيام عمل'),
                        'is_active' => true,
                    ]
                );
                $synced++;
            }

            $this->log('sync_provinces', 'success', "تمت مزامنة {$synced} محافظة من تاجر مصر", null, ['synced' => $synced]);
            return ['ok' => true, 'synced' => $synced, 'message' => "تمت مزامنة {$synced} محافظة مصرية من Taager API."];
        } catch (Throwable $e) {
            $this->log('sync_provinces', 'error', 'استثناء أثناء مزامنة المحافظات', null, null, $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Sync Egypt products from Taager API (/api/products/variants).
     */
    public function syncProducts(?string $categoryTaagerId = null, int $page = 1, int $pageSize = 25, string $query = ''): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة API Key أو Bearer Token لتاجر أولاً لتشغيل السحب الحي.'];
        }

        $params = [
            'pageSize' => $pageSize,
            'page' => $page,
            'sortBy' => 'introducedAt',
            'sortOrder' => 'descending',
            'country' => 'EGY',
            'query' => $query,
        ];
        if ($categoryTaagerId) {
            $params['categoryId'] = $categoryTaagerId;
        }

        try {
            $res = $this->client()->get('/api/products/variants', $params);
            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_products', 'error', 'فشل سحب المنتجات من تاجر مصر', $params, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب المنتجات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $defaultCategory = Category::firstOrCreate(
                ['slug' => 'general-egypt'],
                ['name' => 'منتجات مميزة', 'icon' => '🔥', 'is_active' => true]
            );

            $synced = 0;
            $syncedProducts = [];

            foreach ($list as $item) {
                $taagerProductId = (string) ($item['id'] ?? $item['_id'] ?? $item['productId'] ?? '');
                $sku = (string) ($item['prodID'] ?? $item['sku'] ?? $item['variantSku'] ?? ($taagerProductId ? 'TG-EG-' . $taagerProductId : ''));
                $title = trim((string) ($item['productName'] ?? $item['name'] ?? $item['title'] ?? ''));

                if ($title === '' || $sku === '') {
                    continue;
                }

                $catTaagerId = (string) ($item['categoryId'] ?? ($item['category']['id'] ?? $categoryTaagerId ?? ''));
                $category = $catTaagerId
                    ? (Category::where('taager_id', $catTaagerId)->first() ?? $defaultCategory)
                    : $defaultCategory;

                $wholesale = (float) ($item['productPrice'] ?? $item['originalPrice'] ?? $item['price'] ?? 200);
                $minProfit = (float) ($item['productProfit'] ?? $item['minProfit'] ?? $this->settings->min_profit_egp ?? 60);
                $markupPrice = round($wholesale * (1 + (($this->settings->default_markup_percent ?? 35) / 100)));
                $sellingPrice = max($markupPrice, $wholesale + max($minProfit, (float) $this->settings->min_profit_egp));
                $sellingPrice = ceil($sellingPrice / 5) * 5; // Clean Egyptian pricing ending in 0 or 5
                $compareAt = ceil(($sellingPrice * 1.28) / 5) * 5;

                $images = $this->extractImages($item);
                $primaryImage = $images[0] ?? 'https://media.taager.com/4e13e66d-379e-4126-bfe5-0884a50e2726.jpg';
                $variants = $this->extractVariants($item, $sku);
                $description = trim((string) ($item['productDescription'] ?? $item['description'] ?? $title));

                $product = Product::updateOrCreate(
                    ['taager_sku' => $sku],
                    [
                        'taager_product_id' => $taagerProductId ?: null,
                        'category_id' => $category->id,
                        'title' => $title,
                        'slug' => $this->uniqueSlug(Product::class, $title, $sku),
                        'short_pitch' => Str::limit(strip_tags($description), 180) ?: 'منتج أصلي عالي الجودة متاح الآن بشحن سريع لجميع محافظات مصر والدفع عند الاستلام.',
                        'description' => $description,
                        'features' => $this->buildLandingFeatures($title, $description),
                        'faqs' => $this->defaultFaqs(),
                        'reviews' => $this->defaultReviews($title),
                        'primary_image' => $primaryImage,
                        'gallery' => $images ?: [$primaryImage],
                        'variants' => $variants,
                        'taager_wholesale_price' => $wholesale,
                        'selling_price' => $sellingPrice,
                        'compare_at_price' => $compareAt,
                        'profit' => max(0, $sellingPrice - $wholesale),
                        'bundle_offers' => $this->buildBundles($sellingPrice),
                        'stock' => (int) ($item['productAvailability'] ?? $item['quantity'] ?? $item['stock'] ?? 85),
                        'confirmation_rate' => (int) ($item['confirmationRate'] ?? 96),
                        'badge' => $synced < 4 ? 'الأكثر مبيعاً 🔥' : 'وصل حديثاً',
                        'is_featured' => $synced < 6,
                        'is_active' => true,
                        'taager_raw' => $item,
                        'synced_at' => now(),
                    ]
                );

                $syncedProducts[] = $product;
                $synced++;
            }

            // Auto-wire cross-sells & upsells for newly synced products
            $this->autoWireCrossSells($syncedProducts);

            $this->settings->update([
                'last_sync_at' => now(),
                'last_sync_status' => "synced_{$synced}_products",
            ]);

            $this->log('sync_products', 'success', "تمت مزامنة {$synced} منتج من تاجر مصر", $params, ['synced' => $synced]);

            return [
                'ok' => true,
                'synced' => $synced,
                'message' => "تم سحب وتحديث {$synced} منتج من Taager مصر بنجاح وتجهيز صفحات الهبوط والعروض لها!",
            ];
        } catch (Throwable $e) {
            $this->log('sync_products', 'error', 'خطأ أثناء سحب المنتجات من تاجر', $params, null, $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Push a customer order directly to Taager Egypt API.
     */
    public function pushOrder(Order $order): array
    {
        $order->loadMissing(['items.product', 'governorate']);

        $productsPayload = [];
        $productIds = [];
        $productQuantities = [];
        $productPrices = [];

        foreach ($order->items as $item) {
            $sku = $item->taager_sku ?: ($item->product?->taager_sku ?? 'UNKNOWN');
            $productsPayload[] = [
                'prodID' => $sku,
                'sku' => $sku,
                'productQty' => (int) $item->quantity,
                'quantity' => (int) $item->quantity,
                'productPrice' => (float) $item->unit_price,
                'sellingPrice' => (float) $item->unit_price,
            ];
            $productIds[] = $sku;
            $productQuantities[] = (int) $item->quantity;
            $productPrices[] = (float) $item->unit_price;
        }

        $payload = [
            'country' => 'EGY',
            'receiverName' => $order->customer_name,
            'phoneNumber' => $this->normalizeEgyptPhone($order->customer_phone),
            'phoneNumber2' => $order->customer_alt_phone ? $this->normalizeEgyptPhone($order->customer_alt_phone) : '',
            'province' => $order->governorate_name,
            'zone' => $order->city_zone ?: '',
            'streetName' => $order->address,
            'notes' => trim(($order->notes ? $order->notes . ' | ' : '') . 'Panda Order: ' . $order->order_number),
            'orderSource' => [
                'pageName' => 'Panda Shop Egypt',
                'pageUrl' => config('app.url'),
                'externalOrderId' => $order->order_number,
            ],
            'freeShipping' => $order->shipping_fee <= 0,
            'cashOnDelivery' => (float) $order->total,
            'products' => $productsPayload,
            'productIds' => $productIds,
            'productQuantities' => $productQuantities,
            'productPrices' => $productPrices,
        ];

        if (!$this->hasCredentials()) {
            $order->update([
                'taager_sync_status' => 'local_only',
                'taager_status' => 'بانتظار ربط API Key لإرساله لتاجر',
                'taager_response' => ['info' => 'Saved locally; configure Taager API Key / Bearer Token in Admin to push live.'],
            ]);

            $this->log('push_order', 'error', "الطلب {$order->order_number} محفوظ محلياً — لم يتم ضبط مفتاح Taager API بعد", $payload, null, 'Missing credentials');

            return [
                'ok' => false,
                'local_only' => true,
                'message' => 'تم حفظ الطلب محلياً، أضف Taager API Key في لوحة التحكم لإرساله تلقائياً لتاجر.',
            ];
        }

        try {
            $res = $this->client()->post('/api/orders', $payload);

            if ($res->successful()) {
                $json = $res->json() ?? [];
                $taagerOrderId = (string) (
                    $json['orderID']
                    ?? $json['orderId']
                    ?? $json['id']
                    ?? ($json['data']['orderID'] ?? $json['data']['id'] ?? ('TG-' . $order->id))
                );

                $order->update([
                    'taager_order_id' => $taagerOrderId,
                    'taager_status' => $json['status'] ?? 'تم استلام الطلب',
                    'taager_sync_status' => 'synced',
                    'taager_response' => $json,
                ]);

                $this->log('push_order', 'success', "تم إرسال الطلب {$order->order_number} لتاجر بنجاح ({$taagerOrderId})", $payload, $json);

                return [
                    'ok' => true,
                    'taager_order_id' => $taagerOrderId,
                    'message' => 'تم إرسال الطلب إلى Taager مصر بنجاح!',
                ];
            }

            $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 350);
            $order->update([
                'taager_sync_status' => 'failed',
                'taager_response' => ['status' => $res->status(), 'body' => $res->json() ?? $res->body()],
            ]);

            $this->log('push_order', 'error', "فشل إرسال الطلب {$order->order_number} لتاجر", $payload, $res->json(), $err);

            return ['ok' => false, 'message' => 'فشل إرسال الطلب لتاجر: ' . $err];
        } catch (Throwable $e) {
            $order->update([
                'taager_sync_status' => 'failed',
                'taager_response' => ['exception' => $e->getMessage()],
            ]);
            $this->log('push_order', 'error', "خطأ شبكة أثناء إرسال الطلب {$order->order_number}", $payload, null, $e->getMessage());

            return ['ok' => false, 'message' => 'خطأ في الاتصال بتاجر: ' . $e->getMessage()];
        }
    }

    /**
     * Pull latest order status from Taager Egypt API.
     */
    public function trackOrder(Order $order): array
    {
        if (!$order->taager_order_id) {
            return ['ok' => false, 'message' => 'هذا الطلب غير مرتبط برقم طلب في تاجر بعد.'];
        }
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'بيانات ربط Taager API غير مضبوطة.'];
        }

        try {
            $encodedId = rawurlencode($order->taager_order_id);
            $res = $this->client()->get("/admin/orders/{$encodedId}/status-tracking");

            if ($res->successful()) {
                $json = $res->json() ?? [];
                $taagerStatus = (string) ($json['status'] ?? $json['currentStatus'] ?? ($json['data']['status'] ?? $order->taager_status));
                $mappedStatus = $this->mapTaagerStatus($taagerStatus);

                $order->update([
                    'taager_status' => $taagerStatus,
                    'status' => $mappedStatus,
                    'taager_response' => $json,
                ]);

                $this->log('track_order', 'success', "تم تحديث حالة الطلب {$order->order_number} إلى {$taagerStatus}", ['taager_order_id' => $order->taager_order_id], $json);

                return ['ok' => true, 'taager_status' => $taagerStatus, 'status' => $mappedStatus];
            }

            return ['ok' => false, 'message' => 'تعذر جلب الحالة (HTTP ' . $res->status() . ')'];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Handle incoming Taager Webhook status update.
     */
    public function handleWebhook(array $payload): array
    {
        $taagerOrderId = (string) ($payload['orderID'] ?? $payload['orderId'] ?? $payload['taager_order_id'] ?? '');
        $externalId = (string) ($payload['externalOrderId'] ?? $payload['order_number'] ?? '');
        $taagerStatus = (string) ($payload['status'] ?? $payload['orderStatus'] ?? '');

        $order = Order::query()
            ->when($taagerOrderId !== '', fn ($q) => $q->where('taager_order_id', $taagerOrderId))
            ->when($taagerOrderId === '' && $externalId !== '', fn ($q) => $q->where('order_number', $externalId))
            ->first();

        if (!$order) {
            $this->log('webhook', 'error', 'تم استقبال Webhook لطلب غير موجود محلياً', $payload, null, 'Order not found');
            return ['ok' => false, 'message' => 'Order not found'];
        }

        $mapped = $this->mapTaagerStatus($taagerStatus);
        $order->update([
            'taager_status' => $taagerStatus ?: $order->taager_status,
            'status' => $mapped,
            'taager_sync_status' => 'synced',
        ]);

        $this->log('webhook', 'success', "Webhook: تحديث الطلب {$order->order_number} إلى {$taagerStatus}", $payload, ['mapped_status' => $mapped]);

        return ['ok' => true, 'order_number' => $order->order_number, 'status' => $mapped];
    }

    public function mapTaagerStatus(string $taagerStatus): string
    {
        $s = mb_strtolower(trim($taagerStatus));

        return match (true) {
            str_contains($s, 'توصيل') && !str_contains($s, 'تعليق') || str_contains($s, 'deliver') => 'delivered',
            str_contains($s, 'شحن') || str_contains($s, 'ship') || str_contains($s, 'delivery_in_progress') => 'shipping',
            str_contains($s, 'تأكيد') || str_contains($s, 'confirm') => 'confirmed',
            str_contains($s, 'مرتجع') || str_contains($s, 'return') => 'returned',
            str_contains($s, 'ملغي') || str_contains($s, 'cancel') => 'cancelled',
            default => 'pending',
        };
    }

    protected function extractList(mixed $json): array
    {
        if (!is_array($json)) {
            return [];
        }
        if (array_is_list($json)) {
            return $json;
        }
        foreach (['data', 'products', 'variants', 'categories', 'provinces', 'items', 'results'] as $key) {
            if (isset($json[$key]) && is_array($json[$key])) {
                if (array_is_list($json[$key])) {
                    return $json[$key];
                }
                foreach (['items', 'products', 'variants', 'data'] as $sub) {
                    if (isset($json[$key][$sub]) && is_array($json[$key][$sub])) {
                        return $json[$key][$sub];
                    }
                }
            }
        }
        return [];
    }

    protected function extractImages(array $item): array
    {
        $images = [];
        foreach (['productPicture', 'primaryImage', 'image', 'thumbnail'] as $k) {
            if (!empty($item[$k]) && is_string($item[$k])) {
                $images[] = $this->normalizeImageUrl($item[$k]);
            }
        }
        foreach (['extraImage1', 'extraImage2', 'extraImage3', 'extraImage4', 'extraImage5', 'extraImage6'] as $k) {
            if (!empty($item[$k]) && is_string($item[$k])) {
                $images[] = $this->normalizeImageUrl($item[$k]);
            }
        }
        foreach (['images', 'gallery', 'productPictures'] as $k) {
            if (!empty($item[$k]) && is_array($item[$k])) {
                foreach ($item[$k] as $img) {
                    $url = is_string($img) ? $img : ($img['url'] ?? $img['src'] ?? null);
                    if ($url) {
                        $images[] = $this->normalizeImageUrl($url);
                    }
                }
            }
        }
        return array_values(array_unique($images));
    }

    protected function normalizeImageUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        return 'https://media.taager.com/' . ltrim($url, '/');
    }

    protected function extractVariants(array $item, string $defaultSku): array
    {
        $variants = [];
        $raw = $item['variants'] ?? $item['attributes'] ?? $item['sizes'] ?? [];
        if (is_array($raw)) {
            foreach ($raw as $v) {
                if (is_string($v)) {
                    $variants[] = ['label' => $v, 'sku' => $defaultSku, 'in_stock' => true];
                } elseif (is_array($v)) {
                    $label = $v['label'] ?? $v['name'] ?? $v['size'] ?? $v['color'] ?? ($v['value'] ?? null);
                    if ($label) {
                        $variants[] = [
                            'label' => (string) $label,
                            'sku' => (string) ($v['sku'] ?? $v['prodID'] ?? $defaultSku),
                            'in_stock' => (bool) ($v['inStock'] ?? true),
                        ];
                    }
                }
            }
        }
        return $variants;
    }

    protected function buildBundles(float $price): array
    {
        $twoTotal = ceil(($price * 2 * 0.88) / 5) * 5;
        $threeTotal = ceil(($price * 3 * 0.80) / 5) * 5;

        return [
            [
                'qty' => 1,
                'label' => 'قطعة واحدة',
                'badge' => null,
                'unit_price' => $price,
                'total_price' => $price,
                'savings' => 0,
                'free_shipping' => false,
            ],
            [
                'qty' => 2,
                'label' => 'قطعتين (وفر 12%)',
                'badge' => 'الأكثر طلباً 🔥',
                'unit_price' => round($twoTotal / 2, 2),
                'total_price' => $twoTotal,
                'savings' => max(0, ($price * 2) - $twoTotal),
                'free_shipping' => false,
            ],
            [
                'qty' => 3,
                'label' => '3 قطع (وفر 20% + شحن مجاني)',
                'badge' => 'أفضل قيمة 🎁',
                'unit_price' => round($threeTotal / 3, 2),
                'total_price' => $threeTotal,
                'savings' => max(0, ($price * 3) - $threeTotal),
                'free_shipping' => true,
            ],
        ];
    }

    protected function buildLandingFeatures(string $title, string $description): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/[\r\n•\-]+/u', strip_tags($description)))));
        $picked = array_slice($lines, 0, 5);
        if (count($picked) < 3) {
            return [
                'خامات أصلية مختارة بعناية وجودة مضمونة 100%',
                'توصيل سريع لباب البيت لجميع محافظات مصر خلال 1-4 أيام',
                'الدفع عند الاستلام مع حق المعاينة الكاملة قبل الدفع',
                'استبدال واسترجاع سهل خلال 14 يوم بدون تعقيد',
            ];
        }
        return $picked;
    }

    protected function defaultFaqs(): array
    {
        return [
            ['q' => 'هل متاح المعاينة قبل الاستلام؟', 'a' => 'نعم بالتأكيد، يمكنك معاينة المنتج والتأكد من جودته ومطابقته قبل دفع أي مبلغ للمندوب.'],
            ['q' => 'مدة التوصيل لمحافظات مصر قد إيه؟', 'a' => 'القاهرة والجيزة والإسكندرية خلال 1 إلى 3 أيام عمل، وباقي محافظات مصر خلال 2 إلى 5 أيام عمل.'],
            ['q' => 'إزاي أقدر أستبدل أو أرجع المنتج؟', 'a' => 'معاك ضمان استبدال واسترجاع خلال 14 يوم من تاريخ الاستلام، تواصل معانا برقم الطلب وهنتابع معاك فوراً.'],
        ];
    }

    protected function defaultReviews(string $title): array
    {
        return [
            ['name' => 'أحمد محمود', 'city' => 'القاهرة', 'rating' => 5, 'comment' => 'المنتج ممتاز جداً وخامته أعلى من المتوقع، والتوصيل وصلني تاني يوم!'],
            ['name' => 'سارة إبراهيم', 'city' => 'الإسكندرية', 'rating' => 5, 'comment' => 'طلبت عرض القطعتين ووفرت كتير، نفس الصور بالظبط والتغليف شيك جداً.'],
            ['name' => 'كريم طارق', 'city' => 'الجيزة', 'rating' => 5, 'comment' => 'تعامل محترم وسرعة في التأكيد، أنصح بالتجربة فعلاً.'],
        ];
    }

    protected function autoWireCrossSells(array $products): void
    {
        $pool = Product::where('is_active', true)->orderByDesc('is_featured')->limit(12)->get();
        if ($pool->count() < 2) {
            return;
        }

        foreach ($products as $product) {
            $others = $pool->where('id', '!=', $product->id)->values();
            if ($others->isEmpty()) {
                continue;
            }

            // Order bump (inside checkout form)
            $bump = $others->get(0);
            ProductCrossSell::updateOrCreate(
                ['product_id' => $product->id, 'cross_sell_product_id' => $bump->id, 'type' => 'bump'],
                ['discount_percent' => 25, 'pitch' => 'أضف هذا المنتج لطلبك الآن بخصم حصري 25% بدون مصاريف شحن إضافية!', 'sort_order' => 1]
            );

            // Post-purchase 1-click upsell
            $upsell = $others->get(1) ?? $bump;
            ProductCrossSell::updateOrCreate(
                ['product_id' => $product->id, 'cross_sell_product_id' => $upsell->id, 'type' => 'upsell'],
                ['discount_percent' => 30, 'pitch' => 'عرض حصري لمرة واحدة بعد الطلب: خصم 30% + شحن مجاني مع نفس الشحنة!', 'sort_order' => 1]
            );

            // Cross-sell recommendations
            foreach ($others->slice(0, 3) as $i => $cs) {
                ProductCrossSell::updateOrCreate(
                    ['product_id' => $product->id, 'cross_sell_product_id' => $cs->id, 'type' => 'cross_sell'],
                    ['discount_percent' => 15, 'pitch' => 'يُشترى معاً باستمرار', 'sort_order' => $i + 1]
                );
            }
        }
    }

    protected function normalizeEgyptPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '20') && strlen($digits) === 12) {
            return '0' . substr($digits, 2);
        }
        return $digits;
    }

    protected function defaultEgyptShippingFee(string $name): float
    {
        $tier95 = ['القاهرة', 'الجيزة', 'الإسكندرية', 'الأسكندرية'];
        $tier105 = ['سوهاج', 'أسيوط', 'اسيوط', 'الفيوم', 'أسوان', 'اسوان', 'قنا', 'المنيا', 'منيا', 'مطروح', 'الأقصر', 'البحر الأحمر', 'الغردقة', 'الوادي الجديد', 'سيناء'];

        foreach ($tier95 as $g) {
            if (str_contains($name, $g)) {
                return 95;
            }
        }
        foreach ($tier105 as $g) {
            if (str_contains($name, $g)) {
                return 105;
            }
        }
        return 100;
    }

    protected function uniqueSlug(string $modelClass, string $name, string $suffix): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'item-' . Str::slug($suffix);
        }
        $slug = $base . '-' . strtolower(Str::substr(preg_replace('/[^a-zA-Z0-9]/', '', $suffix), -6));
        $existing = $modelClass::where('slug', $slug)->first();
        if ($existing) {
            return $slug;
        }
        return $slug;
    }
}
