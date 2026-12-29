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
                <h1 style="font-size:26px; font-weight:900;">🔗 لوحة التحكم والربط الكامل مع Taager مصر (EGY)</h1>
                <p style="font-size:13.5px; color:var(--muted);">
                    مزامنة تلقائية كل 4 ساعات • تجديد تلقائي للجلسة • مطابقة لحظية للأسعار والمخزون مع تاجر
                    <span
                        class="status-pill"
                        :class="settings.has_auto_reauth ? 'pill-success' : 'pill-warn'"
                        style="margin-right:8px;"
                    >
                        {{ settings.has_auto_reauth ? '🟢 اتصال دائم وتجديد تلقائي مفعّل' : '🟡 سجل الدخول بحساب تاجر مرة واحدة لتفعيل التجديد التلقائي الدائم' }}
                    </span>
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
                <span>إجمالي المبيعات</span>
                <strong style="color:var(--primary-dark);">{{ formatEGP(kpis.total_revenue) }}</strong>
            </div>
            <div class="kpi-card">
                <span>صافي الربح المتوقع</span>
                <strong style="color:var(--success);">{{ formatEGP(kpis.total_profit) }}</strong>
            </div>
            <div class="kpi-card">
                <span>نجاح عروض Upsell / مربوط بتاجر</span>
                <strong>{{ kpis.upsell_rate }}% • {{ kpis.synced_orders }}</strong>
            </div>
        </div>

        <!-- Tabs -->
        <div class="category-pills" style="margin-bottom:20px;">
            <button class="cat-pill" :class="{ active: tab === 'taager' }" @click="tab = 'taager'">⚡ الربط مع Taager API</button>
            <button class="cat-pill" :class="{ active: tab === 'orders' }" @click="tab = 'orders'">📦 الطلبات ({{ orders.length }})</button>
            <button class="cat-pill" :class="{ active: tab === 'products' }" @click="tab = 'products'">🏷️ المنتجات ({{ products.length }})</button>
            <button class="cat-pill" :class="{ active: tab === 'logs' }" @click="tab = 'logs'">📜 سجل المزامنة ({{ syncLogs.length }})</button>
        </div>

        <!-- TAB 1: Taager Egypt Integration -->
        <div v-if="tab === 'taager'">
            <!-- Native Laravel WooCommerce Bridge Card (Zero WordPress Needed!) -->
            <div class="card" style="border:2px solid var(--brand-orange); background:linear-gradient(135deg, var(--brand-cream-light), #ffffff);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                    <div>
                        <h2 style="font-size:20px; font-weight:900; color:var(--brand-charcoal);">
                            ⚡ جسر ربط ووكوميرس المدمج في Laravel (بدون WordPress!)
                        </h2>
                        <p style="font-size:13.5px; color:var(--muted);">
                            متجرك الآن يتكلم نفس بروتوكول WooCommerce REST API v3 + OAuth Auth اللي بيطلبه تاجر في صفحة <strong>ربط المتجر (ووكوميرس)</strong>.
                        </p>
                    </div>
                    <span class="status-pill" :class="wcBridge.connected ? 'pill-success' : 'pill-warn'">
                        {{ wcBridge.connected ? `🟢 مربوط بـ Taager (${wcBridge.keys?.length || 0} مفتاح • ${wcBridge.webhooks?.length || 0} Webhook)` : '🟡 جاهز للربط من taager.com/eg/stores' }}
                    </span>
                </div>

                <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:14px;">
                    <div style="background:#fff; border:1px solid var(--border); border-radius:12px; padding:12px;">
                        <strong>1️⃣ ارفع الموقع على دومين HTTPS</strong>
                        <p style="font-size:12.5px; color:var(--muted); margin-top:4px;">أو استخدم ngrok/Cloudflare Tunnel محلياً، ثم انسخ رابط المتجر بالأسفل.</p>
                    </div>
                    <div style="background:#fff; border:1px solid var(--border); border-radius:12px; padding:12px;">
                        <strong>2️⃣ افتح تاجر ← ووكوميرس ← ربط المتجر</strong>
                        <p style="font-size:12.5px; color:var(--muted); margin-top:4px;">الصق رابط متجرك في خانة <code>رابط المتجر</code> على <strong>taager.com/eg/stores</strong> واضغط ربط.</p>
                    </div>
                    <div style="background:#fff; border:1px solid var(--border); border-radius:12px; padding:12px;">
                        <strong>3️⃣ اضغط "موافقة وربط" تلقائياً</strong>
                        <p style="font-size:12.5px; color:var(--muted); margin-top:4px;">تاجر هيدفع المنتجات لمتجرك وتنزل بصفحات هبوط جاهزة، والطلبات توصل لتاجر لحظياً!</p>
                    </div>
                </div>

                <div style="background:var(--brand-charcoal); color:var(--brand-cream); padding:12px 14px; border-radius:12px; font-size:12.5px; direction:ltr; text-align:left;">
                    <div><strong>Store URL (لصقه في تاجر):</strong> {{ wcBridge.store_url }}</div>
                    <div><strong>WC OAuth Authorize Endpoint:</strong> {{ wcBridge.auth_url }}</div>
                    <div><strong>WC REST API v3 Base:</strong> {{ wcBridge.wp_json_url }}</div>
                </div>

                <div v-if="wcBridge.webhooks && wcBridge.webhooks.length" style="margin-top:12px;">
                    <strong style="font-size:13px;">Webhooks المسجلة من تاجر:</strong>
                    <div v-for="wh in wcBridge.webhooks" :key="wh.id" style="font-size:12px; background:#fff; padding:8px 10px; border-radius:8px; border:1px solid var(--border); margin-top:6px;">
                        ✅ <code>{{ wh.topic }}</code> → <span style="direction:ltr;">{{ wh.delivery_url }}</span>
                    </div>
                </div>
            </div>

            <!-- Automatic Daily Sync (Cron Job) Card -->
            <div class="card" style="border:1.5px solid var(--border); background:var(--brand-cream-light);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                    <div>
                        <h3 style="font-size:17px; font-weight:900; color:var(--brand-charcoal);">⏰ السحب التلقائي اليومي لمنتجات تاجر (Daily Auto-Sync)</h3>
                        <p style="font-size:13px; color:var(--muted);">يعمل تلقائياً يومياً الساعة 3:00 صباحاً بتوقيت القاهرة عبر Laravel Scheduler أو Hostinger Cron Job</p>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="runAction('/api/admin/taager/sync/all')">
                        🚀 سحب كل المنتجات الآن
                    </button>
                </div>
                <div style="background:var(--brand-charcoal); color:var(--brand-cream); padding:10px 12px; border-radius:10px; font-size:12px; direction:ltr; text-align:left; word-break:break-all;">
                    <div><strong>Hostinger Cron URL (Daily):</strong> {{ settings.cron_url }}</div>
                    <div style="margin-top:4px;"><strong>Laravel Scheduler Command:</strong> * * * * * php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</div>
                </div>
            </div>

            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
                    <div>
                        <h2 style="font-size:19px; font-weight:900;">🔑 إعدادات الربط المباشر مع Taager Egypt API</h2>
                        <span style="font-size:13px; color:var(--muted);">
                            احصل على API Key من <a href="https://taager.com/eg/stores" target="_blank" style="color:var(--primary); text-decoration:underline; font-weight:800;">taager.com/eg/stores</a> أو سجل الدخول بحسابك مباشرة
                        </span>
                    </div>
                    <span class="status-pill" :class="(settings.has_api_key || settings.has_bearer_token) ? 'pill-success' : 'pill-warn'">
                        {{ (settings.has_api_key || settings.has_bearer_token) ? '🟢 بيانات الربط محفوظة' : '🟡 بانتظار إدخال مفتاح الربط' }}
                    </span>
                </div>

                <form @submit.prevent="saveSettings">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Taager API Base URL</label>
                            <input v-model="settingsForm.api_base_url" class="form-control" />
                        </div>
                        <div class="form-group">
                            <label>حساب تاجر (Email) / Taager ID</label>
                            <div style="display:flex; gap:8px;">
                                <input v-model="settingsForm.email" class="form-control" placeholder="amrsleeem1@gmail.com" />
                                <input v-model="settingsForm.taager_id" class="form-control" style="max-width:130px;" placeholder="34439" />
                            </div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>مفتاح الربط (Taager API Key — من taager.com/eg/stores)</label>
                            <input v-model="settingsForm.api_key" class="form-control" :placeholder="settings.has_api_key ? '•••••••• (محفوظ — اتركه فارغاً للإبقاء عليه)' : 'الصق API Key هنا'" />
                        </div>
                        <div class="form-group">
                            <label>أو Bearer Token (اختياري)</label>
                            <input v-model="settingsForm.bearer_token" class="form-control" :placeholder="settings.has_bearer_token ? '•••••••• (محفوظ)' : 'الصق JWT Token هنا'" />
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>هامش الربح التلقائي % / أقل ربح (ج.م)</label>
                            <div style="display:flex; gap:8px;">
                                <input type="number" v-model.number="settingsForm.default_markup_percent" class="form-control" placeholder="35" />
                                <input type="number" v-model.number="settingsForm.min_profit_egp" class="form-control" placeholder="60" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label>حد الشحن المجاني (ج.م) + إرسال تلقائي للطلبات</label>
                            <div style="display:flex; gap:10px; align-items:center;">
                                <input type="number" v-model.number="settingsForm.free_shipping_threshold" class="form-control" />
                                <label style="display:flex; align-items:center; gap:6px; white-space:nowrap; cursor:pointer;">
                                    <input type="checkbox" v-model="settingsForm.auto_push_orders" />
                                    إرسال فوري لتاجر
                                </label>
                            </div>
                        </div>
                    </div>

                    <div style="background:var(--surface-soft); padding:12px 14px; border-radius:12px; margin-bottom:14px; font-size:13px;">
                        <strong>رابط Webhook لاستقبال تحديثات حالة الطلبات من Taager:</strong>
                        <code style="display:block; margin-top:4px; direction:ltr; text-align:left; background:#fff; padding:8px; border-radius:8px; border:1px solid var(--border);">
                            {{ settings.webhook_url }}?secret={{ settings.webhook_secret }}
                        </code>
                    </div>

                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary" :disabled="busy">💾 حفظ الإعدادات</button>
                        <button type="button" class="btn btn-outline" :disabled="busy" @click="runAction('/api/admin/taager/test')">🔌 اختبار الاتصال</button>
                        <button type="button" class="btn btn-accent" :disabled="busy" @click="runAction('/api/admin/taager/sync/categories')">📂 مزامنة التصنيفات</button>
                        <button type="button" class="btn btn-accent" :disabled="busy" @click="runAction('/api/admin/taager/sync/provinces')">🗺️ مزامنة المحافظات</button>
                        <button type="button" class="btn btn-cta" style="padding:10px 18px; font-size:14px; animation:none;" :disabled="busy" @click="syncProductsNow">
                            🚀 سحب المنتجات من Taager مصر الآن
                        </button>
                    </div>
                </form>
            </div>

            <!-- Direct Taager Login Helper -->
            <div class="card">
                <h3 style="font-size:16px; font-weight:900; margin-bottom:8px;">🔐 أو تسجيل الدخول المباشر بحساب تاجر لجلب التوكن</h3>
                <form @submit.prevent="loginTaager" style="display:flex; gap:10px; flex-wrap:wrap;">
                    <input v-model="loginForm.email" class="form-control" style="flex:1; min-width:200px;" placeholder="amrsleeem1@gmail.com" required />
                    <input type="password" v-model="loginForm.password" class="form-control" style="flex:1; min-width:200px;" placeholder="كلمة مرور حساب تاجر" required />
                    <button type="submit" class="btn btn-primary" :disabled="busy">تسجيل الدخول وربط الحساب</button>
                </form>
            </div>
        </div>

        <!-- TAB 2: Orders -->
        <div v-if="tab === 'orders'" class="card">
            <h2 style="font-size:19px; font-weight:900; margin-bottom:14px;">📦 جميع الطلبات وتفاصيلها وحالة الإرسال لتاجر</h2>
            <div v-if="orders.length === 0" style="text-align:center; padding:34px; color:var(--muted);">
                لا توجد طلبات بعد — جرّب طلب منتج من صفحة الهبوط وسينزل هنا فوراً!
            </div>
            <div v-else class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>رقم الطلب / التاريخ</th>
                            <th>العميل والعنوان</th>
                            <th>المنتجات المطلوبة</th>
                            <th>الإجمالي / الربح</th>
                            <th>حالة الطلب وتاجر</th>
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
                                        <div v-if="item.taager_sku" style="font-size:10.5px; color:var(--muted); direction:ltr; text-align:right;">SKU: {{ item.taager_sku }}</div>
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
                                <span
                                    class="status-pill"
                                    :class="o.taager_sync_status === 'synced' ? 'pill-success' : (o.taager_sync_status === 'failed' ? 'pill-danger' : 'pill-warn')"
                                >
                                    {{ o.taager_sync_status === 'synced' ? 'مربوط بتاجر ✅' : (o.taager_sync_status === 'failed' ? 'فشل الإرسال ❌' : 'محلي / بانتظار API') }}
                                </span>
                                <div v-if="o.taager_order_id" style="font-size:11.5px; color:var(--ink); font-weight:800; margin-top:3px;">{{ o.taager_order_id }}</div>
                                <div v-if="o.taager_status" style="font-size:11px; color:var(--muted);">{{ o.taager_status }}</div>
                                <div
                                    v-if="o.sync_diagnosis"
                                    style="margin-top:5px; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:6px 8px; max-width:250px; line-height:1.45;"
                                >
                                    <div style="font-size:11.5px; font-weight:900; color:#b91c1c;">⚠️ {{ o.sync_diagnosis.title }}</div>
                                    <div style="font-size:11px; color:#7f1d1d; margin-top:2px;">{{ o.sync_diagnosis.detail }}</div>
                                    <div style="font-size:10.5px; color:#991b1b; font-weight:700; margin-top:3px;">💡 {{ o.sync_diagnosis.action }}</div>
                                </div>
                            </td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <button class="btn btn-dark btn-sm" @click="selectedOrder = o">👁️ التفاصيل</button>
                                    <button class="btn btn-primary btn-sm" @click="pushOrder(o)">🚀 إرسال لتاجر</button>
                                    <button v-if="o.taager_order_id" class="btn btn-soft btn-sm" @click="trackOrderTaager(o)">🔄 الحالة</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 3: Products -->
        <div v-if="tab === 'products'" class="card">
            <h2 style="font-size:19px; font-weight:900; margin-bottom:14px;">🏷️ المنتجات وصفحات الهبوط</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>المنتج / SKU</th>
                            <th>التصنيف</th>
                            <th>سعر الجملة (تاجر)</th>
                            <th>سعر البيع (ج.م)</th>
                            <th>الربح</th>
                            <th>صفحة الهبوط</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in products" :key="p.id">
                            <td>
                                <strong>{{ p.title }}</strong>
                                <div style="font-size:11.5px; color:var(--muted);">SKU: {{ p.taager_sku }}</div>
                            </td>
                            <td>{{ p.category?.icon }} {{ p.category?.name }}</td>
                            <td>{{ formatEGP(p.taager_wholesale_price) }}</td>
                            <td>
                                <input
                                    type="number"
                                    v-model.number="p.selling_price"
                                    class="form-control"
                                    style="width:105px; padding:6px 8px;"
                                    @change="saveProductPrice(p)"
                                />
                            </td>
                            <td style="color:var(--success); font-weight:900;">
                                {{ formatEGP(Math.max(0, p.selling_price - p.taager_wholesale_price)) }}
                            </td>
                            <td>
                                <button class="btn btn-soft btn-sm" @click="navigate('/p/' + p.slug)">فتح صفحة الهبوط ↗</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 4: Sync Logs -->
        <div v-if="tab === 'logs'" class="card">
            <h2 style="font-size:19px; font-weight:900; margin-bottom:14px;">📜 سجل عمليات Taager API</h2>
            <div v-if="syncLogs.length === 0" style="text-align:center; padding:30px; color:var(--muted);">
                لا توجد عمليات مزامنة مسجلة بعد.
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
                                <span class="status-pill" :class="log.status === 'success' ? 'pill-success' : 'pill-danger'">
                                    {{ log.status }}
                                </span>
                            </td>
                            <td>
                                <div>{{ log.summary }}</div>
                                <div v-if="log.error_message" style="font-size:11.5px; color:var(--danger);">{{ log.error_message }}</div>
                            </td>
                            <td style="font-size:12px; color:var(--muted);">{{ log.created_at }}</td>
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

                <!-- Clear Human-Readable Sync Failure Diagnosis Banner -->
                <div
                    v-if="selectedOrder.sync_diagnosis"
                    style="background:#fef2f2; border:1.5px solid #fca5a5; border-radius:14px; padding:14px; margin-bottom:14px;"
                >
                    <div style="font-weight:900; font-size:15px; color:#b91c1c; margin-bottom:4px;">
                        ⚠️ سبب عدم وصول الطلب لتاجر: {{ selectedOrder.sync_diagnosis.title }}
                    </div>
                    <div style="font-size:13px; color:#7f1d1d; margin-bottom:6px;">
                        {{ selectedOrder.sync_diagnosis.detail }}
                    </div>
                    <div style="font-size:13px; font-weight:800; color:#991b1b; background:#fee2e2; padding:8px 10px; border-radius:8px;">
                        💡 الحل: {{ selectedOrder.sync_diagnosis.action }}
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
                                    <th>SKU</th>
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
                                    <td style="direction:ltr; text-align:left; font-size:12px;"><code>{{ item.taager_sku || '—' }}</code></td>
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

                <!-- Taager Sync Status & Raw Diagnostics -->
                <div style="background:var(--brand-charcoal); color:var(--brand-cream); border-radius:14px; padding:14px; margin-bottom:14px; font-size:12.5px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                        <strong>🔗 حالة الربط مع Taager</strong>
                        <span class="status-pill" :class="selectedOrder.taager_sync_status === 'synced' ? 'pill-success' : (selectedOrder.taager_sync_status === 'failed' ? 'pill-danger' : 'pill-warn')">
                            {{ selectedOrder.taager_sync_status }} {{ selectedOrder.taager_order_id ? `• ${selectedOrder.taager_order_id}` : '' }}
                        </span>
                    </div>
                    <div v-if="selectedOrder.taager_status" style="margin-bottom:6px;">الحالة في تاجر: <strong>{{ selectedOrder.taager_status }}</strong></div>
                    <pre v-if="selectedOrder.taager_response" style="direction:ltr; text-align:left; background:rgba(255,255,255,0.06); padding:10px; border-radius:8px; overflow-x:auto; font-size:11.5px; max-height:160px; white-space:pre-wrap;">{{ JSON.stringify(selectedOrder.taager_response, null, 2) }}</pre>
                </div>

                <!-- Actions -->
                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <select v-model="selectedOrder.status" class="form-control" style="width:auto;" @change="changeOrderStatus(selectedOrder)">
                        <option value="pending">قيد المراجعة</option>
                        <option value="confirmed">تم التأكيد</option>
                        <option value="shipping">جاري الشحن</option>
                        <option value="delivered">تم التوصيل</option>
                        <option value="cancelled">ملغي</option>
                        <option value="returned">مرتجع</option>
                    </select>
                    <button class="btn btn-primary" @click="pushOrder(selectedOrder)">🚀 إرسال / إعادة إرسال لتاجر</button>
                    <button v-if="selectedOrder.taager_order_id" class="btn btn-soft" @click="trackOrderTaager(selectedOrder)">🔄 تحديث حالة تاجر</button>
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
import { ref, onMounted } from 'vue';
import { store, setAdminToken, apiRequest, notify, navigate, bootstrapShop, formatEGP } from '../store';

