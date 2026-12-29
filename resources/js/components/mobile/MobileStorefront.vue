<template>
    <div class="m-app-feed">
        <!-- 1. Instagram-Style 3D Category Stories Strip -->
        <section class="m-stories-strip" aria-label="الأقسام السريعة">
            <button
                type="button"
                class="m-story-item"
                :class="{ active: !store.selectedCategory }"
                @click="pickCategory('')"
            >
                <div class="m-story-ring">
                    <img src="/images/brand/panda-3d-mark.png" alt="الكل" class="m-story-img-contain" />
                </div>
                <span>الكل</span>
            </button>

            <button
                v-for="cat in storyCategories"
                :key="cat.slug"
                type="button"
                class="m-story-item"
                :class="{ active: store.selectedCategory === cat.slug }"
                @click="pickCategory(cat.slug)"
            >
                <div class="m-story-ring">
                    <img :src="cat.image" :alt="cat.name" />
                </div>
                <span>{{ cat.shortName }}</span>
            </button>
        </section>

        <!-- 2. Native Touch-Swipeable Nano Banana Campaign Carousel -->
        <section class="m-carousel-wrap">
            <div ref="carouselEl" class="m-carousel" @scroll="onCarouselScroll">
                <article
                    v-for="slide in heroSlides"
                    :key="slide.id"
                    class="m-hero-card"
                    @click="handleSlideTap(slide)"
                >
                    <img :src="slide.image" :alt="slide.title" class="m-hero-card-bg" />
                    <div class="m-hero-card-scrim"></div>
                    <div class="m-hero-card-body">
                        <div class="m-hero-card-top">
                            <span class="m-hero-pill">{{ slide.pill }}</span>
                            <span class="m-hero-disc">{{ slide.badge }}</span>
                        </div>
                        <h2>
                            {{ slide.titleStart }}
                            <span>{{ slide.titleHighlight }}</span>
                        </h2>
                        <p>{{ slide.subtitle }}</p>
                        <div class="m-hero-cta-row">
                            <span class="m-hero-cta-btn">{{ slide.cta }}</span>
                        </div>
                    </div>
                </article>
            </div>
            <div class="m-carousel-dots">
                <span
                    v-for="(s, idx) in heroSlides"
                    :key="s.id"
                    class="m-cdot"
                    :class="{ active: activeSlide === idx }"
                ></span>
            </div>
        </section>

        <!-- 3. Compact Native Trust Strip (Horizontal Pills) -->
        <section class="m-trust-pills">
            <div class="m-trust-pill">💵 معاينة قبل الدفع</div>
            <div class="m-trust-pill">🚚 شحن مجاني +{{ formatEGP(store.storeInfo.free_shipping_threshold) }}</div>
            <div class="m-trust-pill">🔄 استبدال 14 يوم</div>
            <button type="button" class="m-trust-pill m-trust-pill-orange" @click="copyCode('PANDA10')">
                🏷️ خصم 10%: PANDA10 📋
            </button>
        </section>

        <!-- 4. Live Flash Deals Swipeable Row (Charcoal App Module) -->
        <section v-if="flashDeals.length" id="m-flash-anchor" class="m-flash-module">
            <div class="m-flash-head">
                <div>
                    <div class="m-flash-kicker">⚡ FLASH DEALS</div>
                    <h3>عروض الفلاش اليومية</h3>
                </div>
                <div class="m-flash-timer">
                    <span>{{ flashClock.h }}</span>:<span>{{ flashClock.m }}</span>:<span>{{ flashClock.s }}</span>
                </div>
            </div>

            <div class="m-flash-rail">
                <article v-for="p in flashDeals" :key="p.id" class="m-flash-card">
                    <div class="m-flash-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span v-if="discountPct(p) > 0" class="m-disc-pill">-{{ discountPct(p) }}%</span>
                    </div>
                    <div class="m-flash-body">
                        <div class="m-card-title" @click="navigate('/p/' + p.slug)">{{ p.title }}</div>
                        <div class="m-urgency-bar-wrap">
                            <div class="m-urgency-bar">
                                <div class="m-urgency-fill" :style="{ width: stockPct(p) + '%' }"></div>
                            </div>
                            <span>متبقي {{ p.stock || 12 }} قطعة</span>
                        </div>
                        <div class="m-price-line">
                            <strong>{{ formatEGP(p.selling_price) }}</strong>
                            <span v-if="p.compare_at_price > p.selling_price">{{ formatEGP(p.compare_at_price) }}</span>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm btn-block" @click="openQuickOrder(p)">
                            اطلب سريع ⚡
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- 5. Swipeable Nano Banana Conversion Ads -->
        <section class="m-promo-rail">
            <div class="m-promo-card" @click="scrollToCatalog">
                <img src="/images/campaigns/promo-bundles.jpg" alt="عروض الكميات" />
                <div class="m-promo-scrim"></div>
                <div class="m-promo-body">
                    <span class="m-promo-tag">🎁 عروض الكميات</span>
                    <h4>اطلب 3 قطع ووفر <span>20%</span></h4>
                    <p>+ شحن مجاني لكل محافظات مصر</p>
                </div>
            </div>

            <div class="m-promo-card" @click="copyCode('PANDA10')">
                <img src="/images/campaigns/promo-flash.jpg" alt="كوبون باندا" />
                <div class="m-promo-scrim"></div>
                <div class="m-promo-body">
                    <span class="m-promo-tag">🏷️ كود خصم فوري</span>
                    <h4>خصم <span>10%</span> بكود PANDA10</h4>
                    <p>اضغط لنسخ الكود واستخدامه الآن 📋</p>
                </div>
            </div>
        </section>

        <!-- 6. Sticky Native Filter & Sort Bar + 2-Column Product Feed -->
        <section id="m-catalog-anchor" class="m-catalog-section">
            <div class="m-catalog-head">
                <div>
                    <h3>{{ activeTitle }}</h3>
                    <span>{{ totalCount }} منتج متاح للتوصيل السريع</span>
                </div>
                <button v-if="store.selectedCategory || store.searchQuery" type="button" class="m-reset-chip" @click="resetAll">
                    الكل ✕
                </button>
            </div>

            <div class="m-sort-chips">
                <button
                    v-for="opt in sortOptions"
                    :key="opt.value"
                    type="button"
                    class="m-sort-chip"
                    :class="{ active: sortBy === opt.value }"
                    @click="changeSort(opt.value)"
                >
                    {{ opt.label }}
                </button>
            </div>

            <!-- Loading / Empty -->
            <div v-if="loading && products.length === 0" class="m-empty-box">
                جاري تحميل العروض...
            </div>
            <div v-else-if="products.length === 0" class="m-empty-box">
                <img src="/images/brand/panda-3d-mark.png" alt="باندا" />
                <strong>لم نجد منتجات مطابقة</strong>
                <button type="button" class="btn btn-primary btn-sm" @click="resetAll">عرض كل المنتجات</button>
            </div>

            <!-- Native 2-Column High-Converting Product Grid -->
            <div v-else class="m-products-grid">
                <article v-for="p in products" :key="p.id" class="m-product-card">
                    <div class="m-product-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span v-if="discountPct(p) > 0" class="m-disc-pill">-{{ discountPct(p) }}%</span>
                        <button
                            type="button"
                            class="m-wish-btn"
                            :class="{ saved: store.wishlist.includes(p.id) }"
                            @click.stop="toggleWishlist(p.id)"
                            aria-label="المفضلة"
                        >
                            {{ store.wishlist.includes(p.id) ? '❤️' : '🤍' }}
                        </button>
                        <span v-if="p.badge" class="m-badge-bottom">{{ p.badge }}</span>
                    </div>

                    <div class="m-product-body">
                        <div class="m-meta-row">
                            <span class="m-rating">★ 4.9</span>
                            <span v-if="p.stock <= 25" class="m-low-stock">متبقي {{ p.stock }}</span>
                        </div>
                        <h4 class="m-card-title" @click="navigate('/p/' + p.slug)">{{ p.title }}</h4>

                        <div class="m-price-line">
                            <strong>{{ formatEGP(p.selling_price) }}</strong>
                            <span v-if="p.compare_at_price > p.selling_price">{{ formatEGP(p.compare_at_price) }}</span>
                        </div>

                        <div class="m-card-btns">
                            <button type="button" class="btn btn-primary btn-sm m-buy-now" @click="openQuickOrder(p)">
                                اطلب سريع ⚡
                            </button>
                            <button type="button" class="m-add-cart-ico" @click="quickAdd(p)" aria-label="أضف للسلة">
                                🛒+
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div v-if="currentPage < lastPage" style="text-align:center; padding:18px 0 8px;">
                <button type="button" class="btn btn-dark btn-block" :disabled="loading" @click="loadMore">
                    {{ loading ? 'جاري التحميل...' : `عرض المزيد (${totalCount - products.length} منتج) 👇` }}
                </button>
            </div>
        </section>

        <!-- Compact Mobile Brand Footer -->
        <footer class="m-app-footer">
            <img src="/images/brand/panda-3d-ar-light.png" alt="باندا" />
            <p>على ذوقك، في سلة واحدة • شحن سريع لجميع محافظات مصر</p>
        </footer>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { store, navigate, notify, addToCart, toggleWishlist, apiRequest, formatEGP } from '../../store';

