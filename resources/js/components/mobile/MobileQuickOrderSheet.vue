<template>
    <div
        v-if="product"
        class="m-sheet-backdrop"
        @click.self="closeSheet"
    >
        <div class="m-bottom-sheet m-quick-sheet">
            <div class="m-sheet-handle"></div>

            <!-- Header Product Preview -->
            <div class="m-quick-prod">
                <img :src="product.primary_image" :alt="product.title" />
                <div style="flex:1; min-width:0;">
                    <div class="m-quick-title">{{ product.title }}</div>
                    <div class="m-quick-price-row">
                        <strong>{{ formatEGP(product.selling_price) }}</strong>
                        <span v-if="product.compare_at_price > product.selling_price" class="price-old">
                            {{ formatEGP(product.compare_at_price) }}
                        </span>
                    </div>
                    <button type="button" class="m-link-btn" @click="openFullPage">
                        عرض كل التفاصيل والصور ↗
                    </button>
                </div>
                <button type="button" class="m-sheet-close" @click="closeSheet">✕</button>
            </div>

            <!-- Variant Pills (only shown when genuine customer-facing options exist) -->
            <div v-if="displayVariants.length" style="margin-bottom:12px;">
                <div class="m-mini-label">اختر المقاس / اللون:</div>
                <div class="variant-pills" style="margin:6px 0 0;">
                    <button
                        v-for="(v, i) in displayVariants"
                        :key="i"
                        type="button"
                        class="variant-pill"
                        :class="{ active: selectedVariant === v.label }"
                        :disabled="v.in_stock === false"
                        :style="v.in_stock === false ? 'opacity:0.45; text-decoration:line-through; cursor:not-allowed;' : ''"
                        @click="v.in_stock !== false && (selectedVariant = v.label)"
                    >
                        {{ v.label }} <span v-if="v.in_stock === false" style="font-size:10.5px;">(نفد)</span>
                    </button>
                </div>
            </div>

            <!-- Tiered Bundle Selector -->
            <div style="margin-bottom:12px;">
                <div class="m-mini-label">🎁 اختر الكمية {{ isSetProduct ? '(السعر للعرض بالكامل)' : '' }}:</div>
                <div class="m-bundle-pills">
                    <button
                        v-for="b in bundles"
                        :key="b.qty"
                        type="button"
                        class="m-bundle-chip"
                        :class="{ active: selectedQty === b.qty }"
                        @click="selectedQty = b.qty"
                    >
                        <span v-if="b.tag" class="m-bundle-tag">{{ b.tag }}</span>
                        <strong>{{ b.label }}</strong>
                        <span>{{ formatEGP(b.total) }}</span>
                    </button>
                </div>
            </div>

            <!-- 15-Second COD Form -->
            <form @submit.prevent="submitQuickOrder" class="m-quick-form">
                <div class="m-quick-row">
                    <input v-model="form.customer_name" class="form-control" placeholder="الاسم بالكامل *" required />
                    <input v-model="form.customer_phone" type="tel" class="form-control" placeholder="رقم الموبايل *" required />
                </div>
                <select v-model="form.governorate_id" class="form-control" required>
                    <option value="" disabled>اختر المحافظة *</option>
                    <option v-for="g in store.governorates" :key="g.id" :value="g.id">
                        {{ g.name }} ({{ formatEGP(g.shipping_fee) }})
                    </option>
                </select>
                <input v-model="form.address" class="form-control" placeholder="العنوان بالتفصيل (الحي، الشارع، العمارة) *" required />

                <div class="m-quick-summary">
                    <div>
                        <span>الشحن:</span>
                        <strong :style="{ color: shippingFee === 0 ? 'var(--success)' : '' }">
                            {{ shippingFee === 0 ? 'مجاني 🎉' : formatEGP(shippingFee) }}
                        </strong>
                    </div>
                    <div class="m-quick-total">
                        <span>الإجمالي عند الاستلام:</span>
                        <strong>{{ formatEGP(grandTotal) }}</strong>
                    </div>
                </div>

                <button type="submit" class="btn btn-cta btn-block" :disabled="submitting">
                    {{ submitting
                        ? 'جاري تأكيد طلبك...'
                        : `✅ تأكيد الطلب — ${formatEGP(grandTotal)} (${shippingFee === 0 ? 'شحن مجاني' : 'شامل الشحن'})`
                    }}
                </button>
                <div class="m-quick-trust">
                    💵 الدفع كاش للمندوب بعد المعاينة الكاملة • 🛡️ ضمان 14 يوم
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { store, navigate, notify, apiRequest, formatEGP, isSetOrBundleTitle, formatBundleLabel, getDisplayVariants } from '../../store';

