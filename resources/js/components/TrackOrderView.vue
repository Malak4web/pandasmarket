<template>
    <div class="container" style="max-width:860px; padding:28px 18px 60px;">
        <div class="card">
            <div style="display:flex; align-items:center; gap:14px; margin-bottom:14px;">
                <img
                    src="/images/brand/panda-3d-avatar.png"
                    alt="تتبع شحنتك مع باندا"
                    style="width:68px; height:68px; border-radius:50%; border:3px solid var(--brand-orange); object-fit:cover; flex-shrink:0;"
                />
                <div>
                    <h1 style="font-size:23px; font-weight:900; margin-bottom:4px;">📦 تتبع شحنتك مع باندا لحظة بلحظة</h1>
                    <p style="font-size:14px; color:var(--muted); line-height:1.7;">
                        اكتب رقم الطلب (مثل <span dir="ltr" style="font-weight:800; color:var(--ink);">PN-261229-XXXX</span>) أو رقم الموبايل المصري لمعرفة حالة الشحنة فوراً.
                    </p>
                </div>
            </div>

            <form @submit.prevent="searchOrder" style="display:flex; gap:10px; flex-wrap:wrap;">
                <input
                    v-model="query"
                    class="form-control"
                    style="flex:1; min-width:200px;"
                    placeholder="رقم الطلب أو رقم الموبايل"
                    required
                />
                <button class="btn btn-primary" style="flex-shrink:0;" :disabled="loading">
                    {{ loading ? 'جاري البحث...' : 'تتبع الآن 🔍' }}
                </button>
            </form>
        </div>

        <div v-if="errorMsg" class="card" style="border-color:var(--danger); color:var(--danger); font-weight:800;">
            {{ errorMsg }}
        </div>

        <div v-for="o in orders" :key="o.id" class="card">
            <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <strong style="font-size:18px;">طلب رقم: {{ o.order_number }}</strong>
                    <div style="font-size:13px; color:var(--muted);">
                        {{ o.customer_name }} • {{ o.governorate_name }} • {{ o.address }}
                    </div>
                </div>
                <div style="text-align:left;">
                    <span class="status-pill pill-info">{{ statusLabel(o.status) }}</span>
                </div>
            </div>

            <!-- Visual Progress Steps -->
            <div style="display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:18px; text-align:center;">
                <div
                    v-for="(step, idx) in steps"
                    :key="step.key"
                    style="padding:10px 6px; border-radius:12px; font-size:12.5px; font-weight:800;"
                    :style="{
                        background: stepIndex(o.status) >= idx ? 'var(--primary-soft)' : 'var(--surface-soft)',
                        color: stepIndex(o.status) >= idx ? 'var(--primary-dark)' : 'var(--muted)',
                    }"
                >
                    {{ step.icon }} {{ step.label }}
                </div>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>المنتج</th>
                            <th>الكمية</th>
                            <th>السعر</th>
                            <th>الإجمالي</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in o.items" :key="item.id">
                            <td>
                                <strong>{{ item.title }}</strong>
                                <span v-if="item.is_upsell" class="status-pill pill-warn" style="margin-right:6px;">عرض خاص</span>
                            </td>
                            <td>{{ item.quantity }}</td>
                            <td>{{ formatEGP(item.unit_price) }}</td>
                            <td><strong>{{ formatEGP(item.line_total) }}</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-top:14px; font-size:16px; font-weight:900;">
                <span>الشحن: {{ o.shipping_fee > 0 ? formatEGP(o.shipping_fee) : 'مجاني 🎉' }}</span>
                <span style="color:var(--primary-dark);">الإجمالي عند الاستلام: {{ formatEGP(o.total) }}</span>
            </div>
            <div style="margin-top:14px; padding-top:12px; border-top:1px dashed var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                <span style="font-size:13px; color:var(--muted);">محتاج مساعدة بخصوص الشحنة؟ فريق باندا معاك فوراً.</span>
                <a :href="getWhatsAppUrl('أهلاً باندا، بستفسر عن الطلب رقم: ' + o.order_number)" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                    💬 تواصل معنا على واتساب
                </a>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { apiRequest, formatEGP, getWhatsAppUrl } from '../store';

const query = ref('');
const orders = ref([]);
const loading = ref(false);
const errorMsg = ref('');

const steps = [
    { key: 'pending', icon: '📝', label: 'تم استلام الطلب' },
    { key: 'confirmed', icon: '📞', label: 'تم التأكيد' },
    { key: 'shipping', icon: '🚚', label: 'قيد الشحن' },
    { key: 'delivered', icon: '✅', label: 'تم التوصيل' },
];

function stepIndex(status) {
    const idx = steps.findIndex(s => s.key === status);
    return idx === -1 ? 0 : idx;
}

function statusLabel(status) {
    return {
        pending: 'قيد المراجعة',
        confirmed: 'تم التأكيد',
        shipping: 'جاري التوصيل',
        delivered: 'تم التوصيل',
        cancelled: 'ملغي',
        returned: 'مرتجع',
    }[status] || status;
}

async function searchOrder() {
    if (!query.value.trim()) return;
    loading.value = true;
    errorMsg.value = '';
    orders.value = [];
    try {
        const res = await apiRequest('/api/orders/track?q=' + encodeURIComponent(query.value.trim()));
        orders.value = res.orders || [];
    } catch (e) {
        errorMsg.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('q')) {
        query.value = params.get('q');
        searchOrder();
    }
});
</script>