const products = ref([]);
const loading = ref(false);
const sortBy = ref('featured');
const currentPage = ref(1);
const lastPage = ref(1);
const totalCount = ref(0);
const activeSlide = ref(0);
const carouselEl = ref(null);

const sortOptions = [
    { value: 'featured', label: '🔥 الأكثر مبيعاً' },
    { value: 'newest', label: '✨ الأحدث' },
    { value: 'price_asc', label: '💰 الأرخص' },
    { value: 'price_desc', label: '💎 الأعلى' },
];

const storyCategories = computed(() => {
    const presets = [
        { slug: 'electronics', shortName: 'إلكترونيات', name: 'إلكترونيات', image: '/images/campaigns/cat-electronics.jpg' },
        { slug: 'clothing', shortName: 'ملابس', name: 'ملابس', image: '/images/campaigns/cat-clothing.jpg' },
        { slug: 'health-beauty', shortName: 'جمال', name: 'الصحة والجمال', image: '/images/campaigns/cat-beauty.jpg' },
        { slug: 'home', shortName: 'المنزل', name: 'المنزل', image: '/images/campaigns/cat-home.jpg' },
        { slug: 'entertainment', shortName: 'ترفيه', name: 'منتجات ترفيهية', image: '/images/campaigns/cat-entertainment.jpg' },
    ];
    return presets.map(p => {
        const match = store.categories.find(c => c.slug === p.slug || c.name?.includes(p.shortName));
        return { ...p, slug: match?.slug || p.slug };
    });
});

