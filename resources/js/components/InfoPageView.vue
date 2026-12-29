<template>
    <div class="container" style="max-width:920px; padding:26px 18px 72px;">
        <div style="margin-bottom:14px;">
            <button class="btn btn-soft btn-sm" @click="navigate('/')">← العودة للمتجر</button>
        </div>

        <article class="card" style="padding:28px;">
            <div style="display:flex; align-items:center; gap:14px; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--border);">
                <img
                    src="/images/brand/panda-3d-avatar.png"
                    alt="باندا مصر"
                    style="width:64px; height:64px; border-radius:50%; border:3px solid var(--brand-orange); object-fit:cover; flex-shrink:0;"
                />
                <div>
                    <span class="status-pill pill-info" style="margin-bottom:6px;">{{ current.kicker }}</span>
                    <h1 style="font-size:25px; font-weight:900; line-height:1.35;">{{ current.title }}</h1>
                </div>
            </div>

            <div class="info-page-body">
                <section v-for="(sec, idx) in current.sections" :key="idx" style="margin-bottom:20px;">
                    <h2 style="font-size:18px; font-weight:900; color:var(--brand-charcoal); margin-bottom:8px;">
                        {{ sec.heading }}
                    </h2>
                    <p v-if="sec.text" style="font-size:15px; color:var(--ink); opacity:0.9; line-height:1.85; margin-bottom:8px;">
                        {{ sec.text }}
                    </p>
                    <ul v-if="sec.points" style="padding-right:20px; display:flex; flex-direction:column; gap:6px; font-size:14.5px; color:var(--ink);">
                        <li v-for="(pt, pi) in sec.points" :key="pi">{{ pt }}</li>
                    </ul>
                </section>
            </div>

            <!-- Direct WhatsApp & Support Strip -->
            <div style="margin-top:24px; padding:18px; border-radius:16px; background:var(--brand-cream-light); border:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
                <div>
                    <strong style="display:block; font-size:16px; margin-bottom:2px;">💬 محتاج مساعدة فورية من فريق باندا؟</strong>
                    <span style="font-size:13.5px; color:var(--muted);">فريق خدمة العملاء متواجد يومياً من 10 صباحاً حتى 10 مساءً للرد على استفساراتك وطلباتك.</span>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a :href="getWhatsAppUrl('أهلاً فريق باندا، محتاج مساعدة')" target="_blank" rel="noopener" class="btn btn-primary">
                        تواصل عبر واتساب 💬
                    </a>
                    <button class="btn btn-outline" @click="navigate('/track')">📦 تتبع طلبك</button>
                </div>
            </div>
        </article>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { store, navigate, formatEGP, getWhatsAppUrl } from '../store';

const props = defineProps({
    page: { type: String, required: true },
});

const freeThreshold = computed(() => formatEGP(store.storeInfo.free_shipping_threshold || 999));

