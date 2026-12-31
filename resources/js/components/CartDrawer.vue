<template>
    <div v-if="store.cartOpen" class="overlay" @click.self="store.cartOpen = false">
        <div class="drawer">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:14px;">
                <h2 style="font-size:18px; font-weight:900; line-height:1.3;">🛒 سلة التسوق ({{ cartCount }})</h2>
                <button class="btn btn-soft btn-sm" style="flex-shrink:0;" @click="store.cartOpen = false">✕ إغلاق</button>
            </div>

            <!-- Free Shipping Progress Bar -->
            <div style="background:var(--surface-soft); padding:12px; border-radius:14px; margin-bottom:14px;">
                <div style="font-size:13px; font-weight:800;">
                    <span v-if="remainingForFreeShipping > 0">
                        🚚 أضف منتجات بقيمة <strong style="color:var(--primary-dark);">{{ formatEGP(remainingForFreeShipping) }}</strong> للحصول على <strong>شحن مجاني</strong>!
                    </span>
                    <span v-else style="color:var(--success);">
                        🎉 مبروك! حصلت على شحن مجاني بالكامل لجميع محافظات مصر!
                    </span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" :style="{ width: freeShipPct + '%' }"></div>
                </div>
            </div>

            <!-- Empty State with Panda Mascot -->
            <div v-if="store.cart.length === 0" style="text-align:center; padding:36px 14px; color:var(--muted);">
                <img
                    src="/images/brand/panda-3d-avatar.png"
                    alt="سلة باندا فاضية"
                    style="width:108px; height:108px; border-radius:50%; margin:0 auto 14px; border:3px solid var(--brand-orange); box-shadow:var(--shadow-md); object-fit:cover;"
                />
                <p style="font-size:18px; font-weight:900; margin-bottom:6px; color:var(--ink);">سلة باندا مستنية اختياراتك! 🐼</p>
                <p style="font-size:13.5px; margin-bottom:18px; line-height:1.6;">
                    تصفح عروض باندا الخاصة واختيارات الأسبوع — الدفع عند الاستلام بعد المعاينة الكاملة.
                </p>
                <div style="display:flex; flex-direction:column; gap:8px; max-width:260px; margin:0 auto;">
                    <button class="btn btn-primary btn-block" @click="store.cartOpen = false">🎁 استكشف عروض باندا</button>
                    <button class="btn btn-soft btn-block" @click="store.cartOpen = false; navigate('/track')">📦 تتبع طلب سابق</button>
                </div>
            </div>

            <template v-else>
                <!-- Cart Items -->
                <div style="display:flex; flex-direction:column; gap:10px; margin-bottom:16px;">
                    <div
                        v-for="(item, idx) in store.cart"
                        :key="idx"
                        style="display:flex; gap:10px; align-items:center; border:1px solid var(--border); border-radius:14px; padding:10px;"
                    >
                        <img :src="item.primary_image" style="width:60px; height:60px; border-radius:10px; object-fit:cover; flex-shrink:0;" />
                        <div style="flex:1; min-width:0;">
                            <div style="font-weight:800; font-size:13px; line-height:1.4; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;">
                                {{ item.title }}
                            </div>
                            <div v-if="item.variant_label" style="font-size:11.5px; color:var(--muted);">{{ item.variant_label }}</div>
                            <div style="font-weight:900; color:var(--primary-dark); font-size:14px;">{{ formatEGP(item.unit_price) }}</div>
                        </div>
                        <div style="display:flex; align-items:center; gap:6px;">
                            <button class="btn btn-soft btn-sm" @click="updateCartQty(idx, -1)">-</button>
                            <strong>{{ item.quantity }}</strong>
                            <button class="btn btn-soft btn-sm" @click="updateCartQty(idx, 1)">+</button>
                            <button class="btn btn-soft btn-sm" style="color:var(--danger);" @click="removeCartItem(idx)">🗑</button>
                        </div>
                    </div>
                </div>

                <!-- Smart Cart Cross-Sell -->
                <div v-if="crossSells.length" style="background:var(--brand-cream); border:1px solid var(--border); border-radius:14px; padding:12px; margin-bottom:16px;">
                    <div style="font-size:13px; font-weight:900; color:var(--brand-charcoal); margin-bottom:8px;">
                        🔥 أكمل طلبك بخصم خاص فوري:
                    </div>
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <div v-for="cs in crossSells.slice(0, 2)" :key="cs.id" style="display:flex; align-items:center; gap:8px; background:#fff; padding:8px; border-radius:10px;">
                            <img :src="cs.primary_image" style="width:44px; height:44px; border-radius:8px; object-fit:cover;" />
                            <div style="flex:1; min-width:0;">
                                <div style="font-size:12.5px; font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ cs.title }}</div>
                                <strong style="font-size:13px; color:var(--primary-dark);">{{ formatEGP(cs.offer_price) }}</strong>
                                <span v-if="cs.original_price > cs.offer_price" style="font-size:11px; color:var(--muted); text-decoration:line-through; margin-right:5px;">{{ formatEGP(cs.original_price) }}</span>
                            </div>
                            <button class="btn btn-accent btn-sm" @click="addToCart(cs, 1, null, cs.offer_price, cs.discount_percent || 0)">+ أضف</button>
                        </div>
                    </div>
                </div>

                <!-- Fast 1-Step Cart Checkout Form -->
                <form @submit.prevent="submitCartOrder" style="border-top:1px solid var(--border); padding-top:14px;">
                    <h3 style="font-size:15px; font-weight:900; margin-bottom:10px;">⚡ إتمام الطلب السريع (الدفع عند الاستلام)</h3>
                    <div class="form-group">
                        <input v-model="form.customer_name" class="form-control" placeholder="الاسم بالكامل *" required />
                    </div>
                    <div class="form-group">
                        <input v-model="form.customer_phone" class="form-control" placeholder="رقم الموبايل (01xxxxxxxxx) *" required />
                    </div>
                    <div class="form-group">
                        <select v-model="form.governorate_id" class="form-control" required>
                            <option value="" disabled>اختر المحافظة *</option>
                            <option v-for="g in store.governorates" :key="g.id" :value="g.id">
                                {{ g.name }} ({{ formatEGP(g.shipping_fee) }})
                            </option>
                        </select>
                    </div>
                    <div class="form-group">
                        <input v-model="form.address" class="form-control" placeholder="العنوان بالتفصيل *" required />
                    </div>

                    <div class="summary-box">
                        <div class="summary-row">
                            <span>المجموع الفرعي</span>
                            <strong>{{ formatEGP(cartSubtotal) }}</strong>
                        </div>
                        <div class="summary-row">
                            <span>الشحن</span>
                            <strong :style="{ color: shippingFee === 0 ? 'var(--success)' : '' }">
                                {{ shippingFee === 0 ? 'مجاني 🎉' : formatEGP(shippingFee) }}
                            </strong>
                        </div>
                        <div class="summary-row summary-total">
                            <span>الإجمالي عند الاستلام</span>
                            <span>{{ formatEGP(cartSubtotal + shippingFee) }}</span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-cta btn-block" :disabled="submitting">
                        {{ submitting ? 'جاري تسجيل الطلب...' : `✅ تأكيد الطلب — ${formatEGP(cartSubtotal + shippingFee)}` }}
                    </button>
                </form>
            </template>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import {
    store, cartCount, cartSubtotal, addToCart, updateCartQty,
    removeCartItem, clearCart, apiRequest, notify, navigate, formatEGP,
} from '../store';

