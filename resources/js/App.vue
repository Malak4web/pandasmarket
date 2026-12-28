<template>
    <div>
        <!-- Top Announcement Bar -->
        <div class="announcement-bar">
            🚚 شحن سريع لجميع محافظات مصر • 💵 الدفع عند الاستلام مع المعاينة • 🎁 شحن مجاني للطلبات فوق {{ formatEGP(store.storeInfo.free_shipping_threshold) }} • كوبون خصم: <strong>PANDA10</strong>
        </div>

        <!-- Sticky Header -->
        <header class="site-header">
            <div class="container header-inner">
                <div class="brand" @click="goHome">
                    <div class="brand-logo">🐼</div>
                    <div>
                        <div class="brand-title">باندا شوب</div>
                        <div class="brand-sub">Panda Shop Egypt 🇪🇬</div>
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
                    <button class="btn btn-outline btn-sm" @click="navigate('/admin')">⚙️ الإدارة / Taager</button>
                    <button class="cart-btn" @click="store.cartOpen = true">
                        <span>🛒</span>
                        <span>السلة</span>
                        <span class="cart-badge">{{ cartCount }}</span>
                    </button>
                </div>
            </div>
        </header>

        <!-- Main Route View -->
        <main>
            <StorefrontView v-if="store.route.name === 'home'" />
            <ProductLandingView v-else-if="store.route.name === 'product'" :slug="store.route.params.slug" />
            <TrackOrderView v-else-if="store.route.name === 'track'" />
            <AdminTaagerView v-else-if="store.route.name === 'admin'" />
        </main>

        <!-- Footer -->
        <footer style="background:#0f172a; color:#cbd5e1; padding:34px 0; margin-top:40px;">
            <div class="container" style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:18px; align-items:center;">
                <div>
                    <strong style="color:#fff; font-size:18px;">🐼 باندا شوب — Panda Shop Egypt</strong>
                    <p style="font-size:13px; margin-top:4px;">متجر إلكتروني سريع مربوط مباشرة بـ Taager Egypt API لتغطية جميع محافظات مصر.</p>
                </div>
                <div style="display:flex; gap:12px; font-size:13px;">
                    <a href="#" @click.prevent="goHome">الرئيسية</a>
                    <a href="#" @click.prevent="navigate('/track')">تتبع الطلب</a>
                    <a href="#" @click.prevent="navigate('/admin')">لوحة الربط مع تاجر</a>
                </div>
            </div>
        </footer>

        <!-- Cart Drawer -->
        <CartDrawer />

        <!-- Live Egyptian Social Proof Popup -->
        <div v-if="socialProof && store.route.name !== 'admin'" class="social-proof-popup">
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
import { ref, onMounted, onUnmounted } from 'vue';
import { store, cartCount, navigate, bootstrapShop, formatEGP } from './store';
import StorefrontView from './components/StorefrontView.vue';
import ProductLandingView from './components/ProductLandingView.vue';
import CartDrawer from './components/CartDrawer.vue';
import TrackOrderView from './components/TrackOrderView.vue';
import AdminTaagerView from './components/AdminTaagerView.vue';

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

onMounted(() => {
    bootstrapShop();
    spTimer = setInterval(showNextSocialProof, 18000);
});

onUnmounted(() => clearInterval(spTimer));
</script>
