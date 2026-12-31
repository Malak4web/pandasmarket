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

            <!-- Order Tracking & Store Strip -->
            <div style="margin-top:24px; padding:18px; border-radius:16px; background:var(--brand-cream-light); border:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
                <div>
                    <strong style="display:block; font-size:16px; margin-bottom:2px;">📦 هل لديك طلب حالي وتريد متابعته؟</strong>
                    <span style="font-size:13.5px; color:var(--muted);">يمكنك متابعة حالة شحنتك لحظة بلحظة باستخدام رقم الطلب أو رقم الموبايل.</span>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button class="btn btn-primary" @click="navigate('/track')">📦 تتبع طلبك</button>
                    <button class="btn btn-outline" @click="navigate('/')">🛍️ تصفح المتجر</button>
                </div>
            </div>
        </article>
    </div>
</template>

<script setup>
import { computed, watchEffect } from 'vue';
import { store, navigate, formatEGP, updatePageMeta } from '../store';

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
        kicker: '🐼 خدمة عملاء باندا',
        title: 'خدمة العملاء والمساعدة',
        sections: [
            {
                heading: 'إحنا هنا لخدمتك في كل خطوة',
                text: 'بمجرد تسجيل طلبك على متجر باندا، يقوم فريقنا بتأكيد بيانات الطلب معك قبل الشحن لضمان وصول الشحنة بدقة وسرعة، مع كامل حق المعاينة قبل الدفع.',
            },
            {
                heading: 'كيف تتابع طلبك بسهولة؟',
                points: [
                    '📦 تتبع حالة الشحنة: يمكنك متابعة طلبك لحظة بلحظة برقم الطلب أو رقم الموبايل من صفحة تتبع الطلب.',
                    '✅ تأكيد الطلب تلقائياً: يتم التواصل لتأكيد طلبك خلال 24 ساعة من تسجيله على الموقع.',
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
                    'يمكنك معاينة المنتج أمام مندوب الشحن قبل الاستلام، ومتابعة حالة أي طلب عبر صفحة تتبع الطلب في الموقع.',
                ],
            },
        ],
    },
    shipping: {
        kicker: '🚚 التوصيل لكل مصر',
        title: 'سياسة الشحن والتوصيل',
        sections: [
            {
                heading: 'مدة التوصيل المتوقعة (2 إلى 5 أيام عمل)',
                text: 'بعد تسجيل طلبك، يتم تأكيد البيانات خلال 24 ساعة ثم شحن الطلب فوراً عبر شركة الشحن ليصلك خلال 2 إلى 5 أيام عمل كحد أقصى حسب المحافظة:',
                points: [
                    'القاهرة والجيزة والإسكندرية ومحافظات الدلتا والقناة: خلال 2 إلى 3 أيام عمل من تأكيد الطلب.',
                    'محافظات الصعيد والبحر الأحمر: خلال 2 إلى 4 أيام عمل.',
                    'الوادي الجديد وجنوب سيناء ومرسى مطروح والمناطق الحدودية: خلال 3 إلى 5 أيام عمل.',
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
    faq: {
        kicker: '❓ إجابات سريعة وواضحة',
        title: 'الأسئلة الشائعة عن متجر باندا مصر',
        sections: [
            {
                heading: 'ما هو متجر باندا مصر (Panda Market)؟',
                text: 'متجر باندا مصر هو متجر إلكتروني مصري متخصص في المنتجات العملية للمنزل والإلكترونيات والصحة والجمال والملابس والترفيه بأسعار واضحة مع الدفع عند الاستلام وحق المعاينة الكاملة قبل الدفع.',
            },
            {
                heading: 'هل يمكنني معاينة المنتج قبل الدفع؟',
                text: 'نعم بالتأكيد! في متجر باندا لك الحق الكامل في فتح الشحنة ومعاينة المنتج والتأكد من جودته ومطابقته أمام مندوب الشحن قبل دفع أي مبلغ.',
            },
            {
                heading: 'ما هي طرق الدفع المتاحة؟',
                text: 'الدفع عند الاستلام (Cash on Delivery) متاح لجميع محافظات مصر بدون الحاجة لبطاقة بنكية أو دفع مسبق — ادفع كاش للمندوب بعد المعاينة.',
            },
            {
                heading: 'كم تستغرق مدة الشحن والتوصيل في مصر؟',
                text: 'يتم تأكيد الطلب خلال 24 ساعة ثم التوصيل خلال 2 إلى 3 أيام عمل للقاهرة والجيزة والإسكندرية والدلتا والقناة، و2 إلى 4 أيام عمل للصعيد والبحر الأحمر، و3 إلى 5 أيام عمل للمناطق الحدودية.',
            },
            {
                heading: 'متى أحصل على شحن مجاني وهل يوجد كود خصم؟',
                text: `تحصل تلقائياً على شحن مجاني بالكامل لأي طلب تتجاوز قيمته ${freeThreshold.value}، كما يتوفر شحن مجاني على عروض الـ 3 قطع، ويمكنك استخدام كود الخصم PANDA10 لخصم فوري 10%.`,
            },
            {
                heading: 'ما هي سياسة الاستبدال والاسترجاع؟',
                text: 'يوفر متجر باندا ضمان استبدال واسترجاع لمدة 14 يوم من تاريخ الاستلام في حالة وجود أي عيب صناعة أو عدم مطابقة للمواصفات، ويتحمل المتجر مصاريف الشحن بالكامل في حالة العيب أو الخطأ.',
            },
        ],
    },
}));

const current = computed(() => pages.value[props.page] || pages.value.about);

watchEffect(() => {
    if (current.value) {
        updatePageMeta({
            title: `${current.value.title} | باندا مصر`,
            description: current.value.sections?.[0]?.text || current.value.title,
            path: `/${props.page}`,
        });
    }
});
</script>
