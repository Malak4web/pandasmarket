<template>
    <div class="container">
        <!-- 1. Panda Welcome Strip (Mascot Greeting) -->
        <section class="panda-welcome-strip">
            <div class="panda-welcome-left">
                <img src="/images/brand/panda-3d-avatar.png" alt="شخصية باندا" class="panda-welcome-avatar" />
                <div>
                    <div class="panda-welcome-kicker">🐼 أهلاً بك في متجر باندا مصر</div>
                    <h2>اختار براحتك… وعاين طلبك بنفسك قبل ما تدفع جنيه واحد!</h2>
                    <p>منتجات مختارة بعناية بأسعار واضحة بدون مفاجآت، وشحن سريع لجميع محافظات مصر.</p>
                </div>
            </div>
            <div class="panda-welcome-actions">
                <button type="button" class="btn btn-primary btn-sm" @click="scrollToSection('panda-offers')">
                    🎁 عروض باندا الخاصة
                </button>
                <button type="button" class="btn btn-outline btn-sm" @click="scrollToSection('panda-weekly')">
                    ⭐ اختيارات الأسبوع
                </button>
            </div>
        </section>

        <!-- 2. Interactive Full-Bleed Nano Banana Campaign Slider -->
        <section
            class="campaign-slider"
            @mouseenter="pauseSlider = true"
            @mouseleave="pauseSlider = false"
        >
            <div
                v-for="(slide, idx) in heroSlides"
                :key="slide.id"
                class="campaign-slide"
                :class="{ active: activeSlide === idx }"
            >
                <img :src="slide.image" :alt="slide.title" class="campaign-bg" />
                <div class="campaign-scrim"></div>

                <div class="campaign-content">
                    <div class="campaign-top-row">
                        <span class="hero-pill">{{ slide.pill }}</span>
                        <span class="campaign-discount-tag">{{ slide.badge }}</span>
                    </div>

                    <component :is="idx === 0 ? 'h1' : 'h2'">
                        {{ slide.titleStart }}
                        <span class="highlight">{{ slide.titleHighlight }}</span>
                        {{ slide.titleEnd }}
                    </component>
                    <p>{{ slide.subtitle }}</p>

                    <div class="campaign-actions">
                        <button class="btn btn-cta" style="padding:13px 24px; font-size:15.5px;" @click="handleSlideAction(slide)">
                            {{ slide.ctaText }}
                        </button>
                        <button
                            class="btn"
                            style="background:rgba(255,241,218,0.14); color:var(--brand-cream); border:1px solid rgba(255,241,218,0.25);"
                            @click="copyPromoCode('PANDA10')"
                        >
                            🏷️ انسخ كود PANDA10
                        </button>
                    </div>

                    <div class="campaign-mini-stats">
                        <div>
                            <strong>{{ store.storeInfo.total_products || totalCount || '100+' }}</strong>
                            <span>منتج أصلي</span>
                        </div>
                        <div>
                            <strong>100%</strong>
                            <span>معاينة قبل الدفع</span>
                        </div>
                        <div>
                            <strong>2-5 أيام</strong>
                            <span>شحن لكل مصر</span>
                        </div>
                    </div>
                </div>

                <!-- Floating 3D Panda Seal -->
                <div class="campaign-panda-seal" aria-hidden="true">
                    <img src="/images/brand/panda-3d-mark.png" alt="باندا" />
                    <span>على ذوقك</span>
                </div>
            </div>

            <!-- Slider Navigation Arrows -->
            <button type="button" class="slider-arrow slider-prev" aria-label="السابق" @click="prevSlide">‹</button>
            <button type="button" class="slider-arrow slider-next" aria-label="التالي" @click="nextSlide">›</button>

            <!-- Slider Dots -->
            <div class="slider-dots">
                <button
                    v-for="(slide, idx) in heroSlides"
                    :key="slide.id"
                    type="button"
                    class="slider-dot"
                    :class="{ active: activeSlide === idx }"
                    :aria-label="slide.pill"
                    @click="activeSlide = idx"
                ></button>
            </div>
        </section>

        <!-- 2. Trust Strip -->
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
            <div class="trust-item" style="cursor:pointer;" @click="copyPromoCode('PANDA10')">
                <span class="trust-ico">🏷️</span>
                <div>
                    <strong>كوبون ترحيبي PANDA10</strong>
                    <span>اضغط للنسخ — خصم فوري 10% 📋</span>
                </div>
            </div>
        </section>

        <!-- 3. Visual 3D Categories Showcase (Nano Banana Studio Set) -->
        <section class="visual-cats-section">
            <div class="section-head" style="margin-bottom:14px;">
                <div>
                    <h2>🛍️ تصفح حسب القسم</h2>
                    <p style="font-size:13.5px; color:var(--muted);">اختر قسمك المفضل واكتشف أقوى العروض والخصومات الفورية</p>
                </div>
                <button v-if="selectedTopSlug" class="btn btn-outline btn-sm" @click="selectTopCategory('')">
                    عرض كل الأقسام
                </button>
            </div>

            <div class="visual-cats-grid">
                <button
                    v-for="card in visualCategoryCards"
                    :key="card.slug"
                    type="button"
                    class="visual-cat-card"
                    :class="{ active: selectedTopSlug === card.slug }"
                    @click="selectVisualCategory(card.slug)"
                >
                    <div class="visual-cat-media">
                        <img :src="card.image" :alt="card.name" loading="lazy" />
                        <span v-if="card.badge" class="visual-cat-tag">{{ card.badge }}</span>
                    </div>
                    <div class="visual-cat-info">
                        <strong>{{ card.name }}</strong>
                        <span>{{ card.count > 0 ? `${card.count} منتج متاح` : card.subtitle }}</span>
                    </div>
                </button>
            </div>
        </section>

        <!-- 4. Panda's Special Offers (Honest discounts — no fake countdown or fake 55% sold) -->
        <section v-if="specialOffers.length" id="panda-offers" class="flash-section">
            <div class="flash-header">
                <div class="flash-title-wrap">
                    <img src="/images/brand/panda-3d-avatar.png" alt="باندا" class="panda-section-avatar" />
                    <div>
                        <span class="flash-badge">🎁 عروض باندا الخاصة</span>
                        <h2 style="margin-top:4px;">أقوى الخصومات المتاحة الآن في باندا</h2>
                        <p>أسعار حقيقية واضحة ومعاينة كاملة قبل الدفع — متاحة حتى نفاد الكمية</p>
                    </div>
                </div>
                <button type="button" class="btn btn-primary btn-sm" @click="scrollToCatalog">
                    تصفح كل المنتجات ←
                </button>
            </div>

            <div class="flash-grid">
                <article v-for="p in specialOffers" :key="p.id" class="product-card flash-card">
                    <div class="product-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span v-if="discountPct(p) > 0" class="discount-float">خصم {{ discountPct(p) }}%</span>
                    </div>
                    <div class="product-body">
                        <div class="product-cat">{{ p.category?.icon }} {{ p.category?.name }}</div>
                        <h3 class="product-title"><a :href="'/p/' + p.slug" style="color:inherit; text-decoration:none;" @click.prevent="navigate('/p/' + p.slug)">{{ p.title }}</a></h3>

                        <div v-if="p.stock > 0 && p.stock <= 10" style="font-size:12px; color:var(--danger); font-weight:800; margin-bottom:6px;">
                            ⚠️ متبقي {{ p.stock }} فقط في المخزن
                        </div>
                        <div v-else style="font-size:12px; color:var(--success); font-weight:700; margin-bottom:6px;">
                            ✅ متوفر وجاهز للشحن
                        </div>

                        <div class="product-price-row">
                            <span class="price-now">{{ formatEGP(p.selling_price) }}</span>
                            <span v-if="p.compare_at_price > p.selling_price" class="price-old">
                                {{ formatEGP(p.compare_at_price) }}
                            </span>
                        </div>

                        <div class="card-actions">
                            <button class="btn btn-primary btn-sm" @click="navigate('/p/' + p.slug)">
                                عرض التفاصيل والطلب
                            </button>
                            <button class="btn btn-soft btn-sm" title="إضافة سريعة للسلة" @click="quickAdd(p)">
                                🛒+
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <!-- 4B. Panda's Weekly Picks -->
        <section v-if="weeklyPicks.length" id="panda-weekly" class="panda-weekly-section">
            <div class="section-head" style="margin-bottom:16px;">
                <div style="display:flex; align-items:center; gap:12px;">
                    <img src="/images/brand/panda-3d-mark.png" alt="اختيارات باندا" style="width:46px; height:46px; object-fit:contain;" />
                    <div>
                        <h2>⭐ اختيارات باندا الأسبوعية</h2>
                        <p style="font-size:13.5px; color:var(--muted);">منتجات عملية اختارها لك فريق باندا هذا الأسبوع بأفضل جودة مقابل سعر</p>
                    </div>
                </div>
            </div>
            <div class="products-grid" style="margin-bottom:0;">
                <article v-for="p in weeklyPicks" :key="p.id" class="product-card">
                    <div class="product-media" @click="navigate('/p/' + p.slug)">
                        <img :src="p.primary_image" :alt="p.title" loading="lazy" />
                        <span class="badge-float">🐼 اختيار باندا</span>
                        <span v-if="discountPct(p) > 0" class="discount-float">-{{ discountPct(p) }}%</span>
                    </div>
                    <div class="product-body">
                        <div class="product-cat">{{ p.category?.icon }} {{ p.category?.name }}</div>
                        <h3 class="product-title"><a :href="'/p/' + p.slug" style="color:inherit; text-decoration:none;" @click.prevent="navigate('/p/' + p.slug)">{{ p.title }}</a></h3>
                        <div class="product-price-row">
                            <span class="price-now">{{ formatEGP(p.selling_price) }}</span>
                            <span v-if="p.compare_at_price > p.selling_price" class="price-old">
                                {{ formatEGP(p.compare_at_price) }}
                            </span>
                        </div>
                        <div class="card-actions">
                            <button class="btn btn-primary btn-sm" @click="navigate('/p/' + p.slug)">
                                اطلب الآن
                            </button>
                            <button class="btn btn-soft btn-sm" title="إضافة سريعة للسلة" @click="quickAdd(p)">
                                🛒+
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <!-- 5. Mid-Page Dual Conversion Promo Bento Banners (Nano Banana Ads) -->
        <section class="promo-bento-grid">
            <div class="promo-bento-card" @click="scrollToCatalog">
                <img src="/images/campaigns/promo-bundles.jpg?v=2" alt="عروض الكميات" class="promo-bento-bg" loading="lazy" />
                <div class="promo-bento-scrim"></div>
                <div class="promo-bento-content">
                    <span class="promo-kicker">🎁 عروض التوفير الذكية</span>
                    <h3>اطلب 3 قطع ووفر حتى <span>16%</span> + شحن مجاني</h3>
                    <p>خصم تلقائي داخل صفحة كل منتج على عروض القطعتين والـ 3 قطع.</p>
                    <button type="button" class="btn btn-primary btn-sm">تصفح المنتجات الآن ←</button>
                </div>
            </div>

            <div class="promo-bento-card" @click="copyPromoCode('PANDA10')">
                <img src="/images/campaigns/promo-flash.jpg" alt="كوبون خصم باندا" class="promo-bento-bg" loading="lazy" />
                <div class="promo-bento-scrim"></div>
                <div class="promo-bento-content">
                    <span class="promo-kicker">⚡ هدية أول طلب</span>
                    <h3>خصم إضافي <span>10%</span> بكود PANDA10</h3>
                    <p>انسخ الكوبون بضغطة واحدة واستخدمه في صفحة الدفع عند الاستلام.</p>
                    <button type="button" class="btn btn-primary btn-sm">نسخ الكود PANDA10 📋</button>
                </div>
            </div>
        </section>

        <!-- 6. Full Interactive Catalog & Category Filters -->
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
                <img src="/images/brand/panda-3d-mark.png" alt="باندا" style="width:86px; margin:0 auto 12px;" />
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
                            <h3 class="product-title"><a :href="'/p/' + p.slug" style="color:inherit; text-decoration:none;" @click.prevent="navigate('/p/' + p.slug)">{{ p.title }}</a></h3>

                            <div style="font-size:12px; color:#dc2626; font-weight:700; margin-bottom:6px;" v-if="p.stock > 0 && p.stock <= 10">
                                ⚠️ متبقي {{ p.stock }} فقط في المخزن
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
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { store, navigate, notify, addToCart, apiRequest, formatEGP, getDisplayVariants, updatePageMeta } from '../store';

