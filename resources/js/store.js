import { reactive, computed } from 'vue';

function loadCart() {
    try {
        return JSON.parse(localStorage.getItem('panda_cart_v1') || '[]');
    } catch {
        return [];
    }
}

function loadWishlist() {
    try {
        return JSON.parse(localStorage.getItem('panda_wishlist_v1') || '[]');
    } catch {
        return [];
    }
}

const mobileMql = typeof window !== 'undefined' ? window.matchMedia('(max-width: 768px)') : null;
const INFO_PAGES = ['about', 'contact', 'returns', 'shipping', 'privacy', 'faq'];

function initialSearchQuery() {
    if (typeof window === 'undefined') return '';
    return new URLSearchParams(window.location.search).get('q') || '';
}

const initialRoute = typeof window !== 'undefined' ? parseRoute(window.location.pathname) : { name: 'home', params: {} };

export const store = reactive({
    isMobile: mobileMql ? mobileMql.matches : false,
    mobileCategoriesOpen: false,
    mobileSearchOpen: false,
    quickOrderProduct: null,
    wishlist: loadWishlist(),
    route: initialRoute,
    loading: true,
    storeInfo: {
        name: 'باندا | PANDA',
        country: 'مصر',
        currency: 'ج.م',
        free_shipping_threshold: 999,
    },
    categories: [],
    governorates: [],
    featuredProducts: [],
    weeklyPicks: [],
    promoCoupons: [],
    searchQuery: initialSearchQuery(),
    selectedCategory: initialRoute.params?.category || '',
    cart: loadCart(),
    cartOpen: false,
    toasts: [],
    adminToken: localStorage.getItem('panda_admin_token_v1') || '',
    adminUser: null,
});

export function setAdminToken(token, user = null) {
    store.adminToken = token || '';
    store.adminUser = user;
    if (token) {
        localStorage.setItem('panda_admin_token_v1', token);
    } else {
        localStorage.removeItem('panda_admin_token_v1');
    }
}

