<template>
    <div>
        <!-- Native Glassmorphic Bottom Tab Bar -->
        <nav class="m-bottom-nav" aria-label="التنقل السريع">
            <button
                type="button"
                class="m-tab"
                :class="{ active: store.route.name === 'home' && !store.mobileCategoriesOpen && !store.cartOpen }"
                @click="goTabHome"
            >
                <span class="m-tab-ico">🏠</span>
                <span class="m-tab-lbl">الرئيسية</span>
            </button>

            <button
                type="button"
                class="m-tab"
                :class="{ active: store.mobileCategoriesOpen }"
                @click="store.mobileCategoriesOpen = !store.mobileCategoriesOpen"
            >
                <span class="m-tab-ico">🗂️</span>
                <span class="m-tab-lbl">الأقسام</span>
            </button>

            <button
                type="button"
                class="m-tab m-tab-hot"
                @click="jumpToFlash"
            >
                <span class="m-tab-hot-orb">🔥</span>
                <span class="m-tab-lbl">العروض</span>
            </button>

            <button
                type="button"
                class="m-tab"
                :class="{ active: store.route.name === 'track' }"
                @click="goTabTrack"
            >
                <span class="m-tab-ico">📦</span>
                <span class="m-tab-lbl">طلباتي</span>
            </button>

            <button
                type="button"
                class="m-tab"
                :class="{ active: store.cartOpen }"
                @click="openCart"
            >
                <span class="m-tab-ico">
                    🛒
                    <span v-if="cartCount > 0" class="m-tab-badge">{{ cartCount }}</span>
                </span>
                <span class="m-tab-lbl">السلة</span>
            </button>
        </nav>

        <!-- Native Categories Bottom Sheet -->
        <div
            v-if="store.mobileCategoriesOpen"
            class="m-sheet-backdrop"
            @click.self="store.mobileCategoriesOpen = false"
        >
            <div class="m-bottom-sheet">
                <div class="m-sheet-handle"></div>
                <div class="m-sheet-head">
                    <h3>🛍️ تصفح أقسام باندا</h3>
                    <button type="button" class="m-sheet-close" @click="store.mobileCategoriesOpen = false">✕</button>
                </div>

                <div class="m-sheet-cats-grid">
                    <button
                        type="button"
                        class="m-sheet-cat-tile"
                        :class="{ active: !store.selectedCategory }"
                        @click="chooseCategory('')"
                    >
                        <div class="m-sheet-cat-thumb m-all-thumb">
                            <img src="/images/brand/panda-3d-mark.png" alt="الكل" />
                        </div>
                        <strong>كل المنتجات</strong>
                        <span>{{ store.storeInfo.total_products || 'الكل' }}</span>
                    </button>

                    <button
                        v-for="cat in visualCats"
                        :key="cat.slug"
                        type="button"
                        class="m-sheet-cat-tile"
                        :class="{ active: store.selectedCategory === cat.slug }"
                        @click="chooseCategory(cat.slug)"
                    >
                        <div class="m-sheet-cat-thumb">
                            <img :src="cat.image" :alt="cat.name" />
                        </div>
                        <strong>{{ cat.name }}</strong>
                        <span>{{ cat.count > 0 ? `${cat.count} منتج` : cat.sub }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { store, cartCount, navigate } from '../../store';

const presets = [
    { slug: 'electronics', name: 'إلكترونيات', sub: 'ساعات وسماعات', image: '/images/campaigns/cat-electronics.jpg' },
    { slug: 'clothing', name: 'ملابس', sub: 'موديلات شتوية', image: '/images/campaigns/cat-clothing.jpg' },
    { slug: 'health-beauty', name: 'الصحة والجمال', sub: 'عناية وتصفيف', image: '/images/campaigns/cat-beauty.jpg' },
    { slug: 'home', name: 'المنزل', sub: 'أجهزة ذكية', image: '/images/campaigns/cat-home.jpg' },
    { slug: 'entertainment', name: 'ترفيه وألعاب', sub: 'هدايا و4K', image: '/images/campaigns/cat-entertainment.jpg' },
];

const visualCats = computed(() =>
    presets.map(p => {
        const match = store.categories.find(c => c.slug === p.slug || c.name?.includes(p.name));
        return {
            ...p,
            slug: match?.slug || p.slug,
            name: match?.name || p.name,
            count: match?.products_count ?? 0,
        };
    })
);

function goTabHome() {
    store.mobileCategoriesOpen = false;
    store.cartOpen = false;
    navigate('/');
}

function goTabTrack() {
    store.mobileCategoriesOpen = false;
    store.cartOpen = false;
    navigate('/track');
}

function openCart() {
    store.mobileCategoriesOpen = false;
    store.cartOpen = true;
}

function jumpToFlash() {
    store.mobileCategoriesOpen = false;
    store.cartOpen = false;
    if (store.route.name !== 'home') {
        navigate('/');
    }
    setTimeout(() => {
        const target = document.getElementById('m-flash-anchor') || document.getElementById('m-catalog-anchor');
        target?.scrollIntoView({ behavior: 'smooth' });
    }, 120);
}

function chooseCategory(slug) {
    store.selectedCategory = slug;
    store.mobileCategoriesOpen = false;
    if (store.route.name !== 'home') navigate('/');
    setTimeout(() => {
        document.getElementById('m-catalog-anchor')?.scrollIntoView({ behavior: 'smooth' });
    }, 120);
}
</script>