const products = ref([]);
const loadingList = ref(false);
const sortBy = ref('featured');
const currentPage = ref(1);
const lastPage = ref(1);
const totalCount = ref(0);
const selectedTopSlug = ref(store.selectedCategory || '');

// Campaign Slider State
const activeSlide = ref(0);
const pauseSlider = ref(false);
const heroSlides = [
    {
        id: 'electronics',
        image: '/images/campaigns/banner-electronics.jpg?v=2',
        pill: '⚡ إلكترونيات وإكسسوارات ذكية',
        badge: 'تريند باندا 🔥',
        titleStart: 'أجهزة ذكية',
        titleHighlight: 'على ذوقك',
        titleEnd: 'بأقوى سعر في مصر',
        subtitle: 'شواحن لاسلكية 3×1، حوامل مغناطيسية، أجهزة مساج للعين وكشافات رحلات — معاينة كاملة قبل الدفع.',
        ctaText: 'تسوق الإلكترونيات الآن ⚡',
        categorySlug: 'electronics',
    },
    {
        id: 'home',
        image: '/images/campaigns/banner-home.jpg?v=2',
        pill: '🏠 أدوات المنزل والمطبخ الذكي',
        badge: 'شحن مجاني +999 ج.م',
        titleStart: 'جهّز بيتك',
        titleHighlight: 'بأحدث الاختراعات',
        titleEnd: 'مع ضمان 14 يوم',
        subtitle: 'مقلاة كهربائية 4 قوالب، شوايات رحلات محمولة، ومنظمات مطبخ ذكية — توصيل سريع لباب البيت.',
        ctaText: 'اكتشف عروض المنزل 🏠',
        categorySlug: 'home',
    },
    {
        id: 'lifestyle',
        image: '/images/campaigns/banner-fashion-beauty.jpg?v=2',
        pill: '✨ جمال • عناية • ألعاب وترفيه',
        badge: 'وفر 16% مع الكميات',
        titleStart: 'كل اللي تحبه',
        titleHighlight: 'في سلة واحدة',
        titleEnd: 'مع باندا مصر',
        subtitle: 'مجففات Smart Fold، معقم UV، وألعاب تنمية مهارات وهدايا — اطلب في خطوة واحدة وادفع عند الاستلام.',
        ctaText: 'تصفح كل العروض 🔥',
        categorySlug: '',
    },
];

