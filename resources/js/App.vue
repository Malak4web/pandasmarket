<template>
    <div :class="{ 'is-mobile-app': isMobileShell }">
        <!-- =====================================================
             DEDICATED NATIVE MOBILE APP SHELL (<= 768px)
             ===================================================== -->
        <MobileAppHeader v-if="isMobileShell" />

        <!-- =====================================================
             DESKTOP HEADER & ANNOUNCEMENT BAR (> 768px or Admin)
             ===================================================== -->
        <template v-else>
            <!-- Top Announcement Bar -->
            <div class="announcement-bar">
                🚚 شحن سريع لجميع محافظات مصر • 💵 الدفع عند الاستلام مع المعاينة • 🎁 شحن مجاني للطلبات فوق {{ formatEGP(store.storeInfo.free_shipping_threshold) }} •
                <button type="button" class="coupon-chip" @click="copyCoupon('PANDA10')" title="اضغط لنسخ كود الخصم">
                    🏷️ كود خصم 10%: <strong>PANDA10</strong> 📋
                </button>
            </div>

            <!-- Sticky Desktop Header -->
            <header class="site-header">
                <div class="container header-inner">
                    <div class="brand" @click="goHome">
                        <img
                            src="/images/brand/panda-3d-ar-dark.png"
                            alt="باندا — PANDA"
                            class="brand-logo-3d"
                        />
                        <div class="brand-tagline">
                            على ذوقك،<br />في سلة واحدة.
                        </div>
                    </div>

                    <div class="header-search" v-if="store.route.name === 'home'">
                        <span class="search-ico">🔍</span>
                        <input
                            v-model="store.searchQuery"
                            type="search"
                            placeholder="ابحث عن أي منتج (ساعة، دفاية، جاكيت، كبة...)"
                        />
                    </div>

                    <div class="header-actions">
                        <button class="btn btn-soft btn-sm" @click="navigate('/track')">📦 تتبع طلبك</button>
                        <button class="cart-btn" @click="store.cartOpen = true">
                            <span>🛒</span>
                            <span>السلة</span>
                            <span class="cart-badge">{{ cartCount }}</span>
                        </button>
                    </div>
                </div>
            </header>
        </template>

        <!-- Main Route View -->
        <main>
            <template v-if="store.route.name === 'home'">
                <MobileStorefront v-if="isMobileShell" />
                <StorefrontView v-else />
            </template>
            <ProductLandingView v-else-if="store.route.name === 'product'" :slug="store.route.params.slug" />
            <TrackOrderView v-else-if="store.route.name === 'track'" />
            <AdminTaagerView v-else-if="store.route.name === 'admin'" />
        </main>

        <!-- Desktop Footer (hidden on Mobile App Shell) -->
        <footer v-if="!isMobileShell" class="site-footer">
            <div class="container" style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:20px; align-items:center;">
                <div>
                    <img
                        src="/images/brand/panda-3d-ar-light.png"
                        alt="باندا — PANDA"
                        class="footer-logo-3d"
                    />
                    <p style="font-size:13.5px; color:var(--brand-cream); font-weight:700; margin-top:4px;">
                        على ذوقك، في سلة واحدة. • One cart. Your style.
                    </p>
                    <p style="font-size:12.5px; opacity:0.72; margin-top:4px;">
                        متجر باندا الإلكتروني — شحن سريع لجميع محافظات مصر والدفع عند الاستلام مع المعاينة.
                    </p>
                </div>
                <div style="display:flex; gap:18px; font-size:14px;">
                    <a href="#" @click.prevent="goHome">الرئيسية</a>
                    <a href="#" @click.prevent="navigate('/track')">تتبع الطلب</a>
                </div>
            </div>
        </footer>

        <!-- Dedicated Mobile App Bottom Nav & 1-Tap Quick-Order Sheet -->
        <MobileBottomNav v-if="isMobileShell && store.route.name !== 'product'" />
        <MobileQuickOrderSheet v-if="isMobileShell" />

        <!-- Cart Drawer -->
        <CartDrawer />

        <!-- Live Egyptian Social Proof Popup (Desktop) -->
        <div v-if="socialProof && !isMobileShell && store.route.name !== 'admin'" class="social-proof-popup">
            <div style="font-size:24px;">🛍️</div>
            <div>
                <strong>{{ socialProof.name }} من {{ socialProof.city }}</strong>
                <div style="color:var(--muted);">طلب {{ socialProof.product }} منذ {{ socialProof.mins }} دقائق ✅</div>
            </div>
        </div>

        <!-- Toast Notifications -->
        <div class="toast-stack">
            <div v-for="t in store.toasts" :key="t.id" class="toast-msg" :class="t.type">
                {{ t.message }}
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { store, cartCount, navigate, notify, bootstrapShop, formatEGP } from './store';
import StorefrontView from './components/StorefrontView.vue';
import ProductLandingView from './components/ProductLandingView.vue';
import CartDrawer from './components/CartDrawer.vue';
import TrackOrderView from './components/TrackOrderView.vue';
import AdminTaagerView from './components/AdminTaagerView.vue';
import MobileAppHeader from './components/mobile/MobileAppHeader.vue';
import MobileBottomNav from './components/mobile/MobileBottomNav.vue';
import MobileStorefront from './components/mobile/MobileStorefront.vue';
import MobileQuickOrderSheet from './components/mobile/MobileQuickOrderSheet.vue';

const isMobileShell = computed(() => store.isMobile && store.route.name !== 'admin');

const socialProof = ref(null);
const sampleBuyers = [
    { name: 'محمود ع.', city: 'القاهرة' },
    { name: 'سارة م.', city: 'الإسكندرية' },
    { name: 'كريم هـ.', city: 'الجيزة' },
    { name: 'نورهان ط.', city: 'المنصورة' },
    { name: 'أحمد س.', city: 'طنطا' },
];

let spTimer = null;

function showNextSocialProof() {
    if (!store.featuredProducts.length) return;
    const b = sampleBuyers[Math.floor(Math.random() * sampleBuyers.length)];
    const p = store.featuredProducts[Math.floor(Math.random() * store.featuredProducts.length)];
    socialProof.value = {
        name: b.name,
        city: b.city,
        product: p.title.slice(0, 32) + '...',
        mins: 2 + Math.floor(Math.random() * 14),
    };
    setTimeout(() => {
        socialProof.value = null;
    }, 5500);
}

function goHome() {
    store.selectedCategory = '';
    store.searchQuery = '';
    navigate('/');
}

function copyCoupon(code) {
    navigator.clipboard?.writeText(code).catch(() => {});
    notify(`تم نسخ كود الخصم ${code} ✅ استخدمه عند الطلب لخصم 10%`, 'success');
}

onMounted(() => {
    bootstrapShop();
    spTimer = setInterval(showNextSocialProof, 18000);
});

onUnmounted(() => clearInterval(spTimer));
</script>