const pages = computed(() => ({
    about: {
        kicker: '🐼 قصتنا وهويتنا',
        title: 'من نحن — متجر باندا مصر',
        sections: [
            {
                heading: 'تسوق أونلاين بثقة وبدون أي مخاطرة',
                text: 'باندا مصر (Panda Market) هو متجر إلكتروني مصري هدفه إن تجربة الشراء أونلاين تكون واضحة، سريعة، ومضمونة 100%. بنختار منتجات عملية ومفيدة للبيت والإلكترونيات والعناية الشخصية بأسعار واضحة بدون أي تكاليف مخفية.',
            },
            {
                heading: 'ليه عملاؤنا بيثقوا في باندا؟',
                points: [
                    '✅ معاينة كاملة قبل الدفع: افتح الشحنة وتأكد من المنتج ومطابقته قبل دفع أي مبلغ للمندوب.',
                    '💵 الدفع عند الاستلام (COD): مش محتاج بطاقة بنكية — ادفع كاش وقت الاستلام.',
                    '🚚 شحن سريع لكل محافظات مصر: من القاهرة والجيزة والإسكندرية وحتى الصعيد والدلتا.',
                    '🛡️ ضمان استبدال واسترجاع لمدة 14 يوم وفقاً لحماية المستهلك.',
                ],
            },
        ],
    },
    contact: {
        kicker: '📞 خدمة عملاء باندا',
        title: 'تواصل معنا وواتساب',
        sections: [
            {
                heading: 'إحنا هنا نساعدك في أي وقت',
                text: 'سواء عندك استفسار قبل الطلب، أو محتاج تعدّل عنوان التوصيل، أو عندك ملاحظة بعد الاستلام — فريق باندا بيرد عليك بسرعة واهتمام.',
            },
            {
                heading: 'قنوات التواصل الرسمية',
                points: [
                    '💬 واتساب خدمة العملاء: اضغط على زر "تواصل عبر واتساب" بالأسفل للتحدث مباشرة مع الفريق.',
                    '📦 تتبع حالة الشحنة: يمكنك متابعة طلبك لحظة بلحظة برقم الطلب أو رقم الموبايل من صفحة تتبع الطلب.',
                    '🕒 مواعيد العمل: يومياً من الساعة 10 صباحاً حتى 10 مساءً (بتوقيت القاهرة).',
                ],
            },
        ],
    },
    returns: {
        kicker: '🛡️ ضمان حقيقي 14 يوم',
        title: 'سياسة الاستبدال والاسترجاع',
        sections: [
            {
                heading: 'حقك في المعاينة قبل الدفع',
                text: 'في باندا، لك الحق الكامل في فتح الشحنة ومعاينة المنتج أمام مندوب الشحن قبل دفع أي مبلغ. لو المنتج غير مطابق للمواصفات، يمكنك رفض الاستلام فوراً.',
            },
            {
                heading: 'شروط الاستبدال والاسترجاع خلال 14 يوم',
                points: [
                    'يمكنك طلب استبدال أو استرجاع المنتج خلال 14 يوم من تاريخ الاستلام في حالة وجود أي عيب صناعة أو عدم مطابقة.',
                    'يشترط أن يكون المنتج بحالته الأصلية داخل عبوته مع كامل الملحقات.',
                    'في حالة وجود عيب صناعة أو خطأ في الطلب، يتحمل متجر باندا مصاريف الشحن بالكامل.',
                    'لتقديم طلب استبدال أو استرجاع، تواصل معنا على واتساب وأرسل رقم الطلب وصورة واضحة للمنتج وهننهي الإجراء في أسرع وقت.',
                ],
            },
        ],
    },
    shipping: {
        kicker: '🚚 التوصيل لكل مصر',
        title: 'سياسة الشحن والتوصيل',
        sections: [
            {
                heading: 'مدة التوصيل المتوقعة',
                points: [
                    'القاهرة والجيزة والإسكندرية: خلال 1 إلى 3 أيام عمل من تأكيد الطلب.',
                    'محافظات الدلتا والقناة: خلال 2 إلى 4 أيام عمل.',
                    'محافظات الصعيد والبحر الأحمر والمناطق الحدودية: خلال 3 إلى 5 أيام عمل.',
                ],
            },
            {
                heading: 'مصاريف الشحن والشحن المجاني',
                text: `تُحسب مصاريف الشحن بشفافية كاملة حسب المحافظة قبل تأكيد الطلب مباشرة. كما تحصل تلقائياً على شحن مجاني بالكامل لأي طلب تتجاوز قيمته ${freeThreshold.value}.`,
            },
        ],
    },
    privacy: {
        kicker: '🔒 حماية بياناتك',
        title: 'سياسة الخصوصية',
        sections: [
            {
                heading: 'كيف نحمي بياناتك الشخصية؟',
                text: 'نحترم خصوصيتك بالكامل في متجر باندا. البيانات التي تدخلها عند الطلب (الاسم، رقم الموبايل، المحافظة، والعنوان) تُستخدم حصرياً لتأكيد طلبك وتوصيل الشحنة إليك والتواصل معك بخصوص خدمة ما بعد البيع.',
            },
            {
                heading: 'التزامنا تجاهك',
                points: [
                    'لا نبيع أو نشارك بياناتك الشخصية مع أي جهات تسويقية خارجية.',
                    'لا نطلب منك أي بيانات بطاقات بنكية — الدفع يتم نقداً عند الاستلام بعد المعاينة.',
                    'يمكنك طلب حذف أو تعديل بياناتك في أي وقت عبر التواصل مع خدمة العملاء.',
                ],
            },
        ],
    },
}));

const current = computed(() => pages.value[props.page] || pages.value.about);
</script>