let sliderTimer = null;
function nextSlide() {
    activeSlide.value = (activeSlide.value + 1) % heroSlides.length;
}
function prevSlide() {
    activeSlide.value = (activeSlide.value - 1 + heroSlides.length) % heroSlides.length;
}
function handleSlideAction(slide) {
    if (slide.categorySlug) {
        selectVisualCategory(slide.categorySlug);
    } else {
        scrollToCatalog();
    }
}

// Visual 3D Categories Showcase (maps live API categories to Nano Banana 3D renders)
const categoryVisualPresets = [
    { slug: 'electronics', name: 'إلكترونيات', subtitle: 'شواحن ذكية وإكسسوارات تريند', image: '/images/campaigns/cat-electronics.jpg', badge: 'الأكثر مبيعاً' },
    { slug: 'clothing', name: 'ملابس', subtitle: 'شنط وإكسسوارات وأدوات عملية', image: '/images/campaigns/cat-clothing.jpg', badge: 'تريند 🔥' },
    { slug: 'health-beauty', name: 'الصحة والجمال', subtitle: 'عناية بالبشرة والشعر واللياقة', image: '/images/campaigns/cat-beauty.jpg', badge: 'جديد ✨' },
    { slug: 'home', name: 'المنزل', subtitle: 'أدوات مطبخ وتنظيم ذكية', image: '/images/campaigns/cat-home.jpg', badge: 'عروض 🔥' },
    { slug: 'entertainment', name: 'منتجات ترفيهية', subtitle: 'ألعاب أطفال وهدايا ورحلات', image: '/images/campaigns/cat-entertainment.jpg', badge: 'هدايا 🎮' },
];