const tab = ref('orders');
const busy = ref(false);
const loggingIn = ref(false);
const showPassModal = ref(false);
const selectedOrder = ref(null);
const adminLoginForm = ref({ email: 'amrsleeem1@gmail.com', password: '' });
const passForm = ref({ current_password: '', new_password: '' });
const kpis = ref({ total_orders: 0, total_revenue: 0, total_profit: 0, synced_orders: 0, upsell_rate: 0 });
const settings = ref({});
const wcBridge = ref({ store_url: '', auth_url: '', wp_json_url: '', connected: false, keys: [], webhooks: [] });
const orders = ref([]);
const products = ref([]);
const syncLogs = ref([]);

const settingsForm = ref({
    api_base_url: 'https://merchant.api.taager.com',
    email: 'amrsleeem1@gmail.com',
    taager_id: '34439',
    api_key: '',
    bearer_token: '',
    default_markup_percent: 35,
    min_profit_egp: 60,
    free_shipping_threshold: 999,
    auto_push_orders: true,
});

const loginForm = ref({ email: 'amrsleeem1@gmail.com', password: '' });

async function loadDashboard() {
    try {
        const res = await apiRequest('/api/admin/dashboard');
        kpis.value = res.kpis;
        settings.value = res.settings;
        wcBridge.value = res.wc_bridge || wcBridge.value;
        orders.value = res.orders || [];
        products.value = res.products || [];
        syncLogs.value = res.sync_logs || [];
        settingsForm.value = {
            ...settingsForm.value,
            api_base_url: res.settings.api_base_url,
            email: res.settings.email,
            taager_id: res.settings.taager_id,
            default_markup_percent: res.settings.default_markup_percent,
            min_profit_egp: res.settings.min_profit_egp,
            free_shipping_threshold: res.settings.free_shipping_threshold,
            auto_push_orders: res.settings.auto_push_orders,
            api_key: '',
            bearer_token: '',
        };
        loginForm.value.email = res.settings.email || 'amrsleeem1@gmail.com';
    } catch (e) {
        notify(e.message, 'error');
    }
}