const heroSlides = [
    {
        id: 'electronics',
        image: '/images/campaigns/banner-electronics.jpg',
        pill: '⚡ عروض الإلكترونيات',
        badge: 'خصم 30%',
        titleStart: 'تكنولوجيا ذكية',
        titleHighlight: 'على ذوقك',
        subtitle: 'ساعات Ultra 9 Pro وسماعات ANC — معاينة قبل الدفع',
        cta: 'تسوق الآن ⚡',
        categorySlug: 'electronics',
    },
    {
        id: 'home',
        image: '/images/campaigns/banner-home.jpg',
        pill: '🏠 أجهزة المنزل',
        badge: 'شحن مجاني',
        titleStart: 'جهّز بيتك',
        titleHighlight: 'بأقوى العروض',
        subtitle: 'دفايات سيراميك وكبة ستانلس بضمان 14 يوم',
        cta: 'اكتشف المنزل 🏠',
        categorySlug: 'home',
    },
    {
        id: 'lifestyle',
        image: '/images/campaigns/banner-fashion-beauty.jpg',
        pill: '✨ موضة وترفيه',
        badge: 'وفر 20%',
        titleStart: 'كل اللي تحبه',
        titleHighlight: 'في سلة واحدة',
        subtitle: 'جاكيت الشبح، فرشاة 5×1، وأجهزة ألعاب 4K',
        cta: 'تصفح الكل 🔥',
        categorySlug: '',
    },
];