const visualCategoryCards = computed(() => {
    return categoryVisualPresets.map(preset => {
        const match = store.categories.find(
            c => c.slug === preset.slug || c.name?.includes(preset.name)
        );
        return {
            ...preset,
            slug: match?.slug || preset.slug,
            name: match?.name || preset.name,
            count: match?.products_count ?? 0,
        };
    });
});

// Panda Special Offers & Weekly Picks (real data, no fake countdown or fake % sold)
const specialOffers = computed(() => {
    const pool = store.featuredProducts.length ? store.featuredProducts : products.value;
    return [...pool]
        .sort((a, b) => discountPct(b) - discountPct(a))
        .slice(0, 4);
});

const weeklyPicks = computed(() => {
    if (store.weeklyPicks.length) {
        return store.weeklyPicks.slice(0, 4);
    }
    const pool = store.featuredProducts.length ? store.featuredProducts : products.value;
    const offerIds = new Set(specialOffers.value.map(p => p.id));
    const rest = pool.filter(p => !offerIds.has(p.id));
    return (rest.length >= 4 ? rest : pool).slice(0, 4);
});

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
    const targetPath = slug ? `/category/${encodeURIComponent(slug)}` : '/';
    if (window.location.pathname !== targetPath) {
        window.history.pushState({}, '', targetPath);
    }
    const cat = store.categories.find(c => c.slug === slug);
    updatePageMeta({
        title: cat
            ? `تسوق ${cat.name} أونلاين في مصر — الدفع عند الاستلام | باندا`
            : 'باندا مصر | PANDA — تسوق أونلاين الدفع عند الاستلام ومعاينة قبل الدفع',
        description: cat
            ? `اكتشف ${cat.products_count || ''} منتج في قسم ${cat.name} على متجر باندا مصر مع الدفع عند الاستلام والمعاينة قبل الدفع.`
            : 'متجر باندا مصر الإلكتروني — تسوق أونلاين بالدفع عند الاستلام ومعاينة كاملة قبل الدفع وشحن سريع لجميع محافظات مصر.',
        path: targetPath,
    });
    resetAndFetch();
}

