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

        <!-- 4. Panda's Special Offers Swipeable Row (Honest discounts, no fake countdown/55% sold) -->
        <section v-if="specialOffers.length" id="m-flash-anchor" class="m-flash-module">
            <div class="m-flash-head">
                <div style="display:flex; align-items:center; gap:10px;">
                    <img src="/images/brand/panda-3d-avatar.png" alt="باندا" style="width:38px; height:38px; border-radius:50%; border:2px solid var(--brand-orange); object-fit:cover;" />
                    <div>
                        <div class="m-flash-kicker">🎁 عروض باندا الخاصة</div>
                        <h3>أقوى الخصومات المتاحة الآن</h3>
                    </div>
                </div>
            </div>

            <div class="m-flash-rail">
                <article v-for="p in specialOffers" :key="p.id" class="m-flash-card">
                    <div class="m-flash-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span v-if="discountPct(p) > 0" class="m-disc-pill">-{{ discountPct(p) }}%</span>
                    </div>
                    <div class="m-flash-body">
                        <div class="m-card-title" @click="navigate('/p/' + p.slug)">{{ p.title }}</div>
                        <div style="font-size:11px; font-weight:700;" :style="{ color: (p.stock > 0 && p.stock <= 10) ? 'var(--danger)' : 'var(--success)' }">
                            {{ (p.stock > 0 && p.stock <= 10) ? `⚠️ متبقي ${p.stock} فقط` : '✅ متوفر للشحن' }}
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

        <!-- 4B. Panda's Weekly Picks (Mobile) -->
        <section v-if="weeklyPicks.length" class="m-catalog-section" style="margin-bottom:4px;">
            <div class="m-catalog-head">
                <div style="display:flex; align-items:center; gap:8px;">
                    <img src="/images/brand/panda-3d-mark.png" alt="باندا" style="width:32px; height:32px; object-fit:contain;" />
                    <div>
                        <h3>⭐ اختيارات باندا الأسبوعية</h3>
                        <span>منتجات مختارة بأفضل قيمة مقابل سعر</span>
                    </div>
                </div>
            </div>
            <div class="m-flash-rail" style="padding:0 0 4px;">
                <article v-for="p in weeklyPicks" :key="p.id" class="m-flash-card" style="border:1px solid var(--border);">
                    <div class="m-flash-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span v-if="discountPct(p) > 0" class="m-disc-pill">-{{ discountPct(p) }}%</span>
                    </div>
                    <div class="m-flash-body">
                        <div class="m-card-title" @click="navigate('/p/' + p.slug)">{{ p.title }}</div>
                        <div class="m-price-line">
                            <strong>{{ formatEGP(p.selling_price) }}</strong>
                            <span v-if="p.compare_at_price > p.selling_price">{{ formatEGP(p.compare_at_price) }}</span>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm btn-block" @click="openQuickOrder(p)">
                            اطلب الآن
                        </button>
                    </div>
                </article>
            </div>
        </section>

        <!-- 5. Swipeable Nano Banana Conversion Ads -->
        <section class="m-promo-rail">
            <div class="m-promo-card" @click="scrollToCatalog">
                <img src="/images/campaigns/promo-bundles.jpg?v=2" alt="عروض الكميات" />
                <div class="m-promo-scrim"></div>
                <div class="m-promo-body">
                    <span class="m-promo-tag">🎁 عروض الكميات</span>
                    <h4>اطلب 3 قطع ووفر حتى <span>16%</span></h4>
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
                            <span class="m-rating" style="color:var(--muted); font-family:inherit; font-weight:700;">{{ p.category?.name || 'باندا' }}</span>
                            <span v-if="p.stock > 0 && p.stock <= 10" class="m-low-stock">متبقي {{ p.stock }}</span>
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

        <!-- Compact Mobile Brand Footer with Trust Links -->
        <footer class="m-app-footer">
            <img src="/images/brand/panda-3d-ar-light.png" alt="باندا" />
            <p>على ذوقك، في سلة واحدة • شحن سريع لجميع محافظات مصر</p>
            <div class="m-footer-links">
                <a href="/about" @click.prevent="navigate('/about')">من نحن</a>
                <a href="/contact" @click.prevent="navigate('/contact')">خدمة العملاء</a>
                <a href="/returns" @click.prevent="navigate('/returns')">الاستبدال والاسترجاع</a>
                <a href="/shipping" @click.prevent="navigate('/shipping')">سياسة الشحن</a>
                <a href="/privacy" @click.prevent="navigate('/privacy')">الخصوصية</a>
                <a href="/track" @click.prevent="navigate('/track')">تتبع الطلب</a>
            </div>
        </footer>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { store, navigate, notify, addToCart, toggleWishlist, apiRequest, formatEGP, getDisplayVariants, updatePageMeta } from '../../store';

