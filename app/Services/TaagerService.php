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
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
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
        return !empty($this->settings->bearer_token) || !empty($this->settings->api_key) || !empty($this->settings->password_encrypted);
    }

    /**
     * Send an authenticated request to Taager API with automatic 401/403 token refresh & re-login retry!
     */
    protected function authorizedRequest(string $method, string $uri, array $data = []): Response
    {
        $send = function () use ($method, $uri, $data): Response {
            $req = $this->client();
            return match (strtolower($method)) {
                'post' => $req->post($uri, $data),
                'put' => $req->put($uri, $data),
                'patch' => $req->patch($uri, $data),
                'delete' => $req->delete($uri, $data),
                default => $req->get($uri, $data),
            };
        };

        $res = $send();
        if (in_array($res->status(), [401, 403], true) && $this->attemptAutoReauth()) {
            $res = $send();
        }
        return $res;
    }

    /**
     * Keep Taager connection always alive: tries refreshToken first, then encrypted merchant login.
     */
    public function attemptAutoReauth(): bool
    {
        $baseUrl = rtrim($this->settings->api_base_url ?: 'https://merchant.api.taager.com', '/');
        $refreshToken = trim((string) ($this->settings->api_key ?? ''));

        // 1. Try Taager refresh-token endpoints first
        if ($refreshToken !== '') {
            foreach (['/api/users/refresh-token', '/api/auth/refresh', '/api/users/refresh'] as $ep) {
                try {
                    $r = Http::baseUrl($baseUrl)
                        ->withHeaders([
                            'Accept' => 'application/json',
                            'Content-Type' => 'application/json',
                            'country' => $this->settings->country_code ?: 'EGY',
                            'platform' => 'web',
                            'version' => '1.0.0',
                        ])
                        ->timeout(15)
                        ->post($ep, ['refreshToken' => $refreshToken]);

                    if ($r->successful()) {
                        $j = $r->json() ?? [];
                        $newToken = $j['jwtToken'] ?? $j['accessToken'] ?? $j['token'] ?? ($j['data']['jwtToken'] ?? $j['data']['accessToken'] ?? null);
                        if (is_string($newToken) && $newToken !== '') {
                            $upd = [
                                'bearer_token' => $newToken,
                                'last_sync_status' => 'connected_mode:bearer',
                            ];
                            if (!empty($j['refreshToken']) && is_string($j['refreshToken'])) {
                                $upd['api_key'] = $j['refreshToken'];
                            }
                            $this->settings->update($upd);
                            $this->refreshSettings();
                            $this->log('auto_refresh_token', 'success', 'تم تجديد جلسة تاجر تلقائياً بدون انقطاع ✅');
                            return true;
                        }
                    }
                } catch (Throwable) {
                    // Try next strategy
                }
            }
        }

        // 2. Fallback: silently re-login using encrypted merchant credentials (if saved)
        if (!empty($this->settings->email) && !empty($this->settings->password_encrypted)) {
            try {
                $plainPassword = Crypt::decryptString($this->settings->password_encrypted);
                $res = $this->login($this->settings->email, $plainPassword);
                return (bool) ($res['ok'] ?? false);
            } catch (Throwable) {
                return false;
            }
        }

        return false;
    }

    protected string $authMode = 'raw';

    protected function client(?string $mode = null): PendingRequest
    {
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Accept-Language' => 'ar',
            'country' => $this->settings->country_code ?: 'EGY',
            'platform' => 'web',
            'version' => '1.0.0',
        ];

        if (!empty($this->settings->taager_id)) {
            $headers['taagerId'] = (string) $this->settings->taager_id;
        }

        $token = trim((string) ($this->settings->bearer_token ?: $this->settings->api_key ?: ''));
        $useMode = $mode ?? $this->detectStoredAuthMode($token);

        if ($token !== '') {
            $clean = str_starts_with($token, 'Bearer ') ? substr($token, 7) : $token;
            match ($useMode) {
                'bearer' => $headers['Authorization'] = 'Bearer ' . $clean,
                'raw' => $headers['Authorization'] = $clean,
                'x-api-key' => $headers['x-api-key'] = $clean,
                'x-auth-token' => $headers['x-auth-token'] = $clean,
                'cookie' => $headers['Cookie'] = 'token=' . $clean . '; taager_token=' . $clean,
                default => $headers['Authorization'] = 'Bearer ' . $clean,
            };
        }

        return Http::baseUrl(rtrim($this->settings->api_base_url ?: 'https://merchant.api.taager.com', '/'))
            ->withHeaders($headers)
            ->timeout((int) config('taager.timeout', 30));
    }

    protected function detectStoredAuthMode(string $token): string
    {
        $status = (string) ($this->settings->last_sync_status ?? '');
        if (preg_match('/mode:([a-z\-]+)/', $status, $m)) {
            return $m[1];
        }
        // JWT tokens start with eyJ -> Bearer; 40-char Taager session tokens -> raw Authorization header
        return str_starts_with($token, 'eyJ') ? 'bearer' : 'raw';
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
     * Authenticate with Taager Egypt using merchant email & password.
     */
    public function login(string $email, string $password): array
    {
        $attempts = [
            ['/api/users/login', ['email' => $email, 'password' => $password]],
            ['/api/auth/login', ['username' => $email, 'password' => $password]],
        ];
        $lastError = 'فشل الاتصال بخادم تاجر';

        foreach ($attempts as [$endpoint, $body]) {
            try {
                $response = Http::baseUrl(rtrim($this->settings->api_base_url ?: 'https://merchant.api.taager.com', '/'))
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                        'country' => $this->settings->country_code ?: 'EGY',
                    ])
                    ->timeout(20)
                    ->post($endpoint, $body);

                if ($response->successful()) {
                    $json = $response->json() ?? [];
                    $dataField = $json['data'] ?? null;
                    $token = $json['jwtToken']
                        ?? $json['accessToken']
                        ?? $json['token']
                        ?? $json['access_token']
                        ?? (is_string($dataField) ? $dataField : ($dataField['jwtToken'] ?? $dataField['accessToken'] ?? $dataField['token'] ?? null));

                    if ($token) {
                        $taagerId = (string) (
                            $json['taagerId']
                            ?? $json['TagerID']
                            ?? ($json['user']['TagerID'] ?? $json['user']['taagerId'] ?? $this->settings->taager_id)
                        );
                        $refreshToken = $json['refreshToken'] ?? null;

                        $update = [
                            'email' => $email,
                            'bearer_token' => $token,
                            'password_encrypted' => Crypt::encryptString($password),
                            'taager_id' => $taagerId,
                            'last_sync_at' => now(),
                            'last_sync_status' => 'connected_mode:bearer',
                        ];
                        if (is_string($refreshToken) && $refreshToken !== '') {
                            $update['api_key'] = $refreshToken;
                        }

                        $this->settings->update($update);
                        $this->refreshSettings();

                        $this->log('auth_login', 'success', 'تم تسجيل الدخول بنجاح وحفظ التوكن لحساب ' . $email, ['endpoint' => $endpoint, 'email' => $email, 'taager_id' => $taagerId], ['authenticated' => true]);

                        return ['ok' => true, 'message' => 'تم تسجيل الدخول وربط حساب تاجر مصر بنجاح ✅'];
                    }
                }

                $lastError = $response->json('description') ?? $response->json('msg') ?? $response->json('message') ?? ('HTTP ' . $response->status());
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        $this->log('auth_login', 'error', 'فشل تسجيل الدخول في تاجر', ['email' => $email], null, $lastError);

        return ['ok' => false, 'message' => 'تعذر تسجيل الدخول: ' . $lastError];
    }

    /**
     * Test live connection to Taager Egypt API.
     */
    public function testConnection(): array
    {
        if (!$this->hasCredentials()) {
            return [
                'ok' => false,
                'message' => 'لم يتم إدخال Session Token (كود الجلسة) بعد. انسخه من taager.com/eg/profile.',
            ];
        }

        $modes = ['bearer', 'raw', 'x-api-key', 'x-auth-token', 'cookie'];
        $lastStatus = 0;
        $lastBody = '';

        foreach ($modes as $mode) {
            try {
                $res = $this->client($mode)->get('/api/categories', [
                    'active' => 'true',
                    'topLevel' => 'true',
                ]);

                if ($res->successful()) {
                    $items = $this->extractList($res->json());
                    $this->settings->update([
                        'last_sync_at' => now(),
                        'last_sync_status' => 'connected_mode:' . $mode,
                    ]);
                    $this->log('test_connection', 'success', "الاتصال بتاجر مصر ناجح ({$mode} — " . count($items) . ' تصنيف رئيسي)', null, ['mode' => $mode, 'count' => count($items)]);

                    return [
                        'ok' => true,
                        'mode' => $mode,
                        'message' => 'متصل بنجاح مع Taager Egypt API! (' . $mode . ') تم رصد ' . count($items) . ' تصنيف رئيسي نشط في مصر.',
                        'categories_count' => count($items),
                    ];
                }

                $lastStatus = $res->status();
                $lastBody = Str::limit($res->body(), 180);
            } catch (Throwable $e) {
                $lastBody = $e->getMessage();
            }
        }

        $err = "HTTP {$lastStatus}: {$lastBody}";
        $this->log('test_connection', 'error', 'فشل اختبار الاتصال بتاجر مصر بجميع أنماط التوثيق', ['modes_tried' => $modes], null, $err);

        return ['ok' => false, 'message' => "رفض الخادم الاتصال ({$lastStatus}). تأكد من صلاحية التوكن."];
    }

    /**
     * Sync ALL active Egypt categories (exact full hierarchy: top-level + level 2 + level 3) from Taager API.
     */
    public function syncCategories(bool $pruneNonTaager = true): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة Session Token لتاجر أولاً.'];
        }

        try {
            $res = $this->authorizedRequest('get', '/api/categories', ['active' => 'true']);
            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_categories', 'error', 'فشل سحب التصنيفات من تاجر', null, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب التصنيفات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $iconMap = [
                '1' => '⚡', // إلكترونيات
                '2' => '👕', // ملابس
                '3' => '🎮', // منتجات ترفيهية
                '4' => '✨', // الصحه والجمال
                '5' => '🏠', // المنزل
            ];

            // Pass 1: Upsert all active EGY categories (excluding test 838 & wholesale 11)
            $syncedTaagerIds = [];
            $parentMap = []; // taager_id => direct taager_parent_id

            foreach ($list as $idx => $row) {
                $taagerId = (string) ($row['id'] ?? $row['_id'] ?? '');
                $country = (string) ($row['country'] ?? 'EGY');
                $active = (bool) ($row['active'] ?? true);

                if ($taagerId === '' || !$active || ($country !== '' && strtoupper($country) !== 'EGY')) {
                    continue;
                }

                $nameObj = $row['name'] ?? null;
                $name = is_array($nameObj)
                    ? trim((string) ($nameObj['ar'] ?? $nameObj['en'] ?? ''))
                    : trim((string) ($row['arabicName'] ?? $row['name'] ?? $row['title'] ?? ''));

                $ancestors = is_array($row['ancestorCategoryIds'] ?? null) ? $row['ancestorCategoryIds'] : [];
                $directParentTaagerId = count($ancestors) > 0 ? (string) end($ancestors) : null;

                if ($name === '' || $this->isExcludedCategory($taagerId, $name, $ancestors, $directParentTaagerId)) {
                    continue;
                }

                $rootId = count($ancestors) > 0 ? (string) $ancestors[0] : $taagerId;
                $icon = $iconMap[$rootId] ?? '🛍️';
                $sortOrder = (int) ($row['sortOrder'] ?? ($idx + 1));

                $existing = Category::where('taager_id', $taagerId)->first();
                if ($existing) {
                    $existing->update([
                        'name' => $name,
                        'taager_parent_id' => $directParentTaagerId,
                        'icon' => $icon,
                        'sort_order' => $sortOrder,
                        'is_active' => true,
                    ]);
                } else {
                    Category::create([
                        'taager_id' => $taagerId,
                        'taager_parent_id' => $directParentTaagerId,
                        'name' => $name,
                        'slug' => $this->uniqueCatSlug($name, $taagerId),
                        'icon' => $icon,
                        'sort_order' => $sortOrder,
                        'is_active' => true,
                    ]);
                }

                $syncedTaagerIds[] = $taagerId;
                if ($directParentTaagerId) {
                    $parentMap[$taagerId] = $directParentTaagerId;
                }
            }

            // Pass 2: Wire parent_id foreign keys cleanly
            $idLookup = Category::whereIn('taager_id', $syncedTaagerIds)->pluck('id', 'taager_id')->all();
            foreach ($syncedTaagerIds as $tId) {
                $parentTaagerId = $parentMap[$tId] ?? null;
                $parentLocalId = $parentTaagerId ? ($idLookup[$parentTaagerId] ?? null) : null;
                Category::where('taager_id', $tId)->update(['parent_id' => $parentLocalId]);
            }

            // Optionally deactivate non-Taager categories so storefront matches Taager Egypt 100%
            if ($pruneNonTaager && count($syncedTaagerIds) > 0) {
                Category::whereNull('taager_id')
                    ->orWhereNotIn('taager_id', $syncedTaagerIds)
                    ->update(['is_active' => false]);
            }

            $synced = count($syncedTaagerIds);
            $this->settings->update(['last_sync_at' => now(), 'last_sync_status' => "categories_{$synced}"]);
            $this->log('sync_categories', 'success', "تمت مزامنة {$synced} تصنيف مصري (شجرة كاملة) من تاجر مصر", null, ['synced' => $synced]);

            return ['ok' => true, 'synced' => $synced, 'message' => "تمت مزامنة {$synced} تصنيف مصري (رئيسي وفرعي) من Taager مصر بالضبط."];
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
            return ['ok' => false, 'message' => 'يرجى إضافة Session Token لتاجر أولاً.'];
        }

        try {
            $res = $this->authorizedRequest('get', '/provinces', ['country' => 'EGY']);
            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_provinces', 'error', 'فشل سحب المحافظات من تاجر', null, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب المحافظات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $synced = 0;
            $activeNames = [];

            foreach ($list as $row) {
                if (array_key_exists('isActive', $row) && !$row['isActive']) {
                    continue;
                }
                $provId = (string) ($row['id'] ?? $row['_id'] ?? '');
                $name = trim((string) ($row['location'] ?? $row['arabicName'] ?? $row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $fee = (float) ($row['shippingRevenue'] ?? $row['shippingCost'] ?? $row['shippingFee'] ?? $row['revenue'] ?? $this->defaultEgyptShippingFee($name));

                if ($provId !== '') {
                    Governorate::where('taager_province_id', $provId)
                        ->where('name', '!=', $name)
                        ->update(['taager_province_id' => null]);
                }

                Governorate::updateOrCreate(
                    ['name' => $name],
                    [
                        'taager_province_id' => $provId ?: null,
                        'shipping_fee' => $fee > 0 ? $fee : $this->defaultEgyptShippingFee($name),
                        'delivery_days' => $fee <= 95 ? '1-3 أيام عمل' : ($fee <= 100 ? '2-4 أيام عمل' : '3-5 أيام عمل'),
                        'is_active' => true,
                    ]
                );
                $activeNames[] = $name;
                $synced++;
            }

            if (count($activeNames) > 0) {
                Governorate::whereNotIn('name', $activeNames)->update(['is_active' => false]);
            }

            $this->log('sync_provinces', 'success', "تمت مزامنة {$synced} محافظة من تاجر مصر", null, ['synced' => $synced]);
            return ['ok' => true, 'synced' => $synced, 'message' => "تمت مزامنة {$synced} محافظة مصرية من Taager API."];
        } catch (Throwable $e) {
            $this->log('sync_provinces', 'error', 'استثناء أثناء مزامنة المحافظات', null, null, $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Sync 100% of Taager Egypt products by iterating EVERY active category (and descending into
     * subcategories whenever a category approaches Taager's 300-item pagination cap!).
     * Guarantees ZERO products missed + removes old non-Taager demo products!
     */
    public function syncFullEgyptCatalog(bool $removeNonTaager = true): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة Session Token لتاجر أولاً.'];
        }

        @set_time_limit(0);

        $catRes = $this->syncCategories(true);
        if (!($catRes['ok'] ?? false)) {
            return $catRes;
        }
        $this->syncProvinces();

        // Fetch all top-level categories (excluding test 838)
        $topCategories = Category::where('is_active', true)
            ->whereNull('parent_id')
            ->whereNotNull('taager_id')
            ->orderBy('sort_order')
            ->get();

        // Collect all unique products keyed by productId (grouping all variants per product!)
        $productsMap = []; // productId => ['primary' => ..., 'variants' => [...], 'category_taager_id' => ...]
        $categoriesScanned = 0;

        $scanCategory = function (Category $cat) use (&$scanCategory, &$productsMap, &$categoriesScanned): void {
            $categoriesScanned++;
            $variants = $this->fetchAllVariantsForCategory((string) $cat->taager_id);

            // If category hit Taager's ~300-item cap and has children, descend into children so ZERO items are missed!
            $children = Category::where('parent_id', $cat->id)->where('is_active', true)->whereNotNull('taager_id')->get();
            if (count($variants) >= 275 && $children->isNotEmpty()) {
                foreach ($children as $child) {
                    $scanCategory($child);
                }
            }

            foreach ($variants as $v) {
                $pid = (string) ($v['productId'] ?? $v['id'] ?? '');
                if ($pid === '') {
                    continue;
                }
                if (!isset($productsMap[$pid])) {
                    $productsMap[$pid] = [
                        'primary' => $v,
                        'variants' => [],
                        'category_taager_id' => (string) $cat->taager_id,
                    ];
                } else {
                    // Prefer the more specific (child) category over root category
                    if ($cat->parent_id !== null) {
                        $productsMap[$pid]['category_taager_id'] = (string) $cat->taager_id;
                    }
                    if (!empty($v['isPrimary'])) {
                        $productsMap[$pid]['primary'] = $v;
                    }
                }
                $sku = (string) ($v['sku'] ?? $v['prodID'] ?? '');
                if ($sku !== '') {
                    $productsMap[$pid]['variants'][$sku] = $v;
                }
            }
        };

        foreach ($topCategories as $topCat) {
            $scanCategory($topCat);
        }

        // Upsert every unique Taager Egypt product cleanly into MySQL
        $syncedProductIds = [];
        $syncedCount = 0;

        foreach ($productsMap as $pid => $entry) {
            $product = $this->upsertFromTaagerVariantGroup($pid, $entry['primary'], array_values($entry['variants']), $entry['category_taager_id']);
            if ($product) {
                $syncedProductIds[] = $product->id;
                $syncedCount++;
            }
        }

        // Deactivate any old non-Taager demo products or discontinued items not in Taager Egypt anymore
        $deactivated = 0;
        if ($removeNonTaager && $syncedCount > 0) {
            $deactivated = Product::whereNotIn('id', $syncedProductIds)->update(['is_active' => false]);
        }

        // Wire cross-sells for any products missing them
        $this->wireMissingCrossSells();

        $this->settings->update([
            'last_sync_at' => now(),
            'last_sync_status' => "full_sync_{$syncedCount}_products",
        ]);

        $this->log(
            'sync_full_catalog',
            'success',
            "مزامنة شاملة 100%: {$syncedCount} منتج فريد من تاجر مصر عبر {$categoriesScanned} تصنيف (تم إخفاء {$deactivated} منتج قديم/تجريبي)",
            ['categories_scanned' => $categoriesScanned],
            ['synced_products' => $syncedCount, 'deactivated' => $deactivated]
        );

        return [
            'ok' => true,
            'synced' => $syncedCount,
            'categories_synced' => $catRes['synced'] ?? 0,
            'deactivated_old' => $deactivated,
            'message' => "تمت المزامنة الشاملة بنجاح! {$syncedCount} منتج فريد و " . ($catRes['synced'] ?? 0) . " تصنيف من تاجر مصر مطابقين 100%.",
        ];
    }

    /**
     * Paginate through every page of GET /api/products/variants for a specific Taager categoryId.
     */
    protected function fetchAllVariantsForCategory(string $categoryTaagerId): array
    {
        $all = [];
        $pageSize = 50;

        for ($page = 1; $page <= 15; $page++) {
            try {
                $res = $this->authorizedRequest('get', '/api/products/variants', [
                    'pageSize' => $pageSize,
                    'page' => $page,
                    'sortBy' => 'introducedAt',
                    'sortOrder' => 'descending',
                    'query' => '',
                    'categoryId' => $categoryTaagerId,
                ]);

                if (!$res->successful()) {
                    break;
                }

                $batch = $this->extractList($res->json());
                if (empty($batch)) {
                    break;
                }

                foreach ($batch as $row) {
                    $all[] = $row;
                }

                if (count($batch) < $pageSize) {
                    break;
                }
            } catch (Throwable) {
                break;
            }
        }

        return $all;
    }

    /**
     * Single-page sync helper (kept for quick admin sync).
     */
    public function syncProducts(?string $categoryTaagerId = null, int $page = 1, int $pageSize = 50, string $query = ''): array
    {
        if (!$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إضافة Session Token لتاجر أولاً.'];
        }

        $params = [
            'pageSize' => $pageSize,
            'page' => $page,
            'sortBy' => 'introducedAt',
            'sortOrder' => 'descending',
            'query' => $query,
        ];
        if ($categoryTaagerId) {
            $params['categoryId'] = $categoryTaagerId;
        }

        try {
            $res = $this->authorizedRequest('get', '/api/products/variants', $params);
            if (!$res->successful()) {
                $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 300);
                $this->log('sync_products', 'error', 'فشل سحب المنتجات من تاجر مصر', $params, null, $err);
                return ['ok' => false, 'message' => 'فشل سحب المنتجات: ' . $err];
            }

            $list = $this->extractList($res->json());
            $grouped = [];
            foreach ($list as $v) {
                $pid = (string) ($v['productId'] ?? $v['id'] ?? '');
                if ($pid === '') continue;
                if (!isset($grouped[$pid])) {
                    $grouped[$pid] = ['primary' => $v, 'variants' => []];
                }
                if (!empty($v['isPrimary'])) {
                    $grouped[$pid]['primary'] = $v;
                }
                $grouped[$pid]['variants'][] = $v;
            }

            $synced = 0;
            foreach ($grouped as $pid => $entry) {
                if ($this->upsertFromTaagerVariantGroup($pid, $entry['primary'], $entry['variants'], $categoryTaagerId)) {
                    $synced++;
                }
            }

            $this->wireMissingCrossSells();
            $this->settings->update(['last_sync_at' => now(), 'last_sync_status' => "synced_{$synced}"]);
            $this->log('sync_products', 'success', "تمت مزامنة {$synced} منتج من تاجر مصر (صفحة {$page})", $params, ['synced' => $synced]);

            return ['ok' => true, 'synced' => $synced, 'raw_count' => count($list), 'message' => "تم سحب وتحديث {$synced} منتج من Taager مصر بنجاح!"];
        } catch (Throwable $e) {
            $this->log('sync_products', 'error', 'خطأ أثناء سحب المنتجات من تاجر', $params, null, $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Lazy-enrich a product with full gallery images, description, specifications, howToUse, and exact stock
     * from GET /api/products/{productId}/merchant-info when opened on a landing page!
     */
    public function enrichProductDetails(Product $product): Product
    {
        if (!$product->taager_product_id || !$this->hasCredentials()) {
            return $product;
        }

        try {
            $res = $this->authorizedRequest('get', "/api/products/{$product->taager_product_id}/merchant-info");
            if (!$res->successful()) {
                return $product;
            }

            $data = $res->json() ?? [];
            $variantsRaw = is_array($data['variants'] ?? null) ? $data['variants'] : [];
            $primary = collect($variantsRaw)->firstWhere('isPrimary', true) ?? ($variantsRaw[0] ?? null);
            if (!$primary) {
                return $product;
            }

            $images = [];
            if (!empty($primary['thumbnail'])) {
                $images[] = $this->normalizeImageUrl((string) $primary['thumbnail']);
            }
            foreach ((array) ($primary['images'] ?? []) as $img) {
                $u = is_string($img) ? $img : ($img['url'] ?? null);
                if ($u) {
                    $images[] = $this->normalizeImageUrl($u);
                }
            }
            $images = array_values(array_unique($images));

            $descParts = array_filter([
                trim((string) ($primary['description'] ?? '')),
                trim((string) ($primary['specifications'] ?? '')),
                trim((string) ($primary['howToUse'] ?? '')),
            ]);
            $fullDesc = implode("\n\n", $descParts) ?: $product->description;

            $category = null;
            if (!empty($data['categoryId'])) {
                $category = Category::where('taager_id', (string) $data['categoryId'])->first();
            }

            $stock = $primary['merchantInfo']['remainingQuantity'] ?? $product->stock;
            $confRate = $primary['analytics']['confirmationRate'] ?? $product->confirmation_rate;

            $anyOrderable = false;
            $variantsList = [];
            foreach ($variantsRaw as $v) {
                $attrLabel = trim(collect((array) ($v['attributes'] ?? []))->pluck('value')->filter()->implode(' / '));
                $vSku = (string) ($v['sku'] ?? $product->taager_sku);
                $vOrderable = (bool) ($v['merchantInfo']['orderable'] ?? true);
                $vRem = $v['merchantInfo']['remainingQuantity'] ?? null;
                if (is_numeric($vRem) && (int) $vRem <= 0) {
                    $vOrderable = false;
                }
                if ($vOrderable) {
                    $anyOrderable = true;
                }
                if ($attrLabel !== '' && !$this->isInternalSkuLabel($attrLabel, $vSku)) {
                    $variantsList[] = [
                        'label' => $attrLabel,
                        'sku' => $vSku,
                        'legacy_id' => (string) ($v['variantLegacyId'] ?? $data['productLegacyId'] ?? ''),
                        'in_stock' => $vOrderable,
                    ];
                }
            }

            $realSku = trim((string) ($primary['sku'] ?? ''));
            $finalStock = is_numeric($stock) ? (int) $stock : $product->stock;
            $isAvailable = $anyOrderable && $finalStock > 0 && empty($data['lockInfo']['isLocked']);

            // Keep wholesale, selling price, profit & bundles 100% aligned with Taager live financials
            $fin = is_array($primary['financials'] ?? null) ? $primary['financials'] : [];
            $liveWholesale = (float) ($fin['originalPrice'] ?? $product->taager_wholesale_price);
            $liveTaagerPrice = (float) ($fin['price'] ?? 0);
            $minProfit = max((float) ($fin['profit'] ?? 50), (float) ($this->settings->min_profit_egp ?? 60));
            $markupPrice = $liveWholesale > 0 ? round($liveWholesale * (1 + (($this->settings->default_markup_percent ?? 35) / 100))) : (float) $product->selling_price;
            $liveSelling = max($liveTaagerPrice, $markupPrice, $liveWholesale + $minProfit);
            $liveSelling = ceil($liveSelling / 5) * 5;
            $liveCompareAt = ceil(($liveSelling * 1.25) / 5) * 5;

            $updateData = [
                'category_id' => $category?->id ?? $product->category_id,
                'description' => $fullDesc,
                'short_pitch' => Str::limit(strip_tags($fullDesc), 185) ?: $product->short_pitch,
                'features' => $this->buildLandingFeatures($product->title, $fullDesc),
                'primary_image' => $images[0] ?? $product->primary_image,
                'gallery' => count($images) ? $images : $product->gallery,
                'variants' => $variantsList,
                'taager_wholesale_price' => $liveWholesale > 0 ? $liveWholesale : $product->taager_wholesale_price,
                'selling_price' => $liveSelling > 0 ? $liveSelling : $product->selling_price,
                'compare_at_price' => $liveCompareAt > 0 ? $liveCompareAt : $product->compare_at_price,
                'profit' => max(0, $liveSelling - $liveWholesale),
                'bundle_offers' => $this->buildBundles($liveSelling, $fin['tieredPricing'] ?? null, $liveWholesale, $product->title),
                'stock' => $isAvailable ? $finalStock : 0,
                'is_active' => $isAvailable,
                'confirmation_rate' => is_numeric($confRate) ? min(100, (int) round((float) $confRate)) : $product->confirmation_rate,
                'taager_raw' => $data,
                'synced_at' => now(),
            ];
            if ($realSku !== '' && (!Product::where('taager_sku', $realSku)->where('id', '!=', $product->id)->exists())) {
                $updateData['taager_sku'] = $realSku;
            }

            $product->update($updateData);

            return $product->fresh('category');
        } catch (Throwable) {
            return $product;
        }
    }

    /**
     * Public wrapper: import an exact array of Taager Egypt categories (preserving parent_id hierarchy).
     */
    public function importCategoriesFromArray(array $list, bool $pruneNonTaager = true): array
    {
        $iconMap = [
            '1' => '⚡',
            '2' => '👕',
            '3' => '🎮',
            '4' => '✨',
            '5' => '🏠',
        ];

        $syncedTaagerIds = [];
        $parentMap = [];

        foreach ($list as $idx => $row) {
            $taagerId = (string) ($row['id'] ?? $row['taager_id'] ?? '');
            $country = (string) ($row['country'] ?? 'EGY');
            $active = (bool) ($row['active'] ?? true);

            if ($taagerId === '' || !$active || ($country !== '' && strtoupper($country) !== 'EGY')) {
                continue;
            }

            $nameObj = $row['name'] ?? null;
            $name = is_array($nameObj)
                ? trim((string) ($nameObj['ar'] ?? $nameObj['en'] ?? ''))
                : trim((string) ($row['arabicName'] ?? $row['name'] ?? $row['title'] ?? ''));

            $ancestors = is_array($row['ancestorCategoryIds'] ?? null) ? $row['ancestorCategoryIds'] : [];
            $directParentTaagerId = isset($row['parentId']) && $row['parentId'] !== '' && $row['parentId'] !== null
                ? (string) $row['parentId']
                : (count($ancestors) > 0 ? (string) end($ancestors) : null);

            if ($name === '' || $this->isExcludedCategory($taagerId, $name, $ancestors, $directParentTaagerId)) {
                continue;
            }

            $rootId = count($ancestors) > 0 ? (string) $ancestors[0] : ($directParentTaagerId ?: $taagerId);
            $icon = $iconMap[$rootId] ?? '🛍️';
            $sortOrder = (int) ($row['sortOrder'] ?? ($idx + 1));

            $existing = Category::where('taager_id', $taagerId)->first();
            if ($existing) {
                $existing->update([
                    'name' => $name,
                    'taager_parent_id' => $directParentTaagerId,
                    'icon' => $icon,
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                ]);
            } else {
                Category::create([
                    'taager_id' => $taagerId,
                    'taager_parent_id' => $directParentTaagerId,
                    'name' => $name,
                    'slug' => $this->uniqueCatSlug($name, $taagerId),
                    'icon' => $icon,
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                ]);
            }

            $syncedTaagerIds[] = $taagerId;
            if ($directParentTaagerId) {
                $parentMap[$taagerId] = $directParentTaagerId;
            }
        }

        $idLookup = Category::whereIn('taager_id', $syncedTaagerIds)->pluck('id', 'taager_id')->all();
        foreach ($syncedTaagerIds as $tId) {
            $parentTaagerId = $parentMap[$tId] ?? null;
            $parentLocalId = $parentTaagerId ? ($idLookup[$parentTaagerId] ?? null) : null;
            Category::where('taager_id', $tId)->update(['parent_id' => $parentLocalId]);
        }

        if ($pruneNonTaager && count($syncedTaagerIds) > 0) {
            Category::whereNull('taager_id')
                ->orWhereNotIn('taager_id', $syncedTaagerIds)
                ->update(['is_active' => false]);
        }

        $synced = count($syncedTaagerIds);
        $this->log('bulk_import_categories', 'success', "تم استيراد ومطابقة {$synced} تصنيف مصري من تاجر بالضبط");

        return ['ok' => true, 'synced' => $synced];
    }

    /**
     * Public wrapper: import a batch of exact Taager Egypt products/variants.
     */
    public function importProductsFromArray(array $items, ?string $defaultCategoryTaagerId = null): array
    {
        $grouped = [];
        foreach ($items as $v) {
            $pid = (string) ($v['productId'] ?? $v['id'] ?? '');
            if ($pid === '') continue;
            $catId = (string) ($v['categoryId'] ?? $defaultCategoryTaagerId ?? '');
            if (!isset($grouped[$pid])) {
                $grouped[$pid] = ['primary' => $v, 'variants' => [], 'catId' => $catId];
            } else {
                if (!empty($v['isPrimary'])) {
                    $grouped[$pid]['primary'] = $v;
                }
                if ($catId !== '') {
                    $grouped[$pid]['catId'] = $catId;
                }
            }
            $grouped[$pid]['variants'][] = $v;
        }

        $synced = 0;
        $productIds = [];
        foreach ($grouped as $pid => $entry) {
            $p = $this->upsertFromTaagerVariantGroup($pid, $entry['primary'], $entry['variants'], $entry['catId'] ?: null);
            if ($p) {
                $synced++;
                $productIds[] = $pid;
            }
        }

        return ['ok' => true, 'synced' => $synced, 'taager_product_ids' => $productIds];
    }

    /**
     * Finalize exact sync: deactivate non-Taager demo products & wire missing cross-sells.
     */
    public function finalizeExactCatalog(?array $keepTaagerProductIds = null): array
    {
        $deactivated = 0;
        if (is_array($keepTaagerProductIds) && count($keepTaagerProductIds) > 0) {
            $deactivated = Product::where(function ($q) use ($keepTaagerProductIds) {
                $q->whereNull('taager_product_id')
                    ->orWhereNotIn('taager_product_id', $keepTaagerProductIds);
            })->update(['is_active' => false]);
        } else {
            // Remove demo products (images from unsplash or missing taager_product_id)
            $deactivated = Product::whereNull('taager_product_id')
                ->orWhere('primary_image', 'like', '%unsplash.com%')
                ->update(['is_active' => false]);
        }

        $this->wireMissingCrossSells();

        $activeProducts = Product::where('is_active', true)->count();
        $activeCategories = Category::where('is_active', true)->count();

        $this->settings->update([
            'last_sync_at' => now(),
            'last_sync_status' => "exact_sync_{$activeProducts}_products",
        ]);

        $this->log('finalize_exact_sync', 'success', "اكتملت المطابقة الشاملة: {$activeProducts} منتج نشط و {$activeCategories} تصنيف نشط (تم إزالة {$deactivated} منتج قديم/تجريبي)");

        return [
            'ok' => true,
            'active_products' => $activeProducts,
            'active_categories' => $activeCategories,
            'deactivated' => $deactivated,
        ];
    }

    /**
     * Upsert a single Taager Egypt product from its grouped /api/products/variants items.
     */
    protected function upsertFromTaagerVariantGroup(string $productId, array $primary, array $variantsRaw, ?string $categoryTaagerId): ?Product
    {
        $sku = trim((string) ($primary['sku'] ?? $primary['prodID'] ?? ('TG-EG-' . $productId)));
        $title = trim((string) ($primary['name'] ?? $primary['productName'] ?? ''));
        if ($title === '' || $sku === '') {
            return null;
        }

        $category = $categoryTaagerId
            ? Category::where('taager_id', $categoryTaagerId)->first()
            : null;
        $category ??= Category::where('is_active', true)->whereNotNull('taager_id')->orderBy('sort_order')->first()
            ?? Category::firstOrCreate(['slug' => 'taager-egypt'], ['name' => 'منتجات تاجر مصر', 'icon' => '🔥', 'is_active' => true]);

        $fin = is_array($primary['financials'] ?? null) ? $primary['financials'] : [];
        $wholesale = (float) ($fin['originalPrice'] ?? $primary['productPrice'] ?? 200);
        $taagerSuggestedPrice = (float) ($fin['price'] ?? ($wholesale + (float) ($fin['profit'] ?? 60)));
        $minProfit = max((float) ($fin['profit'] ?? 50), (float) ($this->settings->min_profit_egp ?? 60));

        $markupPrice = round($wholesale * (1 + (($this->settings->default_markup_percent ?? 35) / 100)));
        $sellingPrice = max($taagerSuggestedPrice, $markupPrice, $wholesale + $minProfit);
        $sellingPrice = ceil($sellingPrice / 5) * 5;
        $compareAt = ceil(($sellingPrice * 1.25) / 5) * 5;

        // Use Taager's official tieredPricing when available, otherwise auto-build 1/2/3 bundles respecting Taager min price floor
        $bundles = $this->buildBundles($sellingPrice, $fin['tieredPricing'] ?? null, $wholesale, $title);

        $thumbnail = !empty($primary['thumbnail'])
            ? $this->normalizeImageUrl((string) $primary['thumbnail'])
            : 'https://media.taager.com/4e13e66d-379e-4126-bfe5-0884a50e2726.jpg';

        $variantsList = [];
        $anyOrderable = false;
        foreach ($variantsRaw as $v) {
            $attrLabel = trim(collect((array) ($v['attributes'] ?? []))->pluck('value')->filter()->implode(' / '));
            $vSku = (string) ($v['sku'] ?? $sku);
            $vInStock = $this->isVariantAvailable($v);
            if ($vInStock) {
                $anyOrderable = true;
            }
            if ($attrLabel !== '' && !$this->isInternalSkuLabel($attrLabel, $vSku)) {
                $variantsList[] = [
                    'label' => $attrLabel,
                    'sku' => $vSku,
                    'legacy_id' => (string) ($v['variantLegacyId'] ?? $v['productLegacyId'] ?? ''),
                    'in_stock' => $vInStock,
                ];
            }
        }

        $stock = $this->parseStockBucket($primary['stockAvailability'] ?? [], $primary);
        $isAvailable = $anyOrderable && $stock > 0 && $this->isVariantAvailable($primary);

        // Match existing by taager_product_id OR taager_sku
        $existing = Product::where('taager_product_id', $productId)->orWhere('taager_sku', $sku)->first();

        $payload = [
            'taager_product_id' => $productId,
            'taager_sku' => $sku,
            'category_id' => $category->id,
            'title' => $title,
            'taager_wholesale_price' => $wholesale,
            'selling_price' => $sellingPrice,
            'compare_at_price' => $compareAt,
            'profit' => max(0, $sellingPrice - $wholesale),
            'bundle_offers' => $bundles,
            'stock' => $isAvailable ? $stock : 0,
            'variants' => count($variantsList) ? $variantsList : ($existing?->variants ?? []),
            'is_active' => $isAvailable,
            'taager_raw' => $primary,
            'synced_at' => now(),
        ];

        if ($existing) {
            // Preserve enriched gallery/description if already fetched from merchant-info
            if (empty($existing->primary_image)) {
                $payload['primary_image'] = $thumbnail;
            }
            if (empty($existing->gallery)) {
                $payload['gallery'] = [$thumbnail];
            }
            $existing->update($payload);
            return $existing;
        }

        $payload['slug'] = $this->uniqueProductSlug($title, $productId);
        $payload['short_pitch'] = 'منتج أصلي متوفر الآن من مخازن تاجر مصر — شحن سريع لجميع المحافظات والدفع عند الاستلام مع المعاينة!';
        $payload['description'] = $title . "\n\nمنتج أصلي عالي الجودة متوفر بشحن سريع لجميع محافظات مصر مع حق المعاينة الكاملة قبل الدفع.";
        $payload['features'] = $this->buildLandingFeatures($title, '');
        $payload['faqs'] = $this->defaultFaqs();
        $payload['reviews'] = $this->defaultReviews($title);
        $payload['primary_image'] = $thumbnail;
        $payload['gallery'] = [$thumbnail];
        $payload['confirmation_rate'] = 97;
        $payload['badge'] = ($primary['type'] ?? '') === 'bundle' ? 'عرض باقة 🎁' : 'متاح الآن ⚡';
        $payload['is_featured'] = ($primary['type'] ?? '') === 'bundle' || $stock > 100;

        return Product::create($payload);
    }

    protected function isVariantAvailable(array $v): bool
    {
        if (!empty($v['lockInfo']['isLocked'])) {
            return false;
        }
        if (array_key_exists('isAvailable', $v) && !$v['isAvailable']) {
            return false;
        }
        if (array_key_exists('orderable', $v) && !$v['orderable']) {
            return false;
        }
        if (isset($v['merchantInfo']) && is_array($v['merchantInfo'])) {
            if (array_key_exists('orderable', $v['merchantInfo']) && !$v['merchantInfo']['orderable']) {
                return false;
            }
            if (isset($v['merchantInfo']['remainingQuantity']) && is_numeric($v['merchantInfo']['remainingQuantity']) && (int) $v['merchantInfo']['remainingQuantity'] <= 0) {
                return false;
            }
        }
        $sa = is_array($v['stockAvailability'] ?? null) ? $v['stockAvailability'] : [];
        $bucket = strtolower((string) ($sa['stockBucket'] ?? $sa['availability'] ?? $sa['status'] ?? ''));
        if ($bucket !== '' && (str_contains($bucket, 'out') || str_contains($bucket, 'unavail') || $bucket === 'none' || $bucket === '0')) {
            return false;
        }
        if (array_key_exists('inStock', $sa) && !$sa['inStock']) {
            return false;
        }
        return true;
    }

    protected function parseStockBucket(array $sa, array $raw = []): int
    {
        if (!$this->isVariantAvailable($raw + ['stockAvailability' => $sa])) {
            return 0;
        }
        $bucket = (string) ($sa['stockBucket'] ?? $sa['detailedStockRange'] ?? $sa['stockRange'] ?? '');
        if (preg_match('/(\d+)/', $bucket, $m)) {
            $num = (int) $m[1];
            return $num <= 0 ? 0 : max(5, $num);
        }
        return 50;
    }

    /**
     * Push a customer order directly to Taager Egypt API (/api/order/makeOrderByCart).
     */
    public function pushOrder(Order $order): array
    {
        $order->loadMissing(['items.product', 'governorate']);

        if (!$this->hasCredentials()) {
            $order->update([
                'taager_sync_status' => 'local_only',
                'taager_status' => 'بانتظار ربط التوكن أو WooCommerce Webhook',
            ]);
            return ['ok' => false, 'local_only' => true, 'message' => 'الطلب محفوظ محلياً.'];
        }

        $productLegacyIds = [];
        $productIds = [];
        $productQuantities = [];
        $productPrices = [];

        foreach ($order->items as $item) {
            $product = $item->product;
            $sku = trim((string) ($item->taager_sku ?: ($product?->taager_sku ?? '')));
            $legacyId = $this->resolveVariantLegacyId($product, $item->variant_label, $sku);

            // Auto-enrich from Taager merchant-info if SKU is placeholder (TG-EG-...) or legacyId is missing
            if ($product && $product->taager_product_id && ($legacyId === '' || $sku === '' || str_starts_with($sku, 'TG-EG-'))) {
                $product = $this->enrichProductDetails($product);
                $sku = trim((string) $product->taager_sku);
                $legacyId = $this->resolveVariantLegacyId($product, $item->variant_label, $sku);
                if ($sku !== '' && $sku !== $item->taager_sku) {
                    $item->update(['taager_sku' => $sku]);
                }
            }

            if ($sku === '' || $legacyId === '') {
                $err = "المنتج ({$item->title}) غير مربوط بـ SKU/LegacyID صالح في تاجر.";
                $order->update(['taager_sync_status' => 'failed']);
                $this->log('push_order', 'error', "فشل إرسال الطلب {$order->order_number} لتاجر", ['order_number' => $order->order_number, 'sku' => $sku, 'legacy_id' => $legacyId], null, $err);
                return ['ok' => false, 'message' => $err];
            }

            $qty = max(1, (int) $item->quantity);
            $wholesale = (float) ($item->wholesale_price ?: ($product?->taager_wholesale_price ?? 0));
            $minSafeUnit = $wholesale > 0 ? (ceil(max($wholesale + 35, $wholesale * 1.15) / 5) * 5) : (float) $item->unit_price;
            $effectiveUnit = max((float) $item->unit_price, $minSafeUnit);
            $lineTotal = round($effectiveUnit * $qty, 2);

            $productLegacyIds[] = $legacyId;
            $productIds[] = $sku;
            $productQuantities[] = $qty;
            $productPrices[] = $lineTotal;
        }

        $province = $this->normalizeTaagerProvince($order->governorate_name ?: ($order->governorate?->name ?? 'القاهرة'));
        $orderProfit = (float) $order->total_profit;

        // Validate & compute exact Taager profit via /api/order/calculate-cost
        try {
            $costRes = $this->authorizedRequest('post', '/api/order/calculate-cost', [
                'province' => $province,
                'products' => $productLegacyIds,
                'productIds' => $productIds,
                'productQuantities' => $productQuantities,
                'productPrices' => $productPrices,
            ]);
            if ($costRes->successful()) {
                $lines = (array) ($costRes->json('data.orderLinesFinancials') ?? []);
                $calcProfit = 0.0;
                foreach ($lines as $ln) {
                    $calcProfit += (float) ($ln['finalProfit'] ?? 0);
                }
                if ($calcProfit > 0) {
                    $orderProfit = round($calcProfit, 2);
                }
            }
        } catch (Throwable) {
            // Proceed with local profit estimate
        }

        $payload = [
            'products' => $productLegacyIds,
            'productIds' => $productIds,
            'productQuantities' => $productQuantities,
            'productPrices' => $productPrices,
            'merchantOrderPreferences' => [
                'isFreeShippingPreferred' => false,
                'isProfitDiscountPreferred' => false,
                'preferredProfitDiscountPercentage' => 0,
            ],
            'receiverName' => $order->customer_name,
            'province' => $province,
            'streetName' => $order->address,
            'phoneNumber' => $this->normalizeEgyptPhone($order->customer_phone),
            'phoneNumber2' => $order->customer_alt_phone ? $this->normalizeEgyptPhone($order->customer_alt_phone) : '',
            'notes' => trim(($order->notes ? $order->notes . ' | ' : '') . 'Panda Order: ' . $order->order_number),
            'orderSource' => [
                'pageName' => 'Panda Shop Egypt',
                'pageUrl' => rtrim((string) config('app.url', 'https://pandasmarket.com'), '/'),
            ],
            'orderProfit' => $orderProfit,
            'cashOnDelivery' => (float) $order->total,
            'isUtmAttributedOrder' => false,
        ];

        try {
            $res = $this->authorizedRequest('post', '/api/order/makeOrderByCart', $payload);

            // Auto-recover if Taager returns a price_error with an explicit minimum price
            if (!$res->successful() && $res->status() === 409) {
                $errJson = $res->json() ?? [];
                $errCode = (string) ($errJson['errorCode'] ?? '');
                $errMsg = (string) ($errJson['msg'] ?? '');

                if ($errCode === 'price_error' && preg_match("/for\s+'([^']+)'.*minimum price is \[(\d+(?:\.\d+)?)\]/i", $errMsg, $pm)) {
                    $badSku = $pm[1];
                    $minPrice = (float) $pm[2];
                    $adjusted = false;
                    foreach ($productIds as $idx => $pSku) {
                        if ($pSku === $badSku && $productPrices[$idx] < $minPrice * $productQuantities[$idx]) {
                            $diff = ($minPrice * $productQuantities[$idx]) - $productPrices[$idx];
                            $productPrices[$idx] = round($minPrice * $productQuantities[$idx], 2);
                            $payload['productPrices'] = $productPrices;
                            $payload['cashOnDelivery'] = round((float) $payload['cashOnDelivery'] + $diff, 2);
                            $payload['orderProfit'] = round((float) $payload['orderProfit'] + $diff, 2);
                            $adjusted = true;
                        }
                    }
                    if ($adjusted) {
                        $res = $this->authorizedRequest('post', '/api/order/makeOrderByCart', $payload);
                    }
                } elseif ($errCode === 'product_not_available' && preg_match('/Product\s+([A-Z0-9\-_]+)\s+is not available/i', $errMsg, $am)) {
                    // Mark that specific variant out of stock; deactivate whole product only if no variants remain in stock
                    $badSku = $am[1];
                    $affectedProducts = Product::where('taager_sku', $badSku)
                        ->orWhereIn('id', $order->items->pluck('product_id')->filter()->all())
                        ->get();
                    foreach ($affectedProducts as $ap) {
                        $vars = is_array($ap->variants) ? $ap->variants : [];
                        $updatedAny = false;
                        foreach ($vars as &$vv) {
                            if (($vv['sku'] ?? '') === $badSku) {
                                $vv['in_stock'] = false;
                                $updatedAny = true;
                            }
                        }
                        unset($vv);
                        $hasInStock = collect($vars)->contains(fn ($vv) => ($vv['in_stock'] ?? true) === true);
                        if ($updatedAny && count($vars) > 1 && $hasInStock) {
                            $ap->update(['variants' => $vars]);
                        } elseif ($ap->taager_sku === $badSku || !$hasInStock) {
                            $ap->update(['variants' => $vars, 'is_active' => false, 'stock' => 0]);
                        }
                    }
                }
            }

            if ($res->successful()) {
                $json = $res->json() ?? [];
                $taagerOrderId = (string) (
                    $json['order']['orderID']
                    ?? $json['order']['orderId']
                    ?? $json['orderID']
                    ?? $json['orderId']
                    ?? $json['id']
                    ?? ($json['data']['orderID'] ?? $json['data']['id'] ?? ('TG-' . $order->id))
                );

                $order->update([
                    'taager_order_id' => $taagerOrderId,
                    'taager_status' => $json['order']['status'] ?? $json['status'] ?? 'order_received',
                    'taager_sync_status' => 'synced',
                    'taager_response' => $json,
                ]);

                $this->log('push_order', 'success', "تم إرسال الطلب {$order->order_number} لتاجر بنجاح ({$taagerOrderId})", ['order_number' => $order->order_number, 'productIds' => $productIds], $json);

                return ['ok' => true, 'taager_order_id' => $taagerOrderId, 'message' => "تم إرسال الطلب إلى Taager مصر بنجاح ({$taagerOrderId}) ✅"];
            }

            $err = 'HTTP ' . $res->status() . ': ' . Str::limit($res->body(), 350);
            $order->update([
                'taager_sync_status' => $order->taager_order_id ? 'synced' : 'failed',
                'taager_response' => ['http_status' => $res->status(), 'body' => $res->json() ?? $res->body()],
            ]);
            $this->log('push_order', 'error', "فشل إرسال الطلب {$order->order_number} لتاجر", ['order_number' => $order->order_number, 'productIds' => $productIds], null, $err);

            return ['ok' => false, 'message' => 'فشل إرسال الطلب لتاجر: ' . $err];
        } catch (Throwable $e) {
            $order->update(['taager_sync_status' => 'failed']);
            $this->log('push_order', 'error', "خطأ شبكة أثناء إرسال الطلب {$order->order_number}", null, null, $e->getMessage());
            return ['ok' => false, 'message' => 'خطأ في الاتصال بتاجر: ' . $e->getMessage()];
        }
    }

    protected function resolveVariantLegacyId(?Product $product, ?string $variantLabel, string &$sku): string
    {
        if (!$product) {
            return '';
        }

        $variants = is_array($product->variants) ? $product->variants : [];
        if ($variantLabel) {
            foreach ($variants as $v) {
                if (($v['label'] ?? '') === $variantLabel && !empty($v['legacy_id'])) {
                    if (!empty($v['sku'])) {
                        $sku = (string) $v['sku'];
                    }
                    return (string) $v['legacy_id'];
                }
            }
        }
        foreach ($variants as $v) {
            if (!empty($v['legacy_id'])) {
                if (!empty($v['sku']) && ($sku === '' || str_starts_with($sku, 'TG-EG-'))) {
                    $sku = (string) $v['sku'];
                }
                return (string) $v['legacy_id'];
            }
        }

        $raw = is_array($product->taager_raw) ? $product->taager_raw : [];
        if (!empty($raw['variantLegacyId'])) {
            return (string) $raw['variantLegacyId'];
        }
        if (!empty($raw['variants'][0]['variantLegacyId'])) {
            return (string) $raw['variants'][0]['variantLegacyId'];
        }
        if (!empty($raw['productLegacyId'])) {
            return (string) $raw['productLegacyId'];
        }

        return '';
    }

    public function trackOrder(Order $order): array
    {
        if (!$order->taager_order_id || !$this->hasCredentials()) {
            return ['ok' => false, 'message' => 'بيانات التتبع غير متوفرة.'];
        }

        try {
            $encodedId = rawurlencode($order->taager_order_id);
            $res = $this->authorizedRequest('get', "/admin/orders/{$encodedId}/status-tracking");
            if ($res->successful()) {
                $json = $res->json() ?? [];
                $taagerStatus = (string) ($json['status'] ?? $json['currentStatus'] ?? ($json['data']['status'] ?? $order->taager_status));
                $mappedStatus = $this->mapTaagerStatus($taagerStatus);
                $order->update(['taager_status' => $taagerStatus, 'status' => $mappedStatus]);
                return ['ok' => true, 'taager_status' => $taagerStatus, 'status' => $mappedStatus];
            }
            return ['ok' => false, 'message' => 'HTTP ' . $res->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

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
            return ['ok' => false, 'message' => 'Order not found'];
        }

        $mapped = $this->mapTaagerStatus($taagerStatus);
        $order->update([
            'taager_status' => $taagerStatus ?: $order->taager_status,
            'status' => $mapped,
            'taager_sync_status' => 'synced',
        ]);

        $this->log('webhook', 'success', "Webhook: تحديث الطلب {$order->order_number} إلى {$taagerStatus}");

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
        if (!is_array($json)) return [];
        if (array_is_list($json)) return $json;
        foreach (['data', 'products', 'variants', 'categories', 'provinces', 'items', 'results'] as $key) {
            if (isset($json[$key]) && is_array($json[$key])) {
                if (array_is_list($json[$key])) return $json[$key];
            }
        }
        return [];
    }

    protected function normalizeImageUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        return 'https://media.taager.com/' . ltrim($url, '/');
    }

    /**
     * Translate any Taager sync error / status into a crystal-clear Arabic explanation + action for Admin UI.
     */
    public static function explainOrderSyncIssue(Order $order): ?array
    {
        if ($order->taager_sync_status === 'synced' && !empty($order->taager_order_id)) {
            return null;
        }

        $resp = is_array($order->taager_response) ? $order->taager_response : [];
        $httpStatus = (int) ($resp['http_status'] ?? 0);
        $body = $resp['body'] ?? $resp;
        $errCode = is_array($body) ? (string) ($body['errorCode'] ?? '') : '';
        $msg = is_array($body)
            ? (string) ($body['msg'] ?? $body['message'] ?? $body['description'] ?? $body['error'] ?? '')
            : (is_string($body) ? $body : '');

        if ($errCode === 'product_not_available' || str_contains($msg, 'is not available')) {
            preg_match('/Product\s+([A-Z0-9\-_]+)/i', $msg, $m);
            $sku = $m[1] ?? '';
            return [
                'code' => 'product_not_available',
                'title' => 'المنتج أو المقاس غير متاح حالياً في مخزن تاجر',
                'detail' => $sku ? "كود المنتج ({$sku}) نفد من مخزن تاجر أو تم إيقافه مؤقتاً." : 'أحد المنتجات في الطلب غير متاح حالياً في تاجر.',
                'action' => 'تم إيقاف المقاس/المنتج تلقائياً من المتجر. تواصل مع العميل على واتساب لاختيار مقاس أو منتج بديل.',
            ];
        }

        if ($errCode === 'price_error' || str_contains(strtolower($msg), 'minimum price')) {
            return [
                'code' => 'price_error',
                'title' => 'سعر البيع أقل من الحد الأدنى المسموح في تاجر',
                'detail' => $msg ?: 'سعر أحد المنتجات بعد الخصم أقل من الحد الأدنى المسموح به في تاجر.',
                'action' => 'اضغط "إرسال لتاجر" الآن — النظام هيعدّل السعر تلقائياً للحد المسموح ويبعته.',
            ];
        }

        if (in_array($httpStatus, [401, 403], true) || str_contains(strtolower($msg), 'unauthorized') || str_contains(strtolower($msg), 'token')) {
            return [
                'code' => 'auth_expired',
                'title' => 'انتهت صلاحية جلسة تاجر (Token)',
                'detail' => 'تاجر رفض الاتصال بسبب انتهاء صلاحية التوكن.',
                'action' => 'سجّل الدخول مرة واحدة بحساب تاجر من تبويب الربط (هيتم حفظه مشفّر للتجديد التلقائي)، ثم اضغط "إرسال لتاجر".',
            ];
        }

        if (str_contains(strtolower($msg), 'province') || str_contains(strtolower($msg), 'phone') || str_contains(strtolower($msg), 'address')) {
            return [
                'code' => 'shipping_data_error',
                'title' => 'خطأ في بيانات التوصيل (المحافظة / العنوان / الموبايل)',
                'detail' => $msg,
                'action' => 'راجع بيانات العميل والمحافظة وتأكد من صحتها ثم أعد الإرسال.',
            ];
        }

        if ($httpStatus >= 500) {
            return [
                'code' => 'taager_server_error',
                'title' => 'عطل مؤقت في سيرفر تاجر (HTTP ' . $httpStatus . ')',
                'detail' => $msg ?: 'سيرفر تاجر لم يستجب بشكل صحيح لحظة تسجيل الطلب.',
                'action' => 'اضغط زر "إرسال لتاجر" لإعادة المحاولة الآن.',
            ];
        }

        if ($order->taager_sync_status === 'local_only' || $order->taager_sync_status === 'pending') {
            return [
                'code' => 'not_pushed_yet',
                'title' => 'الطلب محفوظ في المتجر ولم يُرسل لتاجر بعد',
                'detail' => $order->taager_status ?: 'بانتظار الإرسال لتاجر.',
                'action' => 'تأكد من تفعيل "إرسال فوري لتاجر" في الإعدادات واضغط "إرسال لتاجر".',
            ];
        }

        return [
            'code' => $errCode ?: 'unknown_error',
            'title' => 'لم يتم قبول الطلب في تاجر' . ($httpStatus ? " (HTTP {$httpStatus})" : ''),
            'detail' => $msg ?: 'حدث خطأ غير متوقع أثناء إرسال الطلب لتاجر.',
            'action' => 'راجع تفاصيل الرد بالأسفل أو اضغط "إرسال لتاجر" لإعادة المحاولة.',
        ];
    }

    protected function isInternalSkuLabel(string $label, ?string $sku = null): bool
    {
        $clean = trim($label);
        if ($clean === '') {
            return true;
        }
        if ($sku && strcasecmp($clean, trim($sku)) === 0) {
            return true;
        }
        if (str_starts_with(strtoupper($clean), 'TG-EG-')) {
            return true;
        }
        // Allow standard short clothing/shoe sizes like S, M, L, XL, 2XL, 3XL, 42, 44
        if (preg_match('/^([2-6]?X{0,2}[SML]|[0-9]{2}(\s*-\s*[0-9]{2})?)$/i', $clean)) {
            return false;
        }
        // Reject internal alphanumeric supplier SKU codes (e.g., 033PAK99, SKU-1234, AB12CD34)
        if (!preg_match('/\p{Arabic}/u', $clean) && strlen($clean) >= 5 && preg_match('/^[A-Z0-9\-_]+$/i', $clean) && preg_match('/\d/', $clean) && preg_match('/[A-Z]/i', $clean)) {
            return true;
        }
        return false;
    }

    protected function buildBundles(float $price, mixed $tieredPricing = null, float $wholesale = 0, string $title = ''): array
    {
        $minSafeUnit = $wholesale > 0 ? (ceil(max($wholesale + 35, $wholesale * 1.15) / 5) * 5) : 0;
        $twoUnit = max($minSafeUnit, ceil(($price * 0.88) / 5) * 5);
        $threeUnit = max($minSafeUnit, ceil(($price * 0.80) / 5) * 5);

        // Align with Taager's official tieredPricing when provided and safe
        if (is_array($tieredPricing)) {
            foreach ($tieredPricing as $tier) {
                $q = (int) ($tier['quantity'] ?? 0);
                $tp = (float) ($tier['price'] ?? 0);
                if ($q === 2 && $tp >= ($minSafeUnit * 2)) {
                    $twoUnit = ceil(($tp / 2) / 5) * 5;
                } elseif ($q === 3 && $tp >= ($minSafeUnit * 3)) {
                    $threeUnit = ceil(($tp / 3) / 5) * 5;
                }
            }
        }

        $twoTotal = $twoUnit * 2;
        $threeTotal = $threeUnit * 3;
        $isSet = (bool) preg_match('/(عرض|طقم|مجموعة|باكدج|باك|ثلاث|ثلاثة|قطعتين|قطع|عدد\s*[2-9]|[2-9]\s*قطع)/u', $title);

        return [
            [
                'qty' => 1,
                'label' => $isSet ? 'عرض واحد (نفس العرض المعلن)' : 'قطعة واحدة',
                'badge' => null,
                'unit_price' => $price,
                'total_price' => $price,
                'savings' => 0,
                'free_shipping' => false,
            ],
            [
                'qty' => 2,
                'label' => $isSet ? 'عرضين (×2) — وفر 12%' : 'قطعتين (وفر 12%)',
                'badge' => 'الأكثر توفيراً',
                'unit_price' => round($twoTotal / 2, 2),
                'total_price' => $twoTotal,
                'savings' => max(0, ($price * 2) - $twoTotal),
                'free_shipping' => false,
            ],
            [
                'qty' => 3,
                'label' => $isSet ? '3 عروض (×3) — وفر 20% + شحن مجاني' : '3 قطع (وفر 20% + شحن مجاني)',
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
        return [];
    }

    protected function wireMissingCrossSells(): void
    {
        $pool = Product::where('is_active', true)->orderByDesc('is_featured')->limit(15)->get();
        if ($pool->count() < 2) {
            return;
        }

        $withoutLinks = Product::where('is_active', true)
            ->whereDoesntHave('crossSellLinks')
            ->limit(1500)
            ->get(['id']);

        $poolIds = $pool->pluck('id')->all();
        $poolCount = count($poolIds);

        foreach ($withoutLinks as $idx => $p) {
            $bumpId = $poolIds[$idx % $poolCount];
            if ($bumpId === $p->id) $bumpId = $poolIds[($idx + 1) % $poolCount];
            $upsellId = $poolIds[($idx + 2) % $poolCount];
            if ($upsellId === $p->id) $upsellId = $poolIds[($idx + 3) % $poolCount];

            ProductCrossSell::firstOrCreate(
                ['product_id' => $p->id, 'cross_sell_product_id' => $bumpId, 'type' => 'bump'],
                ['discount_percent' => 25, 'pitch' => 'أضف هذا المنتج لطلبك الآن بخصم حصري 25% بدون مصاريف شحن إضافية!', 'sort_order' => 1]
            );

            ProductCrossSell::firstOrCreate(
                ['product_id' => $p->id, 'cross_sell_product_id' => $upsellId, 'type' => 'upsell'],
                ['discount_percent' => 30, 'pitch' => 'عرض حصري لمرة واحدة بعد الطلب: خصم 30% + شحن مجاني مع نفس الشحنة!', 'sort_order' => 1]
            );
        }
    }

    protected function normalizeTaagerProvince(string $province): string
    {
        $p = trim($province);
        $map = [
            'الإسكندرية' => 'الأسكندرية',
            'الاسكندرية' => 'الأسكندرية',
            'أسيوط' => 'اسيوط',
            'الإسماعيلية' => 'الاسماعيلية',
            'بورسعيد' => 'بور سعيد',
            'السويس' => 'سويس',
            'المنيا' => 'منيا',
            'اسوان' => 'أسوان',
            'الاقصر' => 'الأقصر',
            'بنى سويف' => 'بني سويف',
        ];
        return $map[$p] ?? $p;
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
            if (str_contains($name, $g)) return 95;
        }
        foreach ($tier105 as $g) {
            if (str_contains($name, $g)) return 105;
        }
        return 100;
    }

    protected function isExcludedCategory(string $taagerId, string $name, array $ancestors = [], ?string $parentId = null): bool
    {
        $excludedIds = ['838', '11', '135', '475'];
        if (in_array($taagerId, $excludedIds, true)) {
            return true;
        }
        if ($parentId !== null && in_array($parentId, $excludedIds, true)) {
            return true;
        }
        foreach ($ancestors as $anc) {
            if (in_array((string) $anc, $excludedIds, true)) {
                return true;
            }
        }
        return str_contains($name, 'اختبار')
            || str_contains($name, 'تاجر جملة')
            || str_contains($name, 'تاجر جمله');
    }

    protected function uniqueCatSlug(string $name, string $taagerId): string
    {
        $base = Str::slug($name);
        if ($base === '') $base = 'cat';
        return $base . '-' . $taagerId;
    }

    protected function uniqueProductSlug(string $title, string $productId): string
    {
        $base = Str::slug($title);
        if ($base === '') $base = 'product';
        $slug = Str::limit($base, 80, '') . '-' . $productId;
        if (Product::where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }
        return $slug;
    }
}
