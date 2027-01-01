<template>
    <div class="container" style="padding-bottom: 84px;">
        <!-- Breadcrumb -->
        <div style="display:flex; align-items:center; gap:8px; margin-top:16px; font-size:13px; color:var(--muted);">
            <button class="btn btn-soft btn-sm" @click="navigate('/')">← العودة للمتجر</button>
            <a
                v-if="product?.category"
                :href="'/category/' + product.category.slug"
                style="color:inherit; text-decoration:none;"
                @click.prevent="navigate('/category/' + product.category.slug)"
            >/ {{ product.category.icon }} {{ product.category.name }}</a>
        </div>

        <div v-if="loading" class="card" style="text-align:center; padding:60px; margin-top:18px;">
            جاري تجهيز صفحة العرض...
        </div>

        <template v-else-if="product">
            <!-- Trustworthy Panda Guarantee Strip (replaces fake 15-min countdown) -->
            <div class="landing-urgency">
                <div style="display:flex; align-items:center; gap:10px;">
                    <img src="/images/brand/panda-3d-avatar.png" alt="باندا" style="width:34px; height:34px; border-radius:50%; border:2px solid var(--brand-orange); object-fit:cover;" />
                    <span v-if="savingsPercent > 0">🎁 عرض باندا الخاص — خصم {{ savingsPercent }}% لفترة توفر الكمية</span>
                    <span v-else>🐼 ضمان باندا — معاينة كاملة قبل الدفع وشحن سريع لكل محافظات مصر</span>
                </div>
                <div style="display:flex; align-items:center; gap:8px; font-size:13px; color:var(--brand-cream);">
                    <span>✅ معاينة قبل الدفع</span>
                    <span>•</span>
                    <span>🛡️ استبدال 14 يوم</span>
                </div>
            </div>

            <!-- Main High-Converting Split Section -->
            <div class="landing-grid">
                <!-- Left: Gallery & Guarantees -->
                <div class="gallery-box">
                    <div class="gallery-main">
                        <img :src="activeImage" :alt="product.title" />
                        <span v-if="product.badge" class="badge-float">{{ product.badge }}</span>
                        <span v-if="savingsPercent > 0" class="discount-float">خصم {{ savingsPercent }}%</span>
                    </div>
                    <div v-if="gallery.length > 1" class="gallery-thumbs">
                        <div
                            v-for="(img, idx) in gallery"
                            :key="idx"
                            class="gallery-thumb"
                            :class="{ active: activeImage === img }"
                            @click="activeImage = img"
                        >
                            <img :src="img" :alt="product.title" />
                        </div>
                    </div>

                    <!-- Trust Badges Under Image -->
                    <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-top:14px; text-align:center;">
                        <div style="background:var(--surface-soft); padding:10px 6px; border-radius:12px; font-size:12px; font-weight:800;">
                            ✅ معاينة قبل الدفع
                        </div>
                        <div style="background:var(--surface-soft); padding:10px 6px; border-radius:12px; font-size:12px; font-weight:800;">
                            🚚 شحن 2-5 أيام عمل
                        </div>
                        <div style="background:var(--surface-soft); padding:10px 6px; border-radius:12px; font-size:12px; font-weight:800;">
                            🛡️ ضمان 14 يوم
                        </div>
                    </div>
                </div>

                <!-- Right: Conversion Panel + Direct 1-Step COD Form -->
                <div class="conversion-panel" id="order-form-box">
                    <div class="live-viewers">
                        <span v-if="product.stock > 0 && product.stock <= 10" style="color:var(--danger);">
                            ⚠️ متبقي {{ product.stock }} فقط في المخزن
                        </span>
                        <span v-else style="color:var(--success);">
                            ✅ متوفر وجاهز للشحن الفوري
                        </span>
                        <span>•</span>
                        <span>💵 الدفع عند الاستلام</span>
                    </div>

                    <h1 style="font-size:25px; font-weight:900; line-height:1.35; margin-bottom:8px;">
                        {{ product.title }}
                    </h1>
                    <p style="font-size:14.5px; color:var(--muted); margin-bottom:14px;">
                        {{ product.short_pitch }}
                    </p>

                    <!-- Price Header -->
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                        <span style="font-size:32px; font-weight:900; color:var(--primary-dark);">
                            {{ formatEGP(product.selling_price) }}
                        </span>
                        <span v-if="product.compare_at_price > product.selling_price" style="font-size:18px; color:var(--muted); text-decoration:line-through;">
                            {{ formatEGP(product.compare_at_price) }}
                        </span>
                        <span v-if="savingsPercent > 0" class="status-pill pill-danger">
                            وفر {{ formatEGP(product.compare_at_price - product.selling_price) }}
                        </span>
                    </div>

                    <!-- Variant Selector (only shown when genuine customer-facing options exist) -->
                    <div v-if="displayVariants.length">
                        <label style="font-size:13.5px; font-weight:800;">اختر المقاس / اللون:</label>
                        <div class="variant-pills">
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

                    <!-- Quantity Bundle Selector (Defaults to 1 unit — never surprises customer!) -->
                    <div v-if="bundles.length">
                        <label style="font-size:14px; font-weight:900; color:var(--ink);">
                            🎁 اختر الكمية المناسبة لك {{ isSetProduct ? '(السعر للعرض بالكامل)' : '' }}:
                        </label>
                        <div class="bundle-list">
                            <div
                                v-for="b in bundles"
                                :key="b.qty"
                                class="bundle-card"
                                :class="{ active: selectedBundleQty === b.qty }"
                                @click="selectedBundleQty = b.qty"
                            >
                                <div>
                                    <div style="font-weight:900; font-size:15px;">
                                        {{ formatBundleLabel(b, product.title, false, product.selling_price) }}
                                        <span v-if="b.badge" class="bundle-badge">{{ b.badge }}</span>
                                    </div>
                                    <div style="font-size:12px; color:var(--muted);">
                                        {{ isSetProduct ? 'سعر العرض الواحد:' : 'سعر القطعة:' }} {{ formatEGP(b.unit_price) }}
                                        <span v-if="b.savings > 0" style="color:var(--success); font-weight:800;">
                                            — وفرت {{ formatEGP(b.savings) }}
                                        </span>
                                    </div>
                                </div>
                                <div style="text-align:left; flex-shrink:0; white-space:nowrap;">
                                    <strong style="font-size:17px; color:var(--primary-dark); white-space:nowrap;">{{ formatEGP(b.total_price) }}</strong>
                                    <div v-if="b.free_shipping" style="font-size:11px; color:var(--success); font-weight:900; white-space:nowrap;">
                                        + شحن مجاني 🚚
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Order Bump (1-Click Cross-Sell Inside Checkout Form) -->
                    <div v-if="orderBump" class="order-bump" @click="includeBump = !includeBump">
                        <div class="order-bump-head">
                            <input
                                type="checkbox"
                                v-model="includeBump"
                                @click.stop
                                style="width:20px; height:20px; accent-color:var(--brand-orange);"
                            />
                            <span>⚡ عرض خاص لطلبك! أضف هذا المنتج {{ orderBump.discount_percent > 0 ? `بخصم ${orderBump.discount_percent}%` : 'بسعر خاص' }} بدون شحن إضافي</span>
                        </div>
                        <div class="order-bump-body">
                            <img :src="orderBump.primary_image" :alt="orderBump.title" />
                            <div style="flex:1;">
                                <div style="font-weight:800; font-size:13.5px;">{{ orderBump.title }}</div>
                                <div style="font-size:12px; color:var(--muted);">{{ orderBump.pitch }}</div>
                                <div style="margin-top:4px;">
                                    <strong style="color:var(--brand-orange-dark); font-size:15px;">{{ formatEGP(orderBump.offer_price) }}</strong>
                                    <span style="text-decoration:line-through; color:var(--muted); font-size:12px; margin-right:6px;">
                                        {{ formatEGP(orderBump.original_price) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Instant 1-Step COD Checkout Form -->
                    <form @submit.prevent="submitDirectOrder" style="margin-top:16px;">
                        <h3 style="font-size:17px; font-weight:900; margin-bottom:12px; color:var(--primary-dark);">
                            📝 املأ بياناتك للطلب الفوري (الدفع عند الاستلام)
                        </h3>

                        <div class="form-grid">
                            <div class="form-group">
                                <label>الاسم بالكامل *</label>
                                <input v-model="form.customer_name" class="form-control" placeholder="مثال: أحمد محمد علي" required />
                            </div>
                            <div class="form-group">
                                <label>رقم الموبايل (مصر) *</label>
                                <input v-model="form.customer_phone" class="form-control" placeholder="010xxxxxxxx" required />
                            </div>
                        </div>

                        <div class="form-grid">
                            <div class="form-group">
                                <label>رقم بديل (اختياري)</label>
                                <input v-model="form.customer_alt_phone" class="form-control" placeholder="011xxxxxxxx" />
                            </div>
                            <div class="form-group">
                                <label>المحافظة *</label>
                                <select v-model="form.governorate_id" class="form-control" required>
                                    <option value="" disabled>اختر محافظتك</option>
                                    <option v-for="g in store.governorates" :key="g.id" :value="g.id">
                                        {{ g.name }} ({{ formatEGP(g.shipping_fee) }})
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>العنوان بالتفصيل (الحي / الشارع / علامة مميزة) *</label>
                            <textarea v-model="form.address" rows="2" class="form-control" placeholder="مثال: مدينة نصر، شارع عباس العقاد، عمارة 14 الدور الثالث" required></textarea>
                        </div>

                        <!-- Coupon Row -->
                        <div style="display:flex; gap:8px; margin-bottom:12px;">
                            <input v-model="couponInput" class="form-control" placeholder="عندك كود خصم؟ جرّب PANDA10" />
                            <button type="button" class="btn btn-outline" @click="applyCoupon">تطبيق</button>
                        </div>
                        <div v-if="activeCouponMessage" style="font-size:12.5px; font-weight:800; margin-bottom:10px;" :style="{ color: couponEligible ? 'var(--success)' : 'var(--danger)' }">
                            {{ activeCouponMessage }}
                        </div>

                        <!-- Live Price Summary -->
                        <div class="summary-box">
                            <div class="summary-row">
                                <span>{{ formatBundleLabel(selectedBundle, product.title, false, product.selling_price) }}</span>
                                <strong>{{ formatEGP(bundleTotal) }}</strong>
                            </div>
                            <div v-if="includeBump && orderBump" class="summary-row" style="color:var(--brand-orange-dark);">
                                <span>+ العرض الإضافي {{ orderBump.discount_percent > 0 ? `(${orderBump.discount_percent}% خصم)` : '(سعر خاص)' }}</span>
                                <strong>{{ formatEGP(orderBump.offer_price) }}</strong>
                            </div>
                            <div v-if="couponDiscount > 0" class="summary-row" style="color:var(--success);">
                                <span>خصم الكوبون ({{ appliedCoupon.code }})</span>
                                <strong>- {{ formatEGP(couponDiscount) }}</strong>
                            </div>
                            <div class="summary-row">
                                <span>مصاريف الشحن ({{ selectedGov ? `${selectedGov.name} — ${selectedGov.delivery_days || '2-5 أيام عمل'}` : 'اختر المحافظة' }})</span>
                                <strong :style="{ color: effectiveShipping === 0 ? 'var(--success)' : '' }">
                                    {{ effectiveShipping === 0 ? 'مجاني 🎉' : formatEGP(effectiveShipping) }}
                                </strong>
                            </div>
                            <div class="summary-row summary-total">
                                <span>الإجمالي عند الاستلام</span>
                                <span>{{ formatEGP(grandTotal) }}</span>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-cta btn-block" :disabled="submitting">
                            {{ submitting
                                ? 'جاري تأكيد طلبك...'
                                : `✅ تأكيد الطلب — ${formatEGP(grandTotal)} (${effectiveShipping === 0 ? 'شحن مجاني' : 'شامل الشحن'})`
                            }}
                        </button>

                        <button type="button" class="btn btn-soft btn-block" style="margin-top:10px;" @click="addCurrentToCart">
                            🛒 أو أضف للسلة وأكمل التسوق
                        </button>
                    </form>
                </div>
            </div>

            <!-- Product Features & Description -->
            <section class="card">
                <h2 style="font-size:21px; font-weight:900; margin-bottom:14px;">✨ لماذا يختار عملاؤنا هذا المنتج؟</h2>
                <ul v-if="product.features && product.features.length" class="features-list" style="margin-bottom:16px;">
                    <li v-for="(feat, idx) in product.features" :key="idx">✔️ {{ feat }}</li>
                </ul>
                <p style="white-space:pre-line; color:var(--ink); opacity:0.88; font-size:15px;">{{ product.description }}</p>
            </section>

            <!-- Frequently Bought Together / Cross-Sell Strip -->
            <section v-if="crossSells.length" class="card">
                <div class="section-head" style="margin-bottom:14px;">
                    <div>
                        <h2 style="font-size:20px;">🛍️ عملاء اشتروا هذا المنتج أضافوا أيضاً (خصم خاص)</h2>
                        <span style="font-size:13px; color:var(--muted);">أضفهم للسلة واستفيد بالشحن المجاني للطلبات فوق {{ formatEGP(store.storeInfo.free_shipping_threshold) }}</span>
                    </div>
                </div>
                <div class="products-grid" style="margin-bottom:0;">
                    <article v-for="cs in crossSells" :key="cs.id" class="product-card">
                        <div class="product-media" @click="navigate('/p/' + cs.slug)">
                            <img :src="cs.primary_image" :alt="cs.title" />
                            <span v-if="cs.discount_percent > 0" class="discount-float">-{{ cs.discount_percent }}%</span>
                        </div>
                        <div class="product-body">
                            <h3 class="product-title" @click="navigate('/p/' + cs.slug)">{{ cs.title }}</h3>
                            <div class="product-price-row">
                                <span class="price-now">{{ formatEGP(cs.offer_price) }}</span>
                                <span v-if="cs.original_price > cs.offer_price" class="price-old">{{ formatEGP(cs.original_price) }}</span>
                            </div>
                            <button class="btn btn-primary btn-sm btn-block" @click="addCrossSellToCart(cs)">
                                {{ cs.discount_percent > 0 ? `أضف بخصم ${cs.discount_percent}% 🛒` : 'أضف للسلة 🛒' }}
                            </button>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Real Verified Customer Reviews (boilerplate fake reviews filtered out) -->
            <section v-if="realReviews.length" class="card">
                <h2 style="font-size:20px; font-weight:900; margin-bottom:14px;">⭐ تقييمات عملاء باندا الموثّقة</h2>
                <div class="reviews-grid">
                    <div v-for="(r, idx) in realReviews" :key="idx" class="review-card">
                        <div style="color:var(--brand-orange); margin-bottom:6px;">{{ '★'.repeat(Math.min(5, Math.max(1, Number(r.rating || 5)))) }}</div>
                        <p style="font-size:14px; margin-bottom:10px;">"{{ r.comment }}"</p>
                        <div style="font-size:12.5px; font-weight:800; color:var(--primary-dark);">
                            {{ r.name }} <span v-if="r.city">— {{ r.city }}</span> ✅ مشتري موثّق
                        </div>
                    </div>
                </div>
            </section>
            <section v-else class="card" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; background:var(--brand-cream-light);">
                <div style="display:flex; align-items:center; gap:12px;">
                    <img src="/images/brand/panda-3d-avatar.png" alt="باندا" style="width:52px; height:52px; border-radius:50%; border:2px solid var(--brand-orange); object-fit:cover;" />
                    <div>
                        <strong style="display:block; font-size:16px;">🛡️ ضمان المعاينة الحقيقي من باندا</strong>
                        <span style="font-size:13.5px; color:var(--muted);">افتح الطلب وعاين المنتج بنفسك قبل ما تدفع جنيه واحد للمندوب، ومعاك 14 يوم استبدال واسترجاع.</span>
                    </div>
                </div>
                <button type="button" class="btn btn-outline btn-sm" @click="navigate('/returns')">
                    🛡️ سياسة الاستبدال 14 يوم
                </button>
            </section>

            <!-- FAQ Accordion -->
            <section v-if="product.faqs && product.faqs.length" class="card">
                <h2 style="font-size:20px; font-weight:900; margin-bottom:14px;">❓ الأسئلة الشائعة</h2>
                <div v-for="(f, idx) in product.faqs" :key="idx" style="border-bottom:1px solid var(--border); padding:12px 0;">
                    <div style="font-weight:800; font-size:15px; margin-bottom:4px;">{{ f.q }}</div>
                    <div style="font-size:14px; color:var(--muted); white-space:pre-line; line-height:1.7;">{{ f.a }}</div>
                </div>
            </section>

            <!-- Sticky Mobile Bottom CTA -->
            <div class="sticky-mobile-cta">
                <div>
                    <div style="font-size:11.5px; color:var(--ink); opacity:0.75; font-weight:700;">
                        {{ formatEGP(bundleTotal) }} {{ effectiveShipping === 0 ? '+ شحن مجاني' : `+ ${formatEGP(effectiveShipping)} شحن` }}
                    </div>
                    <strong style="font-size:17px; color:var(--primary-dark);">الإجمالي: {{ formatEGP(grandTotal) }}</strong>
                </div>
                <button class="btn btn-cta" style="padding:10px 20px; font-size:14.5px; flex-shrink:0;" @click="scrollToForm">
                    اطلب الآن ⚡
                </button>
            </div>
        </template>

        <!-- Post-Purchase 1-Click Upsell & Confirmation Modal -->
        <div v-if="createdOrder" class="modal-center">
            <div class="modal-card">
                <!-- Step 1: Post-Purchase 1-Click Upsell -->
                <template v-if="upsellOffer && !upsellDone">
                    <div style="text-align:center; margin-bottom:16px;">
                        <span class="status-pill pill-success" style="font-size:13px;">✅ تم تسجيل طلبك رقم {{ createdOrder.order_number }} بنجاح!</span>
                        <h2 style="font-size:22px; font-weight:900; margin-top:10px; color:var(--brand-orange-dark);">
                            🎁 انتظر! عرض حصري لمرة واحدة فقط
                        </h2>
                        <p style="font-size:14px; color:var(--muted);">{{ upsellOffer.pitch }}</p>
                    </div>

                    <div style="display:flex; gap:14px; align-items:center; background:var(--brand-cream); border:2px dashed var(--brand-orange); border-radius:16px; padding:14px; margin-bottom:18px;">
                        <img :src="upsellOffer.primary_image" style="width:92px; height:92px; border-radius:12px; object-fit:cover;" />
                        <div>
                            <div style="font-weight:900; font-size:15px;">{{ upsellOffer.title }}</div>
                            <div style="margin-top:6px;">
                                <strong style="font-size:22px; color:var(--brand-orange-dark);">{{ formatEGP(upsellOffer.offer_price) }}</strong>
                                <span style="text-decoration:line-through; color:var(--muted); margin-right:8px;">
                                    {{ formatEGP(upsellOffer.original_price) }}
                                </span>
                            </div>
                            <div style="font-size:12px; color:var(--success); font-weight:800;">
                                🚚 بدون أي مصاريف شحن إضافية — هيوصلك مع نفس الطلب!
                            </div>
                        </div>
                    </div>

                    <button class="btn btn-cta btn-block" :disabled="acceptingUpsell" @click="acceptPostUpsell">
                        {{ acceptingUpsell ? 'جاري الإضافة لطلبك...' : `نعم! أضف العرض لطلبي بـ ${formatEGP(upsellOffer.offer_price)} فقط ⚡` }}
                    </button>
                    <button class="btn btn-soft btn-block" style="margin-top:10px;" @click="upsellDone = true">
                        لا شكراً، اكمل لتأكيد الطلب فقط
                    </button>
                </template>

                <!-- Step 2: Final Receipt with Panda Mascot -->
                <template v-else>
                    <div style="text-align:center;">
                        <img
                            src="/images/brand/panda-3d-avatar.png"
                            alt="باندا يجهز طلبك"
                            style="width:88px; height:88px; border-radius:50%; margin:0 auto 10px; border:3px solid var(--brand-orange); box-shadow:var(--shadow-md); object-fit:cover;"
                        />
                        <h2 style="font-size:23px; font-weight:900; color:var(--success);">باندا استلم طلبك بنجاح! 🎉</h2>
                        <p style="color:var(--muted); margin:6px 0 16px;">
                            رقم الطلب: <strong style="color:var(--ink);">{{ createdOrder.order_number }}</strong>
                        </p>
                    </div>

                    <div class="summary-box">
                        <div class="summary-row">
                            <span>العميل</span>
                            <strong>{{ createdOrder.customer_name }} ({{ createdOrder.customer_phone }})</strong>
                        </div>
                        <div class="summary-row">
                            <span>المحافظة</span>
                            <strong>{{ createdOrder.governorate_name }}</strong>
                        </div>
                        <div class="summary-row">
                            <span>حالة تجهيز الطلب</span>
                            <strong style="color:var(--success);">
                                تم تسجيل الطلب وجاري التجهيز للشحن ✅
                            </strong>
                        </div>
                        <div class="summary-row summary-total">
                            <span>الإجمالي المطلوب عند الاستلام</span>
                            <span>{{ formatEGP(createdOrder.total) }}</span>
                        </div>
                    </div>

                    <div style="display:flex; gap:10px;">
                        <button class="btn btn-primary btn-block" @click="goTrackOrder">📦 تتبع شحنتك مع باندا</button>
                        <button class="btn btn-soft btn-block" @click="closeConfirmation">متابعة التسوق</button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import {
    store, navigate, notify, addToCart, apiRequest, formatEGP,
    isSetOrBundleTitle, formatBundleLabel, getDisplayVariants, getRealReviews, updatePageMeta,
} from '../store';

const props = defineProps({ slug: { type: String, required: true } });

const loading = ref(true);
const product = ref(null);
const orderBump = ref(null);
const crossSells = ref([]);
const activeImage = ref('');
const selectedVariant = ref('');
const selectedBundleQty = ref(1); // Always default to 1 unit (matches homepage price!)
const includeBump = ref(false);

const form = ref({
    customer_name: '',
    customer_phone: '',
    customer_alt_phone: '',
    governorate_id: '',
    address: '',
});

const couponInput = ref('');
const appliedCoupon = ref(null);
const couponError = ref('');
const submitting = ref(false);

const createdOrder = ref(null);
const upsellOffer = ref(null);
const upsellDone = ref(false);
const acceptingUpsell = ref(false);

const isSetProduct = computed(() => isSetOrBundleTitle(product.value?.title || ''));
const displayVariants = computed(() => getDisplayVariants(product.value));
const realReviews = computed(() => getRealReviews(product.value));

const gallery = computed(() => {
    if (!product.value) return [];
    const arr = Array.isArray(product.value.gallery) && product.value.gallery.length
        ? product.value.gallery
        : [product.value.primary_image];
    return arr.filter(Boolean);
});

const bundles = computed(() => product.value?.bundle_offers || []);

const selectedBundle = computed(() => {
    return bundles.value.find(b => b.qty === selectedBundleQty.value) || bundles.value[0] || {
        qty: 1,
        label: 'قطعة واحدة',
        total_price: product.value?.selling_price || 0,
        free_shipping: false,
    };
});

const savingsPercent = computed(() => {
    const p = product.value;
    if (!p || !p.compare_at_price || p.compare_at_price <= p.selling_price) return 0;
    return Math.round(((p.compare_at_price - p.selling_price) / p.compare_at_price) * 100);
});

const bundleTotal = computed(() => Number(selectedBundle.value?.total_price || 0));
const bumpPrice = computed(() => (includeBump.value && orderBump.value ? Number(orderBump.value.offer_price) : 0));
const subtotal = computed(() => bundleTotal.value + bumpPrice.value);

const couponEligible = computed(() => {
    if (!appliedCoupon.value) return false;
    const minOrder = Number(appliedCoupon.value.min_order || 0);
    return subtotal.value >= minOrder;
});

const couponDiscount = computed(() => {
    if (!appliedCoupon.value || !couponEligible.value) return 0;
    if (appliedCoupon.value.type === 'percent') return Math.round(subtotal.value * (Number(appliedCoupon.value.value || 0) / 100));
    if (appliedCoupon.value.type === 'fixed') return Math.min(subtotal.value, Number(appliedCoupon.value.value ?? appliedCoupon.value.discount ?? 0));
    return 0;
});

const activeCouponMessage = computed(() => {
    if (appliedCoupon.value) {
        if (!couponEligible.value) {
            return `الحد الأدنى لاستخدام الكود ${appliedCoupon.value.code} هو ${formatEGP(appliedCoupon.value.min_order)}.`;
        }
        if (appliedCoupon.value.free_shipping) {
            return 'مبروك! حصلت على شحن مجاني 🎉';
        }
        return `تم تطبيق خصم ${formatEGP(couponDiscount.value)} بنجاح 🎉`;
    }
    return couponError.value;
});

const selectedGov = computed(() => store.governorates.find(g => g.id === Number(form.value.governorate_id)));

const effectiveShipping = computed(() => {
    if (selectedBundle.value?.free_shipping) return 0;
    if (couponEligible.value && appliedCoupon.value?.free_shipping) return 0;
    if ((subtotal.value - couponDiscount.value) >= Number(store.storeInfo.free_shipping_threshold || 999)) return 0;
    return Number(selectedGov.value?.shipping_fee ?? 95);
});

const grandTotal = computed(() => Math.max(0, subtotal.value - couponDiscount.value) + effectiveShipping.value);

async function loadProduct() {
    loading.value = true;
    includeBump.value = false;
    appliedCoupon.value = null;
    couponError.value = '';
    try {
        const res = await apiRequest('/api/products/' + encodeURIComponent(props.slug));
        product.value = res.product;
        if (res.redirected_from && res.product?.slug && res.product.slug !== props.slug) {
            window.history.replaceState({}, '', '/p/' + encodeURIComponent(res.product.slug));
            notify('تم توجيهك لأقرب عرض متاح حالياً ✨', 'info');
        }
        updatePageMeta({
            title: `${res.product.title} بسعر ${Math.round(Number(res.product.selling_price || 0))} ج.م | باندا مصر`,
            description: res.product.short_pitch || res.product.description || res.product.title,
            path: '/p/' + encodeURIComponent(res.product.slug),
        });
        orderBump.value = res.order_bump;
        crossSells.value = res.cross_sells || [];
        activeImage.value = res.product.primary_image;
        const cleanVars = getDisplayVariants(res.product);
        const firstInStock = cleanVars.find(v => v.in_stock !== false);
        selectedVariant.value = firstInStock?.label || cleanVars[0]?.label || '';
        selectedBundleQty.value = 1;
        if (!form.value.governorate_id && store.governorates.length) {
            form.value.governorate_id = store.governorates[0].id;
        }
    } catch (e) {
        notify('المنتج غير موجود: ' + e.message, 'error');
        navigate('/');
    } finally {
        loading.value = false;
    }
}

async function applyCoupon() {
    if (!couponInput.value.trim()) return;
    couponError.value = '';
    try {
        const res = await apiRequest('/api/coupons/validate', {
            method: 'POST',
            body: JSON.stringify({ code: couponInput.value.trim(), subtotal: subtotal.value }),
        });
        const pctOrVal = res.value !== undefined && res.value !== null
            ? Number(res.value)
            : (res.type === 'percent' && subtotal.value > 0 ? Math.round((res.discount / subtotal.value) * 100) : Number(res.discount || 0));
        appliedCoupon.value = {
            ...res,
            value: pctOrVal,
            min_order: Number(res.min_order || 0),
        };
    } catch (e) {
        appliedCoupon.value = null;
        couponError.value = e.message;
    }
}

async function submitDirectOrder() {
    submitting.value = true;
    try {
        const items = [
            {
                product_id: product.value.id,
                quantity: selectedBundle.value.qty,
                variant_label: selectedVariant.value || null,
            },
        ];
        if (includeBump.value && orderBump.value) {
            items.push({
                product_id: orderBump.value.id,
                quantity: 1,
                is_bump: true,
                discount_percent: orderBump.value.discount_percent,
            });
        }

        const res = await apiRequest('/api/orders', {
            method: 'POST',
            body: JSON.stringify({
                ...form.value,
                coupon_code: couponEligible.value ? (appliedCoupon.value?.code || null) : null,
                source_product_id: product.value.id,
                items,
            }),
        });

        createdOrder.value = res.order;
        upsellOffer.value = res.upsell_offer || null;
        upsellDone.value = !res.upsell_offer;
        notify('تم تسجيل طلبك بنجاح! 🎉', 'success');
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        submitting.value = false;
    }
}

async function acceptPostUpsell() {
    acceptingUpsell.value = true;
    try {
        const res = await apiRequest(`/api/orders/${createdOrder.value.order_number}/upsell`, {
            method: 'POST',
            body: JSON.stringify({
                product_id: upsellOffer.value.product_id,
                discount_percent: upsellOffer.value.discount_percent,
            }),
        });
        createdOrder.value = res.order;
        upsellDone.value = true;
        notify(res.message, 'success');
    } catch (e) {
        notify(e.message, 'error');
    } finally {
        acceptingUpsell.value = false;
    }
}

function addCurrentToCart() {
    addToCart(product.value, selectedBundle.value.qty, selectedVariant.value, selectedBundle.value.unit_price);
    store.cartOpen = true;
}

function addCrossSellToCart(cs) {
    addToCart(cs, 1, null, cs.offer_price, cs.discount_percent);
    store.cartOpen = true;
}

function scrollToForm() {
    document.getElementById('order-form-box')?.scrollIntoView({ behavior: 'smooth' });
}

function goTrackOrder() {
    const num = createdOrder.value?.order_number;
    createdOrder.value = null;
    navigate('/track' + (num ? `?q=${encodeURIComponent(num)}` : ''));
}

function closeConfirmation() {
    createdOrder.value = null;
    navigate('/');
}

watch(() => props.slug, loadProduct);
watch(() => store.governorates, (govs) => {
    if (!form.value.governorate_id && govs.length) form.value.governorate_id = govs[0].id;
});

onMounted(() => {
    loadProduct();
});
</script>
