<template>
    <div class="container" style="padding:24px 18px 60px;">
        <!-- Admin Login Gate -->
        <div v-if="!store.adminToken" style="max-width:440px; margin:40px auto;">
            <div class="card" style="padding:30px;">
                <div style="text-align:center; margin-bottom:20px;">
                    <img src="/images/brand/panda-3d-ar-dark.png" alt="باندا" style="height:56px; margin:0 auto 12px;" />
                    <h1 style="font-size:22px; font-weight:900;">تسجيل دخول لوحة الإدارة</h1>
                    <p style="font-size:13px; color:var(--muted);">هذه الصفحة محمية بالكامل ومخصصة لمدير متجر باندا فقط</p>
                </div>
                <form @submit.prevent="submitAdminLogin">
                    <div class="form-group">
                        <label>البريد الإلكتروني</label>
                        <input v-model="adminLoginForm.email" type="email" class="form-control" placeholder="amrsleeem1@gmail.com" required />
                    </div>
                    <div class="form-group">
                        <label>كلمة المرور</label>
                        <input v-model="adminLoginForm.password" type="password" class="form-control" placeholder="••••••••" required />
                    </div>
                    <button type="submit" class="btn btn-primary btn-block" :disabled="loggingIn" style="margin-top:8px;">
                        {{ loggingIn ? 'جاري التحقق...' : 'دخول آمن 🔒' }}
                    </button>
                </form>
            </div>
        </div>

        <template v-else>
            <div class="section-head">
                <div>
                    <h1 style="font-size:26px; font-weight:900;">🐼 لوحة إدارة متجر باندا</h1>
                    <p style="font-size:13.5px; color:var(--muted);">
                        إدارة الطلبات، المنتجات، الأسعار، وإعدادات الشحن المجاني
                    </p>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button class="btn btn-soft" @click="loadDashboard">🔄 تحديث</button>
                    <button class="btn btn-outline" @click="showPassModal = true">🔑 تغيير الباسورد</button>
                    <button class="btn btn-soft" style="color:var(--danger);" @click="logoutAdmin">🚪 خروج</button>
                    <button class="btn btn-primary" @click="navigate('/')">🛍️ المتجر</button>
                </div>
            </div>

            <!-- KPIs -->
            <div class="kpi-grid">
                <div class="kpi-card">
                    <span>إجمالي الطلبات</span>
                    <strong>{{ kpis.total_orders }}</strong>
                </div>
                <div class="kpi-card">
                    <span>طلبات قيد المراجعة</span>
                    <strong style="color:var(--brand-orange-dark);">{{ kpis.pending_orders }}</strong>
                </div>
                <div class="kpi-card">
                    <span>إجمالي المبيعات</span>
                    <strong style="color:var(--ink);">{{ formatEGP(kpis.total_revenue) }}</strong>
                </div>
                <div class="kpi-card">
                    <span>صافي الربح المتوقع</span>
                    <strong style="color:var(--success);">{{ formatEGP(kpis.total_profit) }}</strong>
                </div>
            </div>

            <!-- Tabs -->
            <div class="category-pills" style="margin-bottom:20px;">
                <button class="cat-pill" :class="{ active: tab === 'orders' }" @click="tab = 'orders'">📦 الطلبات ({{ orders.length }})</button>
                <button class="cat-pill" :class="{ active: tab === 'products' }" @click="tab = 'products'">🏷️ المنتجات ({{ products.length }})</button>
                <button class="cat-pill" :class="{ active: tab === 'safka' }" @click="tab = 'safka'">⚡ الربط مع صفقة (Safka)</button>
                <button class="cat-pill" :class="{ active: tab === 'logs' }" @click="tab = 'logs'">📜 سجل المزامنة ({{ syncLogs.length }})</button>
            </div>

            <!-- TAB 1: Orders -->
            <div v-if="tab === 'orders'" class="card">
                <h2 style="font-size:19px; font-weight:900; margin-bottom:14px;">📦 جميع الطلبات وتفاصيلها</h2>
                <div v-if="orders.length === 0" style="text-align:center; padding:34px; color:var(--muted);">
                    لا توجد طلبات بعد — أي طلب جديد هيظهر هنا فوراً بكل تفاصيله!
                </div>
                <div v-else class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>رقم الطلب / التاريخ</th>
                                <th>العميل والعنوان</th>
                                <th>المنتجات المطلوبة</th>
                                <th>الإجمالي / الربح</th>
                                <th>الحالة</th>
                                <th>إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in orders" :key="o.id">
                                <td>
                                    <strong>{{ o.order_number }}</strong>
                                    <div style="font-size:11.5px; color:var(--muted); margin-top:2px;">{{ formatDate(o.created_at) }}</div>
                                    <div v-if="o.upsell_accepted" style="font-size:11px; color:var(--success); font-weight:800;">+ Upsell ✅</div>
                                    <div v-if="o.coupon_code" style="font-size:11px; color:var(--brand-orange-dark); font-weight:800;">🏷️ {{ o.coupon_code }}</div>
                                </td>
                                <td style="min-width:190px;">
                                    <div style="font-weight:800;">{{ o.customer_name }}</div>
                                    <div style="font-size:12.5px; direction:ltr; text-align:right;">
                                        <a :href="'tel:' + o.customer_phone" style="color:var(--brand-orange-dark); font-weight:800;">{{ o.customer_phone }}</a>
                                        <span v-if="o.customer_alt_phone" style="color:var(--muted);"> / {{ o.customer_alt_phone }}</span>
                                    </div>
                                    <div style="font-size:12px; color:var(--ink); margin-top:3px;">
                                        <strong>{{ o.governorate_name }}</strong>
                                        <span v-if="o.city_zone"> — {{ o.city_zone }}</span>
                                    </div>
                                    <div style="font-size:11.5px; color:var(--muted); max-width:230px; line-height:1.45;">{{ o.address }}</div>
                                    <div v-if="o.notes" style="font-size:11px; color:#b45309; margin-top:2px;">📝 {{ o.notes }}</div>
                                </td>
                                <td style="min-width:210px;">
                                    <div v-for="item in (o.items || [])" :key="item.id" style="display:flex; align-items:center; gap:7px; margin-bottom:5px;">
                                        <img
                                            v-if="item.product?.primary_image"
                                            :src="item.product.primary_image"
                                            style="width:34px; height:34px; border-radius:7px; object-fit:cover; flex-shrink:0;"
                                        />
                                        <div style="font-size:12px; line-height:1.35;">
                                            <div style="font-weight:800;">{{ item.title }}</div>
                                            <div style="color:var(--muted); font-size:11px;">
                                                الكمية: <strong>×{{ item.quantity }}</strong>
                                                <span v-if="item.variant_label"> • {{ item.variant_label }}</span>
                                                <span> • {{ formatEGP(item.line_total) }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <strong style="font-size:15px;">{{ formatEGP(o.total) }}</strong>
                                    <div style="font-size:11.5px; color:var(--muted);">شحن: {{ Number(o.shipping_fee) > 0 ? formatEGP(o.shipping_fee) : 'مجاني' }}</div>
                                    <div v-if="Number(o.discount_amount) > 0" style="font-size:11.5px; color:var(--danger);">خصم: -{{ formatEGP(o.discount_amount) }}</div>
                                    <div style="font-size:12px; color:var(--success); font-weight:800;">ربح: {{ formatEGP(o.total_profit) }}</div>
                                </td>
                                <td>
                                    <select v-model="o.status" class="form-control" style="width:auto; padding:6px 10px; font-size:12.5px; margin-bottom:5px;" @change="changeOrderStatus(o)">
                                        <option value="pending">قيد المراجعة</option>
                                        <option value="confirmed">تم التأكيد</option>
                                        <option value="shipping">جاري الشحن</option>
                                        <option value="delivered">تم التوصيل</option>
                                        <option value="cancelled">ملغي</option>
                                        <option value="returned">مرتجع</option>
                                    </select>
                                    <div>
                                        <span
                                            class="status-pill"
                                            :class="o.taager_sync_status === 'synced' ? 'pill-success' : (o.taager_sync_status === 'failed' ? 'pill-danger' : 'pill-warn')"
                                        >
                                            {{ o.taager_sync_status === 'synced' ? 'مربوط بصفقة ✅' : (o.taager_sync_status === 'failed' ? 'فشل الإرسال ❌' : 'محلي') }}
                                        </span>
                                    </div>
                                    <div v-if="o.taager_order_id" style="font-size:11.5px; font-weight:800; margin-top:2px;">{{ o.taager_order_id }}</div>
                                    <div v-if="o.taager_status" style="font-size:11px; color:var(--muted);">{{ o.taager_status }}</div>
                                    <div v-if="o.sync_diagnosis" style="margin-top:5px; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:6px 8px; max-width:240px; line-height:1.4;">
                                        <div style="font-size:11.5px; font-weight:900; color:#b91c1c;">⚠️ {{ o.sync_diagnosis.title }}</div>
                                        <div style="font-size:11px; color:#7f1d1d;">{{ o.sync_diagnosis.detail }}</div>
                                        <div style="font-size:10.5px; color:#991b1b; font-weight:700; margin-top:2px;">💡 {{ o.sync_diagnosis.action }}</div>
                                    </div>
                                </td>
                                <td>
                                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <button class="btn btn-dark btn-sm" @click="selectedOrder = o">👁️ التفاصيل</button>
                                        <button class="btn btn-primary btn-sm" @click="pushOrderToSafka(o)">🚀 إرسال لصفقة</button>
                                        <a :href="'https://wa.me/2' + o.customer_phone" target="_blank" class="btn btn-soft btn-sm">💬 واتساب</a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: Products & Bulk Pricing Engine -->
            <div v-if="tab === 'products'">
                <!-- Bulk Pricing & Profit Control Panel -->
                <div class="card" style="border:2px solid var(--brand-orange); background:linear-gradient(135deg, var(--brand-cream-light), #ffffff);">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                        <div>
                            <h2 style="font-size:19px; font-weight:900;">💰 التحكم الجماعي في الأسعار والربح</h2>
                            <p style="font-size:13px; color:var(--muted);">
                                زوّد أو نزّل السعر بنسبة % أو برقم ثابت (ج.م) على كل المنتجات أو تصنيف معين أو مجموعة محددة — مع إمكانية الإرجاع للسعر الأصلي بضغطة واحدة
                            </p>
                        </div>
                        <span v-if="selectedProductIds.length > 0" class="status-pill pill-warn" style="font-size:13px;">
                            ✅ محدد {{ selectedProductIds.length }} منتج
                        </span>
                    </div>

                    <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px; margin-bottom:12px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>تطبيق على:</label>
                            <select v-model="bulkPrice.scope" class="form-control">
                                <option value="all">كل المنتجات النشطة</option>
                                <option value="category">تصنيف معين</option>
                                <option value="selected">المنتجات المحددة ({{ selectedProductIds.length }})</option>
                            </select>
                        </div>

                        <div v-if="bulkPrice.scope === 'category'" class="form-group" style="margin-bottom:0;">
                            <label>اختر التصنيف:</label>
                            <select v-model="bulkPrice.category_id" class="form-control">
                                <option value="" disabled>اختر التصنيف</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">
                                    {{ c.icon }} {{ c.name }}
                                </option>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>نوع التعديل:</label>
                            <select v-model="bulkPrice.action" class="form-control">
                                <option value="percent">نسبة مئوية (%)</option>
                                <option value="fixed">رقم ثابت (ج.م)</option>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>يُحسب على:</label>
                            <select v-model="bulkPrice.base" class="form-control">
                                <option value="current">السعر الحالي عندي</option>
                                <option value="platform">سعر المنصة (صفقة)</option>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>القيمة ({{ bulkPrice.action === 'percent' ? '%' : 'ج.م' }}) — يقبل + أو -:</label>
                            <input
                                type="number"
                                v-model.number="bulkPrice.value"
                                class="form-control"
                                :placeholder="bulkPrice.action === 'percent' ? 'مثال: 15 أو -10' : 'مثال: 50 أو -25'"
                            />
                        </div>
                    </div>

                    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                        <button type="button" class="btn btn-primary" :disabled="busy" @click="applyBulkPrice(bulkPrice.action)">
                            {{ busy ? 'جاري التحديث...' : `✅ تطبيق التعديل (${bulkPrice.value > 0 ? '+' : ''}${bulkPrice.value}${bulkPrice.action === 'percent' ? '%' : ' ج.م'})` }}
                        </button>
                        <button type="button" class="btn btn-outline" :disabled="busy" @click="applyBulkPrice('reset')">
                            ↩️ إرجاع للسعر الأصلي
                        </button>
                        <button v-if="selectedProductIds.length > 0" type="button" class="btn btn-soft btn-sm" @click="selectedProductIds = []">
                            إلغاء التحديد ({{ selectedProductIds.length }})
                        </button>
                    </div>
                </div>

                <!-- Products Table Card -->
                <div class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                        <h2 style="font-size:19px; font-weight:900;">🏷️ المنتجات — سعر المنصة vs سعرك ومكسبك ({{ filteredProducts.length }})</h2>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <input
                                v-model="productSearch"
                                type="search"
                                class="form-control"
                                style="width:220px; padding:8px 12px;"
                                placeholder="🔍 ابحث باسم المنتج أو الكود..."
                            />
                            <select v-model="productCatFilter" class="form-control" style="width:auto; padding:8px 12px;">
                                <option value="">كل التصنيفات</option>
                                <option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.icon }} {{ c.name }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width:36px;">
                                        <input
                                            type="checkbox"
                                            :checked="allVisibleSelected"
                                            @change="toggleSelectAllVisible"
                                            title="تحديد كل المعروض"
                                            style="width:16px; height:16px; accent-color:var(--brand-orange); cursor:pointer;"
                                        />
                                    </th>
                                    <th>المنتج</th>
                                    <th>التصنيف</th>
                                    <th>سعر المنصة (صفقة)</th>
                                    <th>السعر عندي (ج.م)</th>
                                    <th>مكسبك الصافي</th>
                                    <th>المخزون</th>
                                    <th>الحالة</th>
                                    <th>صفحة الهبوط</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="p in filteredProducts" :key="p.id" :style="selectedProductIds.includes(p.id) ? 'background:var(--brand-cream-light);' : ''">
                                    <td>
                                        <input
                                            type="checkbox"
                                            :value="p.id"
                                            v-model="selectedProductIds"
                                            style="width:16px; height:16px; accent-color:var(--brand-orange); cursor:pointer;"
                                        />
                                    </td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <img v-if="p.primary_image" :src="p.primary_image" style="width:40px; height:40px; border-radius:8px; object-fit:cover; flex-shrink:0;" />
                                            <div>
                                                <strong>{{ p.title }}</strong>
                                                <div v-if="p.taager_sku" style="font-size:11px; color:var(--muted);">كود: {{ p.taager_sku }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ p.category?.icon }} {{ p.category?.name }}</td>
                                    <td>
                                        <strong style="color:var(--brand-charcoal); font-size:14.5px;">{{ formatEGP(p.taager_wholesale_price) }}</strong>
                                    </td>
                                    <td>
                                        <input
                                            type="number"
                                            v-model.number="p.selling_price"
                                            class="form-control"
                                            style="width:105px; padding:6px 8px; font-weight:800;"
                                            @change="saveProduct(p)"
                                        />
                                        <div v-if="p.base_selling_price && Number(p.base_selling_price) !== Number(p.selling_price)" style="font-size:10.5px; color:var(--muted); margin-top:2px;">
                                            الأصلي: {{ formatEGP(p.base_selling_price) }}
                                        </div>
                                    </td>
                                    <td>
                                        <strong style="color:var(--success); font-size:15px;">
                                            +{{ formatEGP(Math.max(0, Number(p.selling_price) - Number(p.taager_wholesale_price))) }}
                                        </strong>
                                        <div v-if="Number(p.taager_wholesale_price) > 0" style="font-size:11px; color:var(--success); font-weight:700;">
                                            ({{ Math.round(((Number(p.selling_price) - Number(p.taager_wholesale_price)) / Number(p.taager_wholesale_price)) * 100) }}% هامش)
                                        </div>
                                    </td>
                                    <td>
                                        <input
                                            type="number"
                                            v-model.number="p.stock"
                                            class="form-control"
                                            style="width:76px; padding:6px 8px;"
                                            @change="saveProduct(p)"
                                        />
                                    </td>
                                    <td>
                                        <button
                                            type="button"
                                            class="status-pill"
                                            :class="p.is_active ? 'pill-success' : 'pill-danger'"
                                            style="border:none; cursor:pointer;"
                                            @click="toggleProductActive(p)"
                                        >
                                            {{ p.is_active ? 'نشط ✅' : 'مخفي ⛔' }}
                                        </button>
                                    </td>
                                    <td>
                                        <button class="btn btn-soft btn-sm" @click="navigate('/p/' + p.slug)">فتح ↗</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Safka Public API Integration & Store Settings -->
            <div v-if="tab === 'safka'" class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
                    <div>
                        <h2 style="font-size:19px; font-weight:900;">⚡ الربط الرسمي مع صفقة (Safka Public API)</h2>
                        <p style="font-size:13px; color:var(--muted);">مفتاح API دائم بدون انتهاء صلاحية + مزامنة تلقائية كل 4 ساعات + Webhooks لحظية</p>
                    </div>
                    <span class="status-pill" :class="settings.has_safka_key ? 'pill-success' : 'pill-warn'">
                        {{ settings.has_safka_key ? '🟢 متصل بصفقة (مفتاح دائم)' : '🟡 بانتظار إدخال مفتاح Safka API' }}
                    </span>
                </div>

                <form @submit.prevent="saveSettings">
                    <div class="form-group">
                        <label>مفتاح صفقة العام (api-safka-key)</label>
                        <input
                            v-model="settingsForm.safka_api_key"
                            class="form-control"
                            :placeholder="settings.has_safka_key ? '•••••••• (محفوظ — اتركه فارغاً للإبقاء عليه)' : 'الصق sk_... هنا'"
                        />
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>هامش الربح التلقائي % / أقل ربح (ج.م)</label>
                            <div style="display:flex; gap:8px;">
                                <input type="number" v-model.number="settingsForm.default_markup_percent" class="form-control" />
                                <input type="number" v-model.number="settingsForm.min_profit_egp" class="form-control" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label>حد الشحن المجاني (ج.م) + إرسال تلقائي لصفقة</label>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <input type="number" v-model.number="settingsForm.free_shipping_threshold" class="form-control" />
                                <label style="display:flex; align-items:center; gap:6px; white-space:nowrap; cursor:pointer;">
                                    <input type="checkbox" v-model="settingsForm.auto_push_orders" />
                                    إرسال فوري لصفقة
                                </label>
                            </div>
                        </div>
                    </div>

                    <div style="background:var(--brand-charcoal); color:var(--brand-cream); padding:12px 14px; border-radius:12px; font-size:12px; direction:ltr; text-align:left; margin-bottom:14px;">
                        <div><strong>Order Webhook URL:</strong> {{ settings.order_webhook_url }}</div>
                        <div style="margin-top:4px;"><strong>Product Hook URL:</strong> {{ settings.product_webhook_url }}</div>
                    </div>

                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary" :disabled="busy">💾 حفظ الإعدادات</button>
                        <button type="button" class="btn btn-outline" :disabled="busy" @click="runSafkaAction('/api/admin/safka/test')">🔌 اختبار الاتصال بصفقة</button>
                        <button type="button" class="btn btn-cta" style="padding:10px 18px; font-size:14px; animation:none;" :disabled="busy" @click="runSafkaAction('/api/admin/safka/sync/all')">
                            🚀 مزامنة شاملة لمنتجات ومحافظات صفقة الآن
                        </button>
                    </div>
                </form>
            </div>

            <!-- TAB 4: Sync Logs -->
            <div v-if="tab === 'logs'" class="card">
                <h2 style="font-size:19px; font-weight:900; margin-bottom:14px;">📜 سجل عمليات صفقة (Safka Sync Logs)</h2>
                <div v-if="syncLogs.length === 0" style="text-align:center; padding:30px; color:var(--muted);">
                    لا توجد عمليات مسجلة بعد.
                </div>
                <div v-else class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>العملية</th>
                                <th>الحالة</th>
                                <th>الملخص</th>
                                <th>التوقيت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="log in syncLogs" :key="log.id">
                                <td><code>{{ log.action }}</code></td>
                                <td>
                                    <span class="status-pill" :class="log.status === 'success' ? 'pill-success' : (log.status === 'error' ? 'pill-danger' : 'pill-info')">
                                        {{ log.status }}
                                    </span>
                                </td>
                                <td>
                                    <div>{{ log.summary }}</div>
                                    <div v-if="log.error_message" style="font-size:11.5px; color:var(--danger);">{{ log.error_message }}</div>
                                </td>
                                <td style="font-size:12px; color:var(--muted);">{{ formatDate(log.created_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Full Order Details Modal -->
            <div v-if="selectedOrder" class="modal-center" @click.self="selectedOrder = null">
                <div class="modal-card" style="max-width:720px; max-height:90vh; overflow-y:auto;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:16px; border-bottom:1px solid var(--border); padding-bottom:12px;">
                        <div>
                            <h3 style="font-size:20px; font-weight:900;">📦 تفاصيل الطلب {{ selectedOrder.order_number }}</h3>
                            <span style="font-size:12px; color:var(--muted);">{{ formatDate(selectedOrder.created_at) }}</span>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button class="btn btn-soft btn-sm" @click="copyOrderDetails(selectedOrder)">📋 نسخ التفاصيل</button>
                            <button class="btn btn-soft btn-sm" @click="selectedOrder = null">✕</button>
                        </div>
                    </div>

                    <!-- Customer & Address Card -->
                    <div style="background:var(--brand-cream-light); border:1px solid var(--border); border-radius:14px; padding:14px; margin-bottom:14px;">
                        <div style="font-weight:900; font-size:14px; margin-bottom:8px;">👤 بيانات العميل والتوصيل</div>
                        <div class="form-grid" style="gap:8px; font-size:13.5px;">
                            <div><strong>الاسم:</strong> {{ selectedOrder.customer_name }}</div>
                            <div>
                                <strong>الموبايل:</strong>
                                <a :href="'tel:' + selectedOrder.customer_phone" style="color:var(--brand-orange-dark); font-weight:800; margin-right:6px;">{{ selectedOrder.customer_phone }}</a>
                                <a :href="'https://wa.me/2' + selectedOrder.customer_phone" target="_blank" class="status-pill pill-success" style="margin-right:6px;">واتساب 💬</a>
                            </div>
                            <div v-if="selectedOrder.customer_alt_phone"><strong>رقم بديل:</strong> {{ selectedOrder.customer_alt_phone }}</div>
                            <div><strong>المحافظة:</strong> {{ selectedOrder.governorate_name }} <span v-if="selectedOrder.city_zone">({{ selectedOrder.city_zone }})</span></div>
                        </div>
                        <div style="margin-top:8px; font-size:13.5px;"><strong>العنوان بالتفصيل:</strong> {{ selectedOrder.address }}</div>
                        <div v-if="selectedOrder.notes" style="margin-top:6px; font-size:13px; color:#b45309;"><strong>ملاحظات العميل:</strong> {{ selectedOrder.notes }}</div>
                    </div>

                    <!-- Items Table -->
                    <div style="margin-bottom:14px;">
                        <div style="font-weight:900; font-size:14px; margin-bottom:8px;">🛍️ المنتجات المطلوبة ({{ selectedOrder.items?.length || 0 }})</div>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>المنتج</th>
                                        <th>الكمية</th>
                                        <th>سعر القطعة</th>
                                        <th>الإجمالي</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in (selectedOrder.items || [])" :key="item.id">
                                        <td>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <img v-if="item.product?.primary_image" :src="item.product.primary_image" style="width:42px; height:42px; border-radius:8px; object-fit:cover;" />
                                                <div>
                                                    <strong>{{ item.title }}</strong>
                                                    <div v-if="item.variant_label" style="font-size:11.5px; color:var(--muted);">المقاس/اللون: {{ item.variant_label }}</div>
                                                    <span v-if="item.is_upsell" class="status-pill pill-warn">عرض إضافي</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td><strong>×{{ item.quantity }}</strong></td>
                                        <td>{{ formatEGP(item.unit_price) }}</td>
                                        <td><strong>{{ formatEGP(item.line_total) }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Financial Summary -->
                    <div class="summary-box">
                        <div class="summary-row"><span>المجموع الفرعي</span><strong>{{ formatEGP(selectedOrder.subtotal) }}</strong></div>
                        <div v-if="Number(selectedOrder.discount_amount) > 0" class="summary-row" style="color:var(--danger);">
                            <span>الخصم ({{ selectedOrder.coupon_code || 'كوبون' }})</span>
                            <strong>- {{ formatEGP(selectedOrder.discount_amount) }}</strong>
                        </div>
                        <div class="summary-row"><span>مصاريف الشحن</span><strong>{{ Number(selectedOrder.shipping_fee) > 0 ? formatEGP(selectedOrder.shipping_fee) : 'مجاني 🎉' }}</strong></div>
                        <div class="summary-row" style="color:var(--success);"><span>صافي الربح</span><strong>{{ formatEGP(selectedOrder.total_profit) }}</strong></div>
                        <div class="summary-row summary-total"><span>الإجمالي عند الاستلام (COD)</span><span>{{ formatEGP(selectedOrder.total) }}</span></div>
                    </div>

                    <!-- Status Updater -->
                    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                        <select v-model="selectedOrder.status" class="form-control" style="width:auto;" @change="changeOrderStatus(selectedOrder)">
                            <option value="pending">قيد المراجعة</option>
                            <option value="confirmed">تم التأكيد</option>
                            <option value="shipping">جاري الشحن</option>
                            <option value="delivered">تم التوصيل</option>
                            <option value="cancelled">ملغي</option>
                            <option value="returned">مرتجع</option>
                        </select>
                        <a :href="'https://wa.me/2' + selectedOrder.customer_phone" target="_blank" class="btn btn-primary">💬 تواصل واتساب مع العميل</a>
                    </div>
                </div>
            </div>

            <!-- Change Password Modal -->
            <div v-if="showPassModal" class="modal-center" @click.self="showPassModal = false">
                <div class="modal-card" style="max-width:420px;">
                    <h3 style="font-size:19px; font-weight:900; margin-bottom:14px;">🔑 تغيير كلمة مرور الأدمن</h3>
                    <form @submit.prevent="submitChangePassword">
                        <div class="form-group">
                            <label>كلمة المرور الحالية</label>
                            <input v-model="passForm.current_password" type="password" class="form-control" required />
                        </div>
                        <div class="form-group">
                            <label>كلمة المرور الجديدة (8 أحرف على الأقل)</label>
                            <input v-model="passForm.new_password" type="password" class="form-control" minlength="8" required />
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="submit" class="btn btn-primary btn-block">حفظ</button>
                            <button type="button" class="btn btn-soft btn-block" @click="showPassModal = false">إلغاء</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { store, setAdminToken, apiRequest, notify, navigate, bootstrapShop, formatEGP } from '../store';

const tab = ref('orders');
const busy = ref(false);
const loggingIn = ref(false);
const showPassModal = ref(false);
const selectedOrder = ref(null);
const adminLoginForm = ref({ email: 'amrsleeem1@gmail.com', password: '' });
const passForm = ref({ current_password: '', new_password: '' });
const kpis = ref({ total_orders: 0, pending_orders: 0, total_revenue: 0, total_profit: 0, upsell_rate: 0 });
const orders = ref([]);
const products = ref([]);
const categories = ref([]);
const syncLogs = ref([]);
const settings = ref({});
const selectedProductIds = ref([]);
const productSearch = ref('');
const productCatFilter = ref('');
const bulkPrice = ref({
    scope: 'all',
    category_id: '',
    action: 'percent',
    base: 'current',
    value: 10,
});

const filteredProducts = computed(() => {
    const q = productSearch.value.trim().toLowerCase();
    return products.value.filter(p => {
        if (productCatFilter.value && String(p.category_id) !== productCatFilter.value) return false;
        if (q && !String(p.title || '').toLowerCase().includes(q) && !String(p.taager_sku || '').toLowerCase().includes(q)) return false;
        return true;
    });
});

const allVisibleSelected = computed(() => {
    if (!filteredProducts.value.length) return false;
    return filteredProducts.value.every(p => selectedProductIds.value.includes(p.id));
});

function toggleSelectAllVisible() {
    if (allVisibleSelected.value) {
        const visIds = new Set(filteredProducts.value.map(p => p.id));
        selectedProductIds.value = selectedProductIds.value.filter(id => !visIds.has(id));
    } else {
        const set = new Set(selectedProductIds.value);
        filteredProducts.value.forEach(p => set.add(p.id));
        selectedProductIds.value = Array.from(set);
    }
}

async function applyBulkPrice(actionType) {
    if (bulkPrice.value.scope === 'selected' && selectedProductIds.value.length === 0) {
        notify('حدد منتجاً واحداً على الأقل من الجدول أولاً.', 'error');
        return;
    }
    if (bulkPrice.value.scope === 'category' && !bulkPrice.value.category_id) {
        notify('اختر التصنيف أولاً.', 'error');
        return;
    }
    busy.value = true;
    try {
        const res = await apiRequest('/api/admin/products/bulk-price', {
            method: 'POST',
            body: JSON.stringify({
                scope: bulkPrice.value.scope,
                category_id: bulkPrice.value.category_id || null,
                product_ids: selectedProductIds.value,
                action: actionType,
                value: actionType === 'reset' ? 0 : bulkPrice.value.value,
                base: bulkPrice.value.base,
            }),
        });
        notify(res.message, 'success');
        await loadDashboard();
        await bootstrapShop();
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}
const settingsForm = ref({
    safka_api_key: '',
    default_markup_percent: 35,
    min_profit_egp: 60,
    free_shipping_threshold: 999,
    auto_push_orders: true,
});

async function loadDashboard() {
    try {
        const res = await apiRequest('/api/admin/dashboard');
        kpis.value = res.kpis;
        settings.value = res.settings || {};
        orders.value = res.orders || [];
        products.value = res.products || [];
        categories.value = res.categories || [];
        syncLogs.value = res.sync_logs || [];
        settingsForm.value = {
            safka_api_key: '',
            default_markup_percent: res.settings?.default_markup_percent ?? 35,
            min_profit_egp: res.settings?.min_profit_egp ?? 60,
            free_shipping_threshold: res.settings?.free_shipping_threshold ?? 999,
            auto_push_orders: res.settings?.auto_push_orders ?? true,
        };
    } catch (e) {
        notify(e.message, 'error');
    }
}

async function runSafkaAction(url) {
    busy.value = true;
    try {
        const res = await apiRequest(url, { method: 'POST' });
        notify(res.message, 'success');
        await loadDashboard();
        await bootstrapShop();
    } catch (e) {
        notify(e.message, 'error');
        await loadDashboard();
    } finally {
        busy.value = false;
    }
}

async function pushOrderToSafka(order) {
    try {
        const res = await apiRequest(`/api/admin/orders/${order.id}/push-safka`, { method: 'POST' });
        notify(res.message, 'success');
        await loadDashboard();
        if (selectedOrder.value?.id === order.id) {
            selectedOrder.value = orders.value.find(x => x.id === order.id) || res.order || selectedOrder.value;
        }
    } catch (e) {
        notify(e.message, 'error');
        await loadDashboard();
        if (selectedOrder.value?.id === order.id) {
            selectedOrder.value = orders.value.find(x => x.id === order.id) || selectedOrder.value;
        }
    }
}

async function saveSettings() {
    busy.value = true;
    try {
        const res = await apiRequest('/api/admin/settings', {
            method: 'POST',
            body: JSON.stringify(settingsForm.value),
        });
        notify(res.message, 'success');
        await bootstrapShop();
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function changeOrderStatus(order) {
    try {
        await apiRequest(`/api/admin/orders/${order.id}/status`, {
            method: 'PATCH',
            body: JSON.stringify({ status: order.status }),
        });
        notify('تم تحديث حالة الطلب بنجاح ✅', 'success');
        await loadDashboard();
    } catch (e) {
        notify(e.message, 'error');
    }
}

async function saveProduct(product) {
    try {
        await apiRequest(`/api/admin/products/${product.id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                selling_price: product.selling_price,
                stock: product.stock,
                is_active: product.is_active,
            }),
        });
        notify('تم تحديث المنتج بنجاح ✅', 'success');
    } catch (e) {
        notify(e.message, 'error');
    }
}

async function toggleProductActive(product) {
    product.is_active = !product.is_active;
    await saveProduct(product);
}

function formatDate(dt) {
    if (!dt) return '';
    try {
        return new Date(dt).toLocaleString('ar-EG', { dateStyle: 'short', timeStyle: 'short' });
    } catch {
        return dt;
    }
}

function copyOrderDetails(o) {
    const itemsTxt = (o.items || [])
        .map(i => `- ${i.title} (×${i.quantity}${i.variant_label ? ' - ' + i.variant_label : ''}) = ${formatEGP(i.line_total)}`)
        .join('\n');
    const txt = [
        `طلب رقم: ${o.order_number}`,
        `العميل: ${o.customer_name}`,
        `الموبايل: ${o.customer_phone}${o.customer_alt_phone ? ' / ' + o.customer_alt_phone : ''}`,
        `المحافظة: ${o.governorate_name}${o.city_zone ? ' - ' + o.city_zone : ''}`,
        `العنوان: ${o.address}`,
        o.notes ? `ملاحظات: ${o.notes}` : null,
        `المنتجات:\n${itemsTxt}`,
        `الإجمالي عند الاستلام: ${formatEGP(o.total)} (شحن: ${Number(o.shipping_fee) > 0 ? formatEGP(o.shipping_fee) : 'مجاني'})`,
    ].filter(Boolean).join('\n');
    navigator.clipboard?.writeText(txt).catch(() => {});
    notify('تم نسخ تفاصيل الطلب بالكامل 📋', 'success');
}

async function submitAdminLogin() {
    loggingIn.value = true;
    try {
        const res = await apiRequest('/api/admin/login', {
            method: 'POST',
            body: JSON.stringify(adminLoginForm.value),
        });
        setAdminToken(res.token, res.admin);
        adminLoginForm.value.password = '';
        notify(res.message, 'success');
        await loadDashboard();
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        loggingIn.value = false;
    }
}

async function logoutAdmin() {
    try {
        await apiRequest('/api/admin/logout', { method: 'POST' });
    } catch {}
    setAdminToken('');
    notify('تم تسجيل الخروج بنجاح', 'info');
}

async function submitChangePassword() {
    try {
        const res = await apiRequest('/api/admin/change-password', {
            method: 'POST',
            body: JSON.stringify(passForm.value),
        });
        notify(res.message, 'success');
        passForm.value = { current_password: '', new_password: '' };
        showPassModal.value = false;
    } catch (e) {
        notify(e.message, 'error');
    }
}

onMounted(() => {
    if (store.adminToken) {
        loadDashboard();
    }
});
</script>