export function parseRoute(pathname) {
    const clean = pathname.replace(/\/+$/, '') || '/';
    if (clean === '/admin') return { name: 'admin', params: {} };
    if (clean === '/track') return { name: 'track', params: {} };
    const pageSlug = clean.replace(/^\//, '');
    if (INFO_PAGES.includes(pageSlug)) return { name: 'page', params: { page: pageSlug } };
    const catMatch = clean.match(/^\/category\/([^/]+)$/);
    if (catMatch) return { name: 'home', params: { category: decodeURIComponent(catMatch[1]) } };
    const m = clean.match(/^\/p\/([^/]+)$/);
    if (m) return { name: 'product', params: { slug: decodeURIComponent(m[1]) } };
    return { name: 'home', params: {} };
}

export function updatePageMeta({ title, description, path } = {}) {
    if (typeof document === 'undefined') return;
    if (title) {
        document.title = title;
        const ogTitle = document.querySelector('meta[property="og:title"]');
        if (ogTitle) ogTitle.setAttribute('content', title);
        const twTitle = document.querySelector('meta[name="twitter:title"]');
        if (twTitle) twTitle.setAttribute('content', title);
    }
    if (description) {
        let meta = document.querySelector('meta[name="description"]');
        if (!meta) {
            meta = document.createElement('meta');
            meta.setAttribute('name', 'description');
            document.head.appendChild(meta);
        }
        meta.setAttribute('content', description);
        const ogDesc = document.querySelector('meta[property="og:description"]');
        if (ogDesc) ogDesc.setAttribute('content', description);
        const twDesc = document.querySelector('meta[name="twitter:description"]');
        if (twDesc) twDesc.setAttribute('content', description);
    }
    if (path) {
        const absolute = `${window.location.origin}${path}`;
        const canonical = document.querySelector('link[rel="canonical"]');
        if (canonical) canonical.setAttribute('href', absolute);
        const ogUrl = document.querySelector('meta[property="og:url"]');
        if (ogUrl) ogUrl.setAttribute('content', absolute);
        document.querySelectorAll('link[rel="alternate"][hreflang]').forEach((el) => {
            el.setAttribute('href', absolute);
        });
    }
}

export function navigate(path) {
    if (window.location.pathname !== path) {
        window.history.pushState({}, '', path);
    }
    store.route = parseRoute(path);
    if (store.route.name === 'home') {
        store.selectedCategory = store.route.params?.category || '';
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

window.addEventListener('popstate', () => {
    store.route = parseRoute(window.location.pathname);
    if (store.route.name === 'home') {
        store.selectedCategory = store.route.params?.category || '';
    }
});

if (mobileMql) {
    mobileMql.addEventListener('change', (e) => {
        store.isMobile = e.matches;
    });
}

export function toggleWishlist(productId) {
    const idx = store.wishlist.indexOf(productId);
    if (idx === -1) {
        store.wishlist.push(productId);
        notify('تمت الإضافة للمفضلة ❤️', 'success');
    } else {
        store.wishlist.splice(idx, 1);
    }
    localStorage.setItem('panda_wishlist_v1', JSON.stringify(store.wishlist));
}

export function notify(message, type = 'info') {
    const id = Date.now() + Math.random();
    store.toasts.push({ id, message, type });
    setTimeout(() => {
        const idx = store.toasts.findIndex(t => t.id === id);
        if (idx !== -1) store.toasts.splice(idx, 1);
    }, 3600);
}

function persistCart() {
    localStorage.setItem('panda_cart_v1', JSON.stringify(store.cart));
}

export function addToCart(product, qty = 1, variantLabel = null, overridePrice = null, discountPercent = 0) {
    const price = overridePrice ?? Number(product.selling_price || product.offer_price || 0);
    const existing = store.cart.find(
        i => i.product_id === product.id && (i.variant_label || '') === (variantLabel || '')
    );
    if (existing) {
        existing.quantity += qty;
    } else {
        store.cart.push({
            product_id: product.id,
            slug: product.slug,
            title: product.title,
            primary_image: product.primary_image,
            variant_label: variantLabel,
            unit_price: price,
            quantity: qty,
            discount_percent: discountPercent,
        });
    }
    persistCart();
    notify('تمت الإضافة إلى السلة بنجاح 🛒', 'success');
}

export function updateCartQty(index, delta) {
    const item = store.cart[index];
    if (!item) return;
    item.quantity += delta;
    if (item.quantity <= 0) {
        store.cart.splice(index, 1);
    }
    persistCart();
}

export function removeCartItem(index) {
    store.cart.splice(index, 1);
    persistCart();
}

export function clearCart() {
    store.cart.splice(0, store.cart.length);
    persistCart();
}

export const cartCount = computed(() => store.cart.reduce((s, i) => s + i.quantity, 0));
export const cartSubtotal = computed(() => store.cart.reduce((s, i) => s + i.unit_price * i.quantity, 0));

export async function apiRequest(url, options = {}) {
    const extraHeaders = { ...(options.headers || {}) };
    if (url.startsWith('/api/admin') && store.adminToken) {
        extraHeaders['Authorization'] = `Bearer ${store.adminToken}`;
    }

    const res = await fetch(url, {
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            ...extraHeaders,
        },
        ...options,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        if (res.status === 401 && url.startsWith('/api/admin') && !url.endsWith('/login')) {
            setAdminToken('');
        }
        const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw new Error(firstErr || data.message || `HTTP ${res.status}`);
    }
    return data;
}

export async function bootstrapShop() {
    store.loading = true;
    try {
        const data = await apiRequest('/api/bootstrap');
        store.storeInfo = data.store;
        store.categories = data.categories || [];
        store.governorates = data.governorates || [];
        store.featuredProducts = data.featured_products || [];
        store.weeklyPicks = data.weekly_picks || [];
        store.promoCoupons = data.promo_coupons || [];
    } catch (e) {
        notify('تعذر تحميل بيانات المتجر: ' + e.message, 'error');
    } finally {
        store.loading = false;
    }
}

export function formatEGP(val) {
    return `${Math.round(Number(val || 0)).toLocaleString('ar-EG')} ج.م`;
}

/**
 * Detect whether a product title already represents a multi-piece set, pack, or bundle offer.
 */
export function isSetOrBundleTitle(title = '') {
    return /(عرض|طقم|مجموعة|باكدج|باك|ثلاث|ثلاثة|قطعتين|قطع|عدد\s*[2-9]|[2-9]\s*قطع)/u.test(String(title || ''));
}

/**
 * Compute the exact real discount percentage for a bundle offer so displayed
 * labels ALWAYS match the actual price math (never hardcoded 12%/20%).
 */
export function getBundleDiscountPct(bundle, baseUnitPrice = null) {
    if (!bundle || typeof bundle !== 'object') return 0;
    const qty = Number(bundle.qty || 1);
    if (qty <= 1) return 0;
    const unitBase = Number(baseUnitPrice || 0);
    const total = Number(bundle.total_price ?? bundle.total ?? 0);
    if (unitBase > 0 && total > 0) {
        const full = unitBase * qty;
        const pct = Math.round(((full - total) / full) * 100);
        return Math.max(0, pct);
    }
    if (typeof bundle.discount_percent === 'number') {
        return Math.max(0, Math.round(bundle.discount_percent));
    }
    const savings = Number(bundle.savings || 0);
    if (savings > 0 && total > 0) {
        const full = total + savings;
        return Math.max(0, Math.round((savings / full) * 100));
    }
    return 0;
}

/**
 * Return a crystal-clear Arabic bundle label with the EXACT calculated discount percentage,
 * so multi-piece offers (e.g. "عرض ثلاث قطع سكاكين") never confuse customers or misstate savings.
 */
export function formatBundleLabel(bundleOrQty, productTitle = '', short = false, baseUnitPrice = null) {
    const isObj = bundleOrQty && typeof bundleOrQty === 'object';
    const qty = isObj ? Number(bundleOrQty.qty || 1) : Number(bundleOrQty || 1);
    const pct = isObj ? getBundleDiscountPct(bundleOrQty, baseUnitPrice) : 0;
    const freeShip = isObj ? Boolean(bundleOrQty.free_shipping ?? bundleOrQty.freeShipping) : qty >= 3;
    const isSet = isSetOrBundleTitle(productTitle);

    if (qty === 1) {
        if (short) return isSet ? 'عرض واحد' : 'قطعة واحدة';
        return isSet ? 'عرض واحد (نفس العرض المعلن)' : 'قطعة واحدة';
    }
    if (qty === 2) {
        if (short) {
            const base = isSet ? 'عرضين' : 'قطعتين';
            return pct > 0 ? `${base} (-${pct}%)` : base;
        }
        if (isSet) {
            return pct > 0 ? `عرضين (×2) — وفر ${pct}%` : 'عرضين (×2)';
        }
        return pct > 0 ? `قطعتين (وفر ${pct}%)` : 'قطعتين';
    }
    if (qty === 3) {
        if (short) {
            const base = isSet ? '3 عروض' : '3 قطع';
            return pct > 0 ? `${base} (-${pct}%)` : base;
        }
        const shipTxt = freeShip ? ' + شحن مجاني' : '';
        if (isSet) {
            return pct > 0 ? `3 عروض (×3) — وفر ${pct}%${shipTxt}` : `3 عروض (×3)${shipTxt ? ' — شحن مجاني' : ''}`;
        }
        return pct > 0 ? `3 قطع (وفر ${pct}%${shipTxt})` : `3 قطع${shipTxt ? ' (شحن مجاني)' : ''}`;
    }
    return isSet ? `${qty} عروض` : `${qty} قطع`;
}

/**
 * Filter out internal supplier SKU codes (e.g. 033PAK99, TG-EG-...) from customer-facing variant selectors.
 * Returns [] if the product has no genuine customer-selectable sizes/colors.
 */
export function isInternalSkuLabel(label, sku = '') {
    const clean = String(label || '').trim();
    if (!clean) return true;
    if (sku && clean.toLowerCase() === String(sku).trim().toLowerCase()) return true;
    if (clean.toUpperCase().startsWith('TG-EG-')) return true;
    if (/^(قياسي|standard|default|one\s*size)$/i.test(clean)) return true;
    // Allow standard short sizes (S, M, L, XL, 2XL, 42, 44, 38-40)
    if (/^([2-6]?X{0,2}[SML]|[0-9]{2}(\s*-\s*[0-9]{2})?)$/i.test(clean)) return false;
    // Reject internal alphanumeric supplier SKU codes (e.g. 033PAK99)
    const hasArabic = /[\u0600-\u06FF]/.test(clean);
    if (!hasArabic && clean.length >= 5 && /^[A-Z0-9\-_]+$/i.test(clean) && /\d/.test(clean) && /[A-Z]/i.test(clean)) {
        return true;
    }
    return false;
}

export function getDisplayVariants(product) {
    if (!product || !Array.isArray(product.variants)) return [];
    const cleaned = product.variants.filter(v => !isInternalSkuLabel(v?.label, v?.sku || product.taager_sku));
    // If only 1 variant exists and there is no real choice to make, hide the selector unless it's a meaningful size/color
    if (cleaned.length <= 1) return [];
    return cleaned;
}

const BOILERPLATE_REVIEW_SIGNATURES = [
    'المنتج ممتاز جداً وخامته أعلى من المتوقع، والتوصيل وصلني تاني يوم!',
    'طلبت عرض القطعتين ووفرت كتير، نفس الصور بالظبط والتغليف شيك جداً.',
    'تعامل محترم وسرعة في التأكيد، أنصح بالتجربة فعلاً.',
];

export function getRealReviews(product) {
    if (!product || !Array.isArray(product.reviews)) return [];
    return product.reviews.filter(r => r && r.comment && !BOILERPLATE_REVIEW_SIGNATURES.includes(String(r.comment).trim()));
}