const products = ref([]);
const loading = ref(false);
const sortBy = ref('featured');
const currentPage = ref(1);
const lastPage = ref(1);
const totalCount = ref(0);
const activeSlide = ref(0);
const carouselEl = ref(null);

const sortOptions = [
    { value: 'featured', label: 'الأكثر مبيعاً' },
    { value: 'newest', label: 'الأحدث' },
    { value: 'price_asc', label: 'الأرخص' },
    { value: 'price_desc', label: 'الأعلى' },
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
        image: '/images/campaigns/banner-electronics.jpg?v=2',
        pill: '⚡ إلكترونيات تريند',
        badge: 'أقوى سعر 🔥',
        titleStart: 'أجهزة ذكية',
        titleHighlight: 'على ذوقك',
        subtitle: 'شواحن 3×1، حوامل مغناطيسية ومساج للعين — معاينة قبل الدفع',
        cta: 'تسوق الآن ⚡',
        categorySlug: 'electronics',
    },
    {
        id: 'home',
        image: '/images/campaigns/banner-home.jpg?v=2',
        pill: '🏠 المنزل والمطبخ',
        badge: 'شحن مجاني',
        titleStart: 'جهّز بيتك',
        titleHighlight: 'بأحدث الاختراعات',
        subtitle: 'مقلاة كهربائية 4 قوالب وشوايات رحلات بضمان 14 يوم',
        cta: 'اكتشف المنزل 🏠',
        categorySlug: 'home',
    },
    {
        id: 'lifestyle',
        image: '/images/campaigns/banner-fashion-beauty.jpg?v=2',
        pill: '✨ جمال وترفيه',
        badge: 'وفر 16%',
        titleStart: 'كل اللي تحبه',
        titleHighlight: 'في سلة واحدة',
        subtitle: 'مجفف Smart Fold، معقم UV وألعاب أطفال ذكية',
        cta: 'تصفح الكل 🔥',
        categorySlug: '',
    },
];

const specialOffers = computed(() => {
    const pool = store.featuredProducts.length ? store.featuredProducts : products.value;
    return [...pool].sort((a, b) => discountPct(b) - discountPct(a)).slice(0, 6);
});

const weeklyPicks = computed(() => {
    if (store.weeklyPicks.length) {
        return store.weeklyPicks.slice(0, 6);
    }
    const pool = store.featuredProducts.length ? store.featuredProducts : products.value;
    const offerIds = new Set(specialOffers.value.map(p => p.id));
    const rest = pool.filter(p => !offerIds.has(p.id));
    return (rest.length >= 4 ? rest : pool).slice(0, 6);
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
    const targetPath = slug ? `/category/${encodeURIComponent(slug)}` : '/';
    if (window.location.pathname !== targetPath) {
        window.history.pushState({}, '', targetPath);
    }
    const cat = store.categories.find(c => c.slug === slug);
    updatePageMeta({
        title: cat
            ? `تسوق ${cat.name} أونلاين في مصر — الدفع عند الاستلام | باندا`
            : 'باندا مصر | PANDA — تسوق أونلاين الدفع عند الاستلام ومعاينة قبل الدفع',
        path: targetPath,
    });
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
    if (window.location.pathname !== '/') {
        window.history.pushState({}, '', '/');
    }
    updatePageMeta({
        title: 'باندا مصر | PANDA — تسوق أونلاين الدفع عند الاستلام ومعاينة قبل الدفع',
        path: '/',
    });
    resetAndFetch();
}

function openQuickOrder(p) {
    store.quickOrderProduct = p;
}

function quickAdd(p) {
    const cleanVars = getDisplayVariants(p);
    const firstVariant = cleanVars.length ? cleanVars[0].label : null;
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
});
</script>