async function saveSettings() {
    busy.value = true;
    try {
        const res = await apiRequest('/api/admin/taager/settings', {
            method: 'POST',
            body: JSON.stringify(settingsForm.value),
        });
        notify(res.message, 'success');
        await loadDashboard();
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function loginTaager() {
    busy.value = true;
    try {
        const res = await apiRequest('/api/admin/taager/login', {
            method: 'POST',
            body: JSON.stringify(loginForm.value),
        });
        notify(res.message, 'success');
        loginForm.value.password = '';
        await loadDashboard();
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        busy.value = false;
    }
}

async function runAction(url) {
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

async function syncProductsNow() {
    await runAction('/api/admin/taager/sync/products');
}

async function pushOrder(order) {
    try {
        const res = await apiRequest(`/api/admin/orders/${order.id}/push-taager`, { method: 'POST' });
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

async function changeOrderStatus(order) {
    try {
        await apiRequest(`/api/admin/orders/${order.id}/status`, {
            method: 'PATCH',
            body: JSON.stringify({ status: order.status }),
        });
        notify('تم تحديث حالة الطلب بنجاح ✅', 'success');
    } catch (e) {
        notify(e.message, 'error');
    }
}

function formatDate(dt) {
    if (!dt) return '';
    try {
        return new Date(dt).toLocaleString('ar-EG', { dateStyle: 'short', timeStyle: 'short' });
    } catch {
        return dt;
    }
}

function extractTaagerError(order) {
    const r = order?.taager_response;
    if (!r) return '';
    if (typeof r === 'string') return r.slice(0, 120);
    const body = r.body;
    if (typeof body === 'string') return body.slice(0, 120);
    return body?.message || body?.msg || body?.description || body?.error || (r.http_status ? `HTTP ${r.http_status}` : '');
}

function copyOrderDetails(o) {
    const itemsTxt = (o.items || [])
        .map(i => `- ${i.title} (×${i.quantity}${i.variant_label ? ' - ' + i.variant_label : ''}) [SKU: ${i.taager_sku || '-'}] = ${formatEGP(i.line_total)}`)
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

async function trackOrderTaager(order) {
    try {
        const res = await apiRequest(`/api/admin/orders/${order.id}/track-taager`, { method: 'POST' });
        notify('تم تحديث الحالة: ' + (res.taager_status || 'تم'), 'success');
        await loadDashboard();
    } catch (e) {
        notify(e.message, 'error');
    }
}

async function saveProductPrice(product) {
    try {
        await apiRequest(`/api/admin/products/${product.id}`, {
            method: 'PATCH',
            body: JSON.stringify({ selling_price: product.selling_price }),
        });
        notify('تم تحديث سعر البيع والربح بنجاح ✅', 'success');
    } catch (e) {
        notify(e.message, 'error');
    }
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