function selectVisualCategory(slug) {
    selectTopCategory(slug);
    scrollToCatalog();
}

function selectSubCategory(slug) {
    store.selectedCategory = slug;
    const targetPath = slug ? `/category/${encodeURIComponent(slug)}` : '/';
    if (window.location.pathname !== targetPath) {
        window.history.pushState({}, '', targetPath);
    }
    updatePageMeta({ path: targetPath });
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
    if (window.location.pathname !== '/') {
        window.history.pushState({}, '', '/');
    }
    updatePageMeta({
        title: 'باندا مصر | PANDA — تسوق أونلاين الدفع عند الاستلام ومعاينة قبل الدفع',
        path: '/',
    });
    resetAndFetch();
}

function quickAdd(p) {
    const cleanVars = getDisplayVariants(p);
    const firstVariant = cleanVars.length ? cleanVars[0].label : null;
    addToCart(p, 1, firstVariant);
    store.cartOpen = true;
}

function scrollToSection(id) {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}

function scrollToCatalog() {
    document.getElementById('catalog-section')?.scrollIntoView({ behavior: 'smooth' });
}

function copyPromoCode(code) {
    navigator.clipboard?.writeText(code).catch(() => {});
    notify(`تم نسخ كود الخصم ${code} ✅ استخدمه عند الطلب لخصم 10%`, 'success');
}

let searchTimer = null;
watch(() => store.searchQuery, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(resetAndFetch, 260);
});

watch(() => store.route.params?.category, (catSlug) => {
    const next = catSlug || '';
    if (store.selectedCategory !== next) {
        store.selectedCategory = next;
        selectedTopSlug.value = next;
        resetAndFetch();
    }
});

onMounted(() => {
    if (store.route.params?.category) {
        selectedTopSlug.value = store.route.params.category;
        store.selectedCategory = store.route.params.category;
    }
    fetchProducts(false);
    sliderTimer = setInterval(() => {
        if (!pauseSlider.value) nextSlide();
    }, 5500);
});

onUnmounted(() => {
    clearInterval(sliderTimer);
});
</script>
