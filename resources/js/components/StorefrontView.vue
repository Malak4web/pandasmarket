<template>
    <div class="container">
        <!-- High-Impact Hero Banner -->
        <section class="hero-banner">
            <div>
                <div class="hero-pill">🇪🇬 متجر باندا مصر — مربوط مباشرة بمخازن Taager Egypt</div>
                <h1>تسوق أذكى منتجات مصر بأقوى عروض التوفير والشحن السريع</h1>
                <p>
                    كل منتج له صفحة عرض متكاملة بخصومات الكميات، والدفع عند الاستلام مع حق المعاينة الكاملة قبل الدفع، وتوصيل لباب البيت لجميع محافظات مصر.
                </p>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button class="btn btn-accent" @click="scrollToCatalog">تصفح العروض الآن 🔥</button>
                    <button class="btn" style="background:rgba(255,255,255,0.16); color:#fff;" @click="navigate('/track')">
                        📦 تتبع طلبك
                    </button>
                </div>
            </div>
            <div class="hero-stats">
                <div class="hero-stat-card">
                    <strong>{{ store.storeInfo.total_products || totalCount }}</strong>
                    <span>منتج أصلي متاح الآن</span>
                </div>
                <div class="hero-stat-card">
                    <strong>100%</strong>
                    <span>معاينة قبل الدفع</span>
                </div>
                <div class="hero-stat-card">
                    <strong>وفر 20%</strong>
                    <span>مع عروض الكميات</span>
                </div>
            </div>
        </section>

        <!-- Trust Strip -->
        <section class="trust-strip">
            <div class="trust-item">
                <span class="trust-ico">💵</span>
                <div>
                    <strong>الدفع عند الاستلام</strong>
                    <span>ادفع كاش للمندوب بعد المعاينة</span>
                </div>
            </div>
            <div class="trust-item">
                <span class="trust-ico">🚚</span>
                <div>
                    <strong>شحن مجاني</strong>
                    <span>للطلبات فوق {{ formatEGP(store.storeInfo.free_shipping_threshold) }}</span>
                </div>
            </div>
            <div class="trust-item">
                <span class="trust-ico">🔄</span>
                <div>
                    <strong>استبدال 14 يوم</strong>
                    <span>ضمان حقيقي ضد عيوب الصناعة</span>
                </div>
            </div>
            <div class="trust-item">
                <span class="trust-ico">🏷️</span>
                <div>
                    <strong>كوبون ترحيبي PANDA10</strong>
                    <span>خصم فوري 10% على طلبك</span>
                </div>
            </div>
        </section>

        <!-- Top-Level Category Pills -->
        <section id="catalog-section">
            <div class="category-pills">
                <button
                    class="cat-pill"
                    :class="{ active: !selectedTopSlug }"
                    @click="selectTopCategory('')"
                >
                    🌟 الكل ({{ store.storeInfo.total_products || allCount }})
                </button>
                <button
                    v-for="cat in store.categories"
                    :key="cat.id"
                    class="cat-pill"
                    :class="{ active: selectedTopSlug === cat.slug }"
                    @click="selectTopCategory(cat.slug)"
                >
                    <span>{{ cat.icon || '🛍️' }}</span>
                    <span>{{ cat.name }}</span>
                    <span style="opacity:.75; font-size:12px;">({{ cat.products_count ?? 0 }})</span>
                </button>
            </div>

            <!-- Subcategory Pills (when a top-level category with children is selected) -->
            <div v-if="activeSubcategories.length" class="category-pills" style="margin-top:-8px; padding-top:0;">
                <button
                    class="cat-pill"
                    style="padding:6px 14px; font-size:13px;"
                    :class="{ active: store.selectedCategory === selectedTopSlug }"
                    @click="selectSubCategory(selectedTopSlug)"
                >
                    كل {{ activeTopCategory?.name }}
                </button>
                <button
                    v-for="sub in activeSubcategories"
                    :key="sub.id"
                    class="cat-pill"
                    style="padding:6px 14px; font-size:13px;"
                    :class="{ active: store.selectedCategory === sub.slug }"
                    @click="selectSubCategory(sub.slug)"
                >
                    <span>{{ sub.name }}</span>
                    <span style="opacity:.7; font-size:11.5px;">({{ sub.products_count ?? 0 }})</span>
                </button>
            </div>

            <!-- Section Head + Sort -->
            <div class="section-head">
                <div>
                    <h2>{{ activeCategoryTitle }}</h2>
                    <p style="font-size:13.5px; color:var(--muted);">
                        عرض {{ products.length }} من إجمالي {{ totalCount }} منتج — اضغط على أي منتج لفتح صفحة الهبوط والطلب في خطوة واحدة
                    </p>
                </div>
                <div style="display:flex; gap:10px; align-items:center;">
                    <select v-model="sortBy" class="form-control" style="width:auto;" @change="resetAndFetch">
                        <option value="featured">الأكثر مبيعاً</option>
                        <option value="newest">الأحدث</option>
                        <option value="price_asc">السعر: من الأقل للأعلى</option>
                        <option value="price_desc">السعر: من الأعلى للأقل</option>
                    </select>
                </div>
            </div>

            <!-- Products Grid -->
            <div v-if="loadingList && products.length === 0" class="card" style="text-align:center; padding:48px;">
                جاري تحميل المنتجات...
            </div>

            <div v-else-if="products.length === 0" class="card" style="text-align:center; padding:48px;">
                <p style="font-size:18px; font-weight:800; margin-bottom:8px;">لم نجد منتجات مطابقة لبحثك</p>
                <button class="btn btn-primary" @click="resetFilters">عرض كل المنتجات</button>
            </div>

            <template v-else>
                <div class="products-grid">
                    <article v-for="p in products" :key="p.id" class="product-card">
                        <div class="product-media" @click="navigate('/p/' + p.slug)">
                            <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                            <span v-if="p.badge" class="badge-float">{{ p.badge }}</span>
                            <span v-if="discountPct(p) > 0" class="discount-float">-{{ discountPct(p) }}%</span>
                        </div>
                        <div class="product-body">
                            <div class="product-cat">{{ p.category?.icon }} {{ p.category?.name }}</div>
                            <h3 class="product-title" @click="navigate('/p/' + p.slug)">{{ p.title }}</h3>

                            <div style="font-size:12px; color:#dc2626; font-weight:700; margin-bottom:6px;" v-if="p.stock <= 25">
                                🔥 متبقي {{ p.stock }} قطعة فقط في المخزون
                            </div>

                            <div class="product-price-row">
                                <span class="price-now">{{ formatEGP(p.selling_price) }}</span>
                                <span v-if="p.compare_at_price > p.selling_price" class="price-old">
                                    {{ formatEGP(p.compare_at_price) }}
                                </span>
                            </div>

                            <div class="card-actions">
                                <button class="btn btn-primary btn-sm" @click="navigate('/p/' + p.slug)">
                                    اطلب الآن ⚡
                                </button>
                                <button
                                    class="btn btn-soft btn-sm"
                                    title="إضافة سريعة للسلة"
                                    @click="quickAdd(p)"
                                >
                                    🛒+
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- Pagination / Load More -->
                <div v-if="currentPage < lastPage" style="text-align:center; margin-bottom:36px;">
                    <button class="btn btn-primary" :disabled="loadingList" @click="loadMore">
                        {{ loadingList ? 'جاري تحميل المزيد...' : `عرض المزيد من المنتجات (${totalCount - products.length} متبقي) 👇` }}
                    </button>
                </div>
            </template>
        </section>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { store, navigate, addToCart, apiRequest, formatEGP } from '../store';

