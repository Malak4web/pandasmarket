<template>
    <div class="container" style="max-width:860px; padding:28px 18px 60px;">
        <div class="card">
            <h1 style="font-size:24px; font-weight:900; margin-bottom:6px;">📦 تتبع طلبك لحظة بلحظة</h1>
            <p style="font-size:14px; color:var(--muted); margin-bottom:18px;">
                اكتب رقم الطلب (مثل PN-...) أو رقم الموبايل المصري اللي طلبت بيه لمعرفة حالة الشحنة المربوطة مباشرة مع Taager.
            </p>

            <form @submit.prevent="searchOrder" style="display:flex; gap:10px;">
                <input
                    v-model="query"
                    class="form-control"
                    placeholder="رقم الطلب أو رقم الموبايل (01xxxxxxxxx)"
                    required
                />
                <button class="btn btn-primary" :disabled="loading">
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
                    <div v-if="o.taager_order_id" style="font-size:12px; color:var(--primary-dark); font-weight:800; margin-top:4px;">
                        كود تاجر: {{ o.taager_order_id }}
                    </div>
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

            <div style="display:flex; justify-content:space-between; margin-top:14px; font-size:16px; font-weight:900;">
                <span>الشحن: {{ o.shipping_fee > 0 ? formatEGP(o.shipping_fee) : 'مجاني 🎉' }}</span>
                <span style="color:var(--primary-dark);">الإجمالي عند الاستلام: {{ formatEGP(o.total) }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { apiRequest, formatEGP } from '../store';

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
