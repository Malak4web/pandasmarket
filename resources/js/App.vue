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
            <InfoPageView v-else-if="store.route.name === 'page'" :page="store.route.params.page" />
            <AdminDashboardView v-else-if="store.route.name === 'admin'" />
        </main>

        <!-- Desktop Footer (hidden on Mobile App Shell) -->
        <footer v-if="!isMobileShell" class="site-footer">
            <div class="container footer-grid">
                <div>
                    <img
                        src="/images/brand/panda-3d-ar-light.png"
                        alt="باندا — PANDA"
                        class="footer-logo-3d"
                    />
                    <p style="font-size:14px; color:var(--brand-cream); font-weight:800; margin-top:4px;">
                        على ذوقك، في سلة واحدة. • One cart. Your style.
                    </p>
                    <p style="font-size:13px; opacity:0.78; margin-top:6px; max-width:340px; line-height:1.7;">
                        متجر باندا الإلكتروني — أسعار واضحة بدون مفاجآت، معاينة كاملة قبل الدفع، وشحن سريع لجميع محافظات مصر.
                    </p>
                </div>

                <div>
                    <h4 class="footer-heading">عن باندا</h4>
                    <ul class="footer-links">
                        <li><a href="/" @click.prevent="goHome">الرئيسية</a></li>
                        <li><a href="/about" @click.prevent="navigate('/about')">من نحن</a></li>
                        <li><a href="/faq" @click.prevent="navigate('/faq')">الأسئلة الشائعة</a></li>
                        <li><a href="/track" @click.prevent="navigate('/track')">تتبع شحنتك</a></li>
                        <li><a href="/contact" @click.prevent="navigate('/contact')">خدمة العملاء والمساعدة</a></li>
                    </ul>
                </div>

                <div>
                    <h4 class="footer-heading">السياسات والضمان</h4>
                    <ul class="footer-links">
                        <li><a href="/returns" @click.prevent="navigate('/returns')">سياسة الاستبدال والاسترجاع (14 يوم)</a></li>
                        <li><a href="/shipping" @click.prevent="navigate('/shipping')">سياسة الشحن والتوصيل</a></li>
                        <li><a href="/privacy" @click.prevent="navigate('/privacy')">سياسة الخصوصية</a></li>
                    </ul>
                </div>

                <div>
                    <h4 class="footer-heading">تتبع طلبك بسهولة</h4>
                    <p style="font-size:13px; opacity:0.8; margin-bottom:12px;">
                        تابع حالة شحنتك لحظة بلحظة برقم الطلب أو رقم الموبايل من صفحة تتبع الطلبات.
                    </p>
                    <button
                        type="button"
                        class="btn btn-primary btn-sm"
                        @click="navigate('/track')"
                    >
                        📦 تتبع طلبك الآن
                    </button>
                </div>
            </div>
            <div class="container footer-bottom">
                <span>© {{ new Date().getFullYear() }} باندا مصر (Panda Market) — جميع الحقوق محفوظة</span>
                <span>💵 الدفع عند الاستلام • ✅ معاينة قبل الدفع • 🛡️ ضمان 14 يوم</span>
            </div>
        </footer>

        <!-- Dedicated Mobile App Bottom Nav & 1-Tap Quick-Order Sheet -->
        <MobileBottomNav v-if="isMobileShell && store.route.name !== 'product'" />
        <MobileQuickOrderSheet v-if="isMobileShell" />

        <!-- Cart Drawer -->
        <CartDrawer />

        <!-- Toast Notifications -->
        <div class="toast-stack">
            <div v-for="t in store.toasts" :key="t.id" class="toast-msg" :class="t.type">
                {{ t.message }}
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, watch, onMounted } from 'vue';
import { store, cartCount, navigate, notify, bootstrapShop, formatEGP } from './store';
import StorefrontView from './components/StorefrontView.vue';
import ProductLandingView from './components/ProductLandingView.vue';
import CartDrawer from './components/CartDrawer.vue';
import TrackOrderView from './components/TrackOrderView.vue';
import InfoPageView from './components/InfoPageView.vue';
import AdminDashboardView from './components/AdminDashboardView.vue';
import MobileAppHeader from './components/mobile/MobileAppHeader.vue';
import MobileBottomNav from './components/mobile/MobileBottomNav.vue';
import MobileStorefront from './components/mobile/MobileStorefront.vue';
import MobileQuickOrderSheet from './components/mobile/MobileQuickOrderSheet.vue';

const isMobileShell = computed(() => store.isMobile && store.route.name !== 'admin');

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
});

watch(
    () => Boolean(store.cartOpen || store.mobileCategoriesOpen || store.mobileSearchOpen || store.quickOrderProduct),
    (locked) => {
        document.body.style.overflow = locked ? 'hidden' : '';
    }
);
</script>