const products = ref([]);
const loadingList = ref(false);
const sortBy = ref('featured');
const currentPage = ref(1);
const lastPage = ref(1);
const totalCount = ref(0);
const selectedTopSlug = ref('');

const allCount = computed(() => store.categories.reduce((sum, c) => sum + (c.products_count || 0), 0));
const activeTopCategory = computed(() => store.categories.find(c => c.slug === selectedTopSlug.value) || null);
const activeSubcategories = computed(() => {
    const kids = activeTopCategory.value?.children || [];
    return kids.filter(k => (k.products_count || 0) > 0);
});

const activeCategoryTitle = computed(() => {
    if (store.searchQuery.trim()) return `نتائج البحث عن "${store.searchQuery.trim()}"`;
    if (store.selectedCategory) {
        for (const c of store.categories) {
            if (c.slug === store.selectedCategory) return `${c.icon || ''} ${c.name}`;
            const sub = (c.children || []).find(s => s.slug === store.selectedCategory);
            if (sub) return `${c.icon || ''} ${c.name} / ${sub.name}`;
        }
    }
    return '🔥 أحدث العروض والمنتجات الأكثر مبيعاً';
});

function discountPct(p) {
    if (!p.compare_at_price || p.compare_at_price <= p.selling_price) return 0;
    return Math.round(((p.compare_at_price - p.selling_price) / p.compare_at_price) * 100);
}

async function fetchProducts(append = false) {
    loadingList.value = true;
    try {
        const params = new URLSearchParams();
        if (store.selectedCategory) params.set('category', store.selectedCategory);
        if (store.searchQuery.trim()) params.set('q', store.searchQuery.trim());
        params.set('sort', sortBy.value);
        params.set('page', String(currentPage.value));
        params.set('per_page', '24');

        const res = await apiRequest('/api/products?' + params.toString());
        const list = res.products || [];
        products.value = append ? [...products.value, ...list] : list;
        totalCount.value = res.total ?? products.value.length;
        lastPage.value = res.last_page ?? 1;
    } catch {
        if (!append) products.value = store.featuredProducts;
    } finally {
        loadingList.value = false;
    }
}

function resetAndFetch() {
    currentPage.value = 1;
    fetchProducts(false);
}

function selectTopCategory(slug) {
    selectedTopSlug.value = slug;
    store.selectedCategory = slug;
    resetAndFetch();
}

function selectSubCategory(slug) {
    store.selectedCategory = slug;
    resetAndFetch();
}

function loadMore() {
    if (currentPage.value < lastPage.value) {
        currentPage.value++;
        fetchProducts(true);
    }
}

function resetFilters() {
    selectedTopSlug.value = '';
    store.selectedCategory = '';
    store.searchQuery = '';
    sortBy.value = 'featured';
    resetAndFetch();
}

function quickAdd(p) {
    const firstVariant = Array.isArray(p.variants) && p.variants.length ? p.variants[0].label : null;
    addToCart(p, 1, firstVariant);
    store.cartOpen = true;
}

function scrollToCatalog() {
    document.getElementById('catalog-section')?.scrollIntoView({ behavior: 'smooth' });
}

let searchTimer = null;
watch(() => store.searchQuery, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(resetAndFetch, 260);
});

onMounted(() => fetchProducts(false));
</script>
