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

export const store = reactive({
    isMobile: mobileMql ? mobileMql.matches : false,
    mobileCategoriesOpen: false,
    mobileSearchOpen: false,
    quickOrderProduct: null,
    wishlist: loadWishlist(),
    route: parseRoute(window.location.pathname),
    loading: true,
    storeInfo: {
        name: 'باندا شوب | Panda Shop',
        country: 'مصر',
        currency: 'ج.م',
        free_shipping_threshold: 999,
        taager_connected: false,
    },
    categories: [],
    governorates: [],
    featuredProducts: [],
    promoCoupons: [],
    searchQuery: '',
    selectedCategory: '',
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
    const m = clean.match(/^\/p\/([^/]+)$/);
    if (m) return { name: 'product', params: { slug: decodeURIComponent(m[1]) } };
    return { name: 'home', params: {} };
}

export function navigate(path) {
    if (window.location.pathname !== path) {
        window.history.pushState({}, '', path);
    }
    store.route = parseRoute(path);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

window.addEventListener('popstate', () => {
    store.route = parseRoute(window.location.pathname);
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
