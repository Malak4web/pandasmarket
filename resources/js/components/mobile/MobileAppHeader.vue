<template>
    <div class="m-header-wrap">
        <!-- Top Native App Bar -->
        <header class="m-app-bar">
            <div class="m-brand-row" @click="goHome">
                <img src="/images/brand/panda-3d-ar-dark.png" alt="باندا" class="m-logo-3d" />
                <div class="m-location-pill">
                    <span>📍</span>
                    <span>التوصيل لكل مصر</span>
                </div>
            </div>

            <div class="m-bar-actions">
                <button
                    type="button"
                    class="m-coupon-pill"
                    @click="copyPromo('PANDA10')"
                    title="انسخ كود الخصم"
                >
                    <span>🏷️</span>
                    <span>PANDA10</span>
                </button>
                <button
                    type="button"
                    class="m-icon-btn"
                    @click="store.cartOpen = true"
                    aria-label="السلة"
                >
                    <span>🛒</span>
                    <span v-if="cartCount > 0" class="m-badge-dot">{{ cartCount }}</span>
                </button>
            </div>
        </header>

        <!-- Native Search Bar Trigger (on Home) -->
        <div v-if="store.route.name === 'home'" class="m-search-strip">
            <button type="button" class="m-search-trigger" @click="openSearch">
                <span class="m-search-ico">🔍</span>
                <span class="m-search-placeholder">
                    {{ store.searchQuery ? `بحث: ${store.searchQuery}` : 'ابحث عن ساعة، دفاية، جاكيت، كبة...' }}
                </span>
                <span v-if="store.searchQuery" class="m-search-clear" @click.stop="clearSearch">✕</span>
                <span v-else class="m-search-tag">توصيل سريع</span>
            </button>
        </div>

        <!-- Full-Screen Native Search Sheet -->
        <div v-if="store.mobileSearchOpen" class="m-search-sheet">
            <div class="m-search-sheet-head">
                <button type="button" class="m-back-btn" @click="store.mobileSearchOpen = false">→</button>
                <div class="m-search-input-wrap">
                    <span>🔍</span>
                    <input
                        ref="searchInputEl"
                        v-model="localQuery"
                        type="search"
                        placeholder="بتدور على إيه النهاردة؟"
                        @keydown.enter="applySearch"
                    />
                    <button v-if="localQuery" type="button" @click="localQuery = ''">✕</button>
                </div>
                <button type="button" class="btn btn-primary btn-sm" @click="applySearch">بحث</button>
            </div>

            <div class="m-search-sheet-body">
                <div class="m-sheet-label">🔥 الأكثر بحثاً الآن في مصر</div>
                <div class="m-trending-chips">
                    <button
                        v-for="term in trendingTerms"
                        :key="term"
                        type="button"
                        class="m-trend-chip"
                        @click="pickTerm(term)"
                    >
                        <span>⚡</span> {{ term }}
                    </button>
                </div>

                <div class="m-sheet-label" style="margin-top:20px;">🛍️ تصفح سريع بالأقسام</div>
                <div class="m-quick-cat-list">
                    <button
                        v-for="c in quickCats"
                        :key="c.slug"
                        type="button"
                        class="m-quick-cat-row"
                        @click="pickCat(c.slug)"
                    >
                        <img :src="c.image" :alt="c.name" />
                        <div>
                            <strong>{{ c.name }}</strong>
                            <span>{{ c.sub }}</span>
                        </div>
                        <span class="m-chevron">‹</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, nextTick } from 'vue';
import { store, cartCount, navigate, notify } from '../../store';

const localQuery = ref(store.searchQuery || '');
const searchInputEl = ref(null);

const trendingTerms = ['ساعة ذكية', 'جاكيت الشبح', 'دفاية', 'كبة ستانلس', 'سماعة', 'فرشاة شعر', 'جهاز ألعاب'];

const quickCats = [
    { slug: 'electronics', name: 'إلكترونيات', sub: 'ساعات ذكية وسماعات ANC', image: '/images/campaigns/cat-electronics.jpg' },
    { slug: 'clothing', name: 'ملابس', sub: 'جاكيتات وموديلات شتوية', image: '/images/campaigns/cat-clothing.jpg' },
    { slug: 'health-beauty', name: 'الصحة والجمال', sub: 'فرش تصفيف وعناية', image: '/images/campaigns/cat-beauty.jpg' },
    { slug: 'home', name: 'المنزل', sub: 'دفايات وأدوات مطبخ ذكية', image: '/images/campaigns/cat-home.jpg' },
    { slug: 'entertainment', name: 'منتجات ترفيهية', sub: 'ألعاب ريترو وهدايا 4K', image: '/images/campaigns/cat-entertainment.jpg' },
];

function goHome() {
    store.selectedCategory = '';
    store.searchQuery = '';
    navigate('/');
}

function openSearch() {
    localQuery.value = store.searchQuery;
    store.mobileSearchOpen = true;
    nextTick(() => searchInputEl.value?.focus());
}

function applySearch() {
    store.searchQuery = localQuery.value.trim();
    store.mobileSearchOpen = false;
    if (store.route.name !== 'home') navigate('/');
    setTimeout(() => {
        document.getElementById('m-catalog-anchor')?.scrollIntoView({ behavior: 'smooth' });
    }, 100);
}

function clearSearch() {
    store.searchQuery = '';
    localQuery.value = '';
}

function pickTerm(term) {
    localQuery.value = term;
    applySearch();
}

function pickCat(slug) {
    store.selectedCategory = slug;
    store.searchQuery = '';
    store.mobileSearchOpen = false;
    if (store.route.name !== 'home') navigate('/');
    setTimeout(() => {
        document.getElementById('m-catalog-anchor')?.scrollIntoView({ behavior: 'smooth' });
    }, 100);
}

function copyPromo(code) {
    navigator.clipboard?.writeText(code).catch(() => {});
    notify(`تم نسخ كود الخصم ${code} ✅ خصم 10% فوري`, 'success');
}
</script>