const crossSells = ref([]);
const submitting = ref(false);
const form = ref({
    customer_name: '',
    customer_phone: '',
    governorate_id: '',
    address: '',
});

const threshold = computed(() => Number(store.storeInfo.free_shipping_threshold || 999));
const remainingForFreeShipping = computed(() => Math.max(0, threshold.value - cartSubtotal.value));
const freeShipPct = computed(() => Math.min(100, Math.round((cartSubtotal.value / threshold.value) * 100)));

const selectedGov = computed(() => store.governorates.find(g => g.id === Number(form.value.governorate_id)));
const shippingFee = computed(() => {
    if (remainingForFreeShipping.value <= 0) return 0;
    return Number(selectedGov.value?.shipping_fee ?? 95);
});

async function loadCrossSells() {
    const ids = store.cart.map(i => i.product_id);
    const params = new URLSearchParams();
    ids.forEach(id => params.append('exclude[]', id));
    try {
        const res = await apiRequest('/api/cart/cross-sells?' + params.toString());
        crossSells.value = res.items || [];
    } catch {
        crossSells.value = [];
    }
}

async function submitCartOrder() {
    submitting.value = true;
    try {
        const res = await apiRequest('/api/orders', {
            method: 'POST',
            body: JSON.stringify({
                ...form.value,
                items: store.cart.map(i => ({
                    product_id: i.product_id,
                    quantity: i.quantity,
                    variant_label: i.variant_label,
                    discount_percent: i.discount_percent || 0,
                })),
            }),
        });
        clearCart();
        store.cartOpen = false;
        notify(`تم تسجيل طلبك رقم ${res.order.order_number} بنجاح! 🎉`, 'success');
        navigate('/track?q=' + encodeURIComponent(res.order.order_number));
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        submitting.value = false;
    }
}

watch(() => store.cartOpen, (open) => {
    if (open) {
        if (!form.value.governorate_id && store.governorates.length) {
            form.value.governorate_id = store.governorates[0].id;
        }
        loadCrossSells();
    }
});
</script>