// Flash Countdown
const flashSeconds = ref(3 * 3600 + 42 * 60 + 18);
let flashTimer = null;
const flashClock = computed(() => ({
    h: String(Math.floor(flashSeconds.value / 3600)).padStart(2, '0'),
    m: String(Math.floor((flashSeconds.value % 3600) / 60)).padStart(2, '0'),
    s: String(flashSeconds.value % 60).padStart(2, '0'),
}));

const flashDeals = computed(() => {
    const pool = store.featuredProducts.length ? store.featuredProducts : products.value;
    return [...pool].sort((a, b) => discountPct(b) - discountPct(a)).slice(0, 6);
});

const activeTitle = computed(() => {
    if (store.searchQuery.trim()) return `نتائج "${store.searchQuery.trim()}"`;
    if (store.selectedCategory) {
        const found = store.categories.find(c => c.slug === store.selectedCategory);
        if (found) return `${found.icon || '🛍️'} ${found.name}`;
    }
    return '🔥 الأكثر مبيعاً في مصر';
});

function discountPct(p) {
    if (!p.compare_at_price || p.compare_at_price <= p.selling_price) return 0;
    return Math.round(((p.compare_at_price - p.selling_price) / p.compare_at_price) * 100);
}

function stockPct(p) {
    const s = Number(p.stock || 15);
    return Math.min(94, Math.max(58, 100 - s * 2));
}

function onCarouselScroll() {
    const el = carouselEl.value;
    if (!el) return;
    const cardWidth = el.clientWidth * 0.88;
    const idx = Math.round(Math.abs(el.scrollLeft) / cardWidth);
    activeSlide.value = Math.min(heroSlides.length - 1, Math.max(0, idx));
}

function handleSlideTap(slide) {
    if (slide.categorySlug) {
        pickCategory(slide.categorySlug);
    } else {
        scrollToCatalog();
    }
}

function pickCategory(slug) {
    store.selectedCategory = slug;
    scrollToCatalog();
}

function scrollToCatalog() {
    document.getElementById('m-catalog-anchor')?.scrollIntoView({ behavior: 'smooth' });
}

function changeSort(val) {
    sortBy.value = val;
    resetAndFetch();
}

function resetAll() {
    store.selectedCategory = '';
    store.searchQuery = '';
    sortBy.value = 'featured';
    resetAndFetch();
}

function openQuickOrder(p) {
    store.quickOrderProduct = p;
}

function quickAdd(p) {
    const firstVariant = Array.isArray(p.variants) && p.variants.length ? p.variants[0].label : null;
    addToCart(p, 1, firstVariant);
}

function copyCode(code) {
    navigator.clipboard?.writeText(code).catch(() => {});
    notify(`تم نسخ كود الخصم ${code} ✅ خصم 10% فوري`, 'success');
}

async function fetchProducts(append = false) {
    loading.value = true;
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
        loading.value = false;
    }
}

function resetAndFetch() {
    currentPage.value = 1;
    fetchProducts(false);
}

function loadMore() {
    if (currentPage.value < lastPage.value) {
        currentPage.value++;
        fetchProducts(true);
    }
}

watch(() => [store.selectedCategory, store.searchQuery], () => {
    resetAndFetch();
});

onMounted(() => {
    fetchProducts(false);
    flashTimer = setInterval(() => {
        if (flashSeconds.value > 0) flashSeconds.value--;
    }, 1000);
});

onUnmounted(() => clearInterval(flashTimer));
</script>