const product = computed(() => store.quickOrderProduct);
const isSetProduct = computed(() => isSetOrBundleTitle(product.value?.title || ''));
const displayVariants = computed(() => getDisplayVariants(product.value));
const selectedVariant = ref('');
const selectedQty = ref(1);
const submitting = ref(false);

const form = ref({
    customer_name: '',
    customer_phone: '',
    governorate_id: '',
    address: '',
});

const bundles = computed(() => {
    const p = product.value;
    if (!p) return [];
    if (Array.isArray(p.bundle_offers) && p.bundle_offers.length) {
        return p.bundle_offers.map(b => ({
            qty: b.qty,
            label: formatBundleLabel(b, p.title, true, p.selling_price),
            tag: b.qty === 2 ? 'الأكثر توفيراً' : (b.qty === 3 ? 'شحن مجاني' : ''),
            total: Number(b.total_price),
            freeShipping: Boolean(b.free_shipping),
        }));
    }
    const price = Number(p.selling_price || 0);
    const twoTotal = Math.ceil((price * 0.90) / 5) * 5 * 2;
    const threeTotal = Math.ceil((price * 0.84) / 5) * 5 * 3;
    const fallback2 = { qty: 2, total_price: twoTotal, free_shipping: false };
    const fallback3 = { qty: 3, total_price: threeTotal, free_shipping: true };
    return [
        { qty: 1, label: formatBundleLabel({ qty: 1, total_price: price }, p.title, true, price), tag: '', total: price, freeShipping: false },
        { qty: 2, label: formatBundleLabel(fallback2, p.title, true, price), tag: 'الأكثر توفيراً', total: twoTotal, freeShipping: false },
        { qty: 3, label: formatBundleLabel(fallback3, p.title, true, price), tag: 'شحن مجاني', total: threeTotal, freeShipping: true },
    ];
});

const activeBundle = computed(() => bundles.value.find(b => b.qty === selectedQty.value) || bundles.value[0]);
const selectedGov = computed(() => store.governorates.find(g => g.id === Number(form.value.governorate_id)));

const shippingFee = computed(() => {
    if (!activeBundle.value) return 95;
    if (activeBundle.value.freeShipping) return 0;
    if (activeBundle.value.total >= Number(store.storeInfo.free_shipping_threshold || 999)) return 0;
    return Number(selectedGov.value?.shipping_fee ?? 95);
});

const grandTotal = computed(() => (activeBundle.value?.total || 0) + shippingFee.value);

watch(product, (p) => {
    if (p) {
        const cleanVars = getDisplayVariants(p);
        const firstInStock = cleanVars.find(v => v.in_stock !== false);
        selectedVariant.value = firstInStock?.label || cleanVars[0]?.label || '';
        selectedQty.value = 1;
        if (!form.value.governorate_id && store.governorates.length) {
            form.value.governorate_id = store.governorates[0].id;
        }
    }
});

function closeSheet() {
    store.quickOrderProduct = null;
}

function openFullPage() {
    const slug = product.value?.slug;
    closeSheet();
    if (slug) navigate('/p/' + slug);
}

async function submitQuickOrder() {
    if (!product.value) return;
    submitting.value = true;
    try {
        const res = await apiRequest('/api/orders', {
            method: 'POST',
            body: JSON.stringify({
                ...form.value,
                source_product_id: product.value.id,
                items: [
                    {
                        product_id: product.value.id,
                        quantity: selectedQty.value,
                        variant_label: selectedVariant.value || null,
                    },
                ],
            }),
        });
        notify(`تم تأكيد طلبك رقم ${res.order.order_number} بنجاح! 🎉`, 'success');
        closeSheet();
        navigate('/track?q=' + encodeURIComponent(res.order.order_number));
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        submitting.value = false;
    }
}
</script>
