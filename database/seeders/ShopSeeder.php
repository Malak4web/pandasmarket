<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\ProductCrossSell;
use App\Models\TaagerSetting;
use Illuminate\Database\Seeder;

class ShopSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Taager Egypt Settings
        TaagerSetting::current();

        // 2. All Egypt Governorates with exact 2026 Taager Egypt Shipping Rates (95 / 100 / 105 EGP)
        $governorates = [
            ['taager_province_id' => '1',  'name' => 'القاهرة', 'shipping_fee' => 95, 'delivery_days' => '1-2 أيام عمل'],
            ['taager_province_id' => '2',  'name' => 'الجيزة', 'shipping_fee' => 95, 'delivery_days' => '1-2 أيام عمل'],
            ['taager_province_id' => '3',  'name' => 'الإسكندرية', 'shipping_fee' => 95, 'delivery_days' => '2-3 أيام عمل'],
            ['taager_province_id' => '4',  'name' => 'القليوبية', 'shipping_fee' => 100, 'delivery_days' => '2-3 أيام عمل'],
            ['taager_province_id' => '5',  'name' => 'الدقهلية', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '6',  'name' => 'الشرقية', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '7',  'name' => 'الغربية', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '8',  'name' => 'المنوفية', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '9',  'name' => 'البحيرة', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '10', 'name' => 'كفر الشيخ', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '11', 'name' => 'دمياط', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '12', 'name' => 'بورسعيد', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '13', 'name' => 'الإسماعيلية', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '14', 'name' => 'السويس', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '16', 'name' => 'بني سويف', 'shipping_fee' => 100, 'delivery_days' => '2-4 أيام عمل'],
            ['taager_province_id' => '17', 'name' => 'الفيوم', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '18', 'name' => 'المنيا', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '19', 'name' => 'أسيوط', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '20', 'name' => 'سوهاج', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '21', 'name' => 'قنا', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '22', 'name' => 'الأقصر', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '15', 'name' => 'أسوان', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '23', 'name' => 'البحر الأحمر - الغردقة', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '24', 'name' => 'مطروح', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
            ['taager_province_id' => '25', 'name' => 'جنوب سيناء', 'shipping_fee' => 105, 'delivery_days' => '3-5 أيام عمل'],
        ];

        foreach ($governorates as $gov) {
            Governorate::updateOrCreate(['name' => $gov['name']], $gov);
        }

        // 3. Official Taager Egypt Top-Level Categories
        $categoriesData = [
            ['taager_id' => '1', 'name' => 'إلكترونيات', 'slug' => 'electronics', 'icon' => '⚡', 'description' => 'أحدث الأجهزة الذكية والإكسسوارات الإلكترونية', 'sort_order' => 1],
            ['taager_id' => '2', 'name' => 'ملابس', 'slug' => 'clothing', 'icon' => '👕', 'description' => 'أشيك الموديلات العصرية بأفضل الخامات', 'sort_order' => 2],
            ['taager_id' => '4', 'name' => 'الصحة والجمال', 'slug' => 'health-beauty', 'icon' => '✨', 'description' => 'منتجات العناية الشخصية والجمال الأصلية', 'sort_order' => 3],
            ['taager_id' => '5', 'name' => 'المنزل', 'slug' => 'home', 'icon' => '🏠', 'description' => 'أدوات منزلية ذكية توفر وقتك ومجهودك', 'sort_order' => 4],
            ['taager_id' => '3', 'name' => 'منتجات ترفيهية', 'slug' => 'entertainment', 'icon' => '🎮', 'description' => 'منتجات ترفيهية وهدايا مميزة للجميع', 'sort_order' => 5],
            ['taager_id' => '11', 'name' => 'عروض التوفير', 'slug' => 'deals', 'icon' => '🔥', 'description' => 'أقوى العروض والباقات بأسعار جملة', 'sort_order' => 6],
        ];

        $cats = [];
        foreach ($categoriesData as $c) {
            $cats[$c['slug']] = Category::updateOrCreate(['taager_id' => $c['taager_id']], $c);
        }

        // 4. Coupons
        $coupons = [
            ['code' => 'PANDA10', 'type' => 'percent', 'value' => 10, 'min_order' => 250, 'is_active' => true],
            ['code' => 'WELCOME50', 'type' => 'fixed', 'value' => 50, 'min_order' => 400, 'is_active' => true],
            ['code' => 'FREESHIP', 'type' => 'free_shipping', 'value' => 0, 'min_order' => 300, 'is_active' => true],
        ];
        foreach ($coupons as $cp) {
            Coupon::updateOrCreate(['code' => $cp['code']], $cp);
        }

        // 5. Starter Egypt Catalog (mirrors exact Taager Egypt SKUs & schema; live API sync updates/appends directly!)
        $productsData = [
            [
                'taager_product_id' => '23366',
                'taager_sku' => 'EG020104SHA399C711',
                'category_id' => $cats['clothing']->id,
                'title' => 'جاكيت الشبح New — خامة وتربروف مبطن فايبر تقيل',
                'slug' => 'ghost-jacket-new',
                'short_pitch' => 'أناقة شتوية ملفتة وتدفئة فائقة ضد الهوا والمطر — التصميم الأكثر مبيعاً في مصر هذا الموسم!',
                'description' => "جاكيت الشبح الجديد مصمم بخامة وتربروف عالية الجودة مقاومة للماء والرياح مع بطانة فايبر حراري تمنحك أقصى دفء وخفة في الحركة.\nمناسب للخروجات اليومية والجامعة والعمل مع سوستة معدنية قوية وجيوب جانبية عميقة.",
                'features' => [
                    'خامة وتربروف أصلية مقاومة للأمطار والهواء البارد',
                    'بطانة داخلية فايبر حراري ناعمة تحافظ على دفء الجسم',
                    'تقفيل مصري فاخر وسوستة معدنية متينة لا تصدأ',
                    'متوفر بجميع المقاسات من M حتى 2XL بقَصّة شبابية شيك',
                    'معاينة كاملة للخامة والمقاس قبل دفع أي جنيه للمندوب',
                ],
                'primary_image' => 'https://media.taager.com/4e13e66d-379e-4126-bfe5-0884a50e2726.jpg',
                'gallery' => [
                    'https://media.taager.com/4e13e66d-379e-4126-bfe5-0884a50e2726.jpg',
                    'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'Medium (M)', 'sku' => 'EG020104SHA399C711', 'in_stock' => true],
                    ['label' => 'Large (L)', 'sku' => 'EG020104SHA399C711', 'in_stock' => true],
                    ['label' => 'X Large (XL)', 'sku' => 'EG020104SHA399C711', 'in_stock' => true],
                    ['label' => '2X Large (2XL)', 'sku' => 'EG020104SHA399C711', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 205,
                'selling_price' => 345,
                'compare_at_price' => 490,
                'profit' => 140,
                'stock' => 29,
                'confirmation_rate' => 100,
                'badge' => 'الأكثر مبيعاً 🔥',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '12438',
                'taager_sku' => 'EG030301HEET99',
                'category_id' => $cats['home']->id,
                'title' => 'دفاية محمولة ووناسة 1500 Watt — تدفئة فورية وإضاءة هادئة',
                'slug' => 'portable-heater-1500w',
                'short_pitch' => 'دفّي غرفتك في ثواني مع استهلاك اقتصادي للكهرباء وأمان كامل للأطفال — 2 في 1 دفاية + وناسة!',
                'description' => "دفاية كهربائية محمولة بقوة 1500 وات بتقنية التسخين السيراميك السريع PTC، آمنة تماماً مع حساس فصل تلقائي عند السقوط.\nتعمل كدفاية قوية ووناسة بإضاءة ليلية دافئة وتصميم أنيق يناسب غرف النوم والمكاتب.",
                'features' => [
                    'تسخين فوري خلال 3 ثواني بتقنية السيراميك الآمنة PTC',
                    'حساس أمان يفصل الكهرباء تلقائياً في حالة الاهتزاز أو السقوط',
                    'مستويين للتدفئة + وضع مروحة + إضاءة وناسة ليلية مريحة',
                    'موفرة للكهرباء مقارنة بالدفايات التقليدية وصوت هادئ جداً',
                    'خفيفة الوزن ومزودة بمقبض لسهولة النقل بين الغرف',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1585338107529-13afc5f02586?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1585338107529-13afc5f02586?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1513694203232-719a280e022f?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'أسود ملكي', 'sku' => 'EG030301HEET99', 'in_stock' => true],
                    ['label' => 'أبيض لؤلؤي', 'sku' => 'EG030301HEET99', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 550,
                'selling_price' => 745,
                'compare_at_price' => 980,
                'profit' => 195,
                'stock' => 18,
                'confirmation_rate' => 98,
                'badge' => 'خصم 24% ⚡',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '24110',
                'taager_sku' => 'EG010205WATCH9U',
                'category_id' => $cats['electronics']->id,
                'title' => 'ساعة ذكية Ultra 9 Pro شاشة AMOLED + استرابين هدية',
                'slug' => 'smartwatch-ultra-9-pro',
                'short_pitch' => 'رد على مكالماتك، تابع إشعارات الواتساب وصحتك اليومية بشاشة AMOLED فائقة الوضوح وبطارية تدوم 5 أيام!',
                'description' => "ساعة Ultra 9 Pro الذكية بتصميم تيتانيوم أنيق وشاشة AMOLED كاملة تدعم اللغة العربية 100%.\nإمكانية إجراء واستقبال المكالمات عبر البلوتوث، قياس نبضات القلب والأكسجين والخطوات، مقاومة لرذاذ الماء.",
                'features' => [
                    'شاشة AMOLED 2.1 بوصة عالية السطوع واضحة تحت الشمس',
                    'دعم كامل للغة العربية في القوائم والرسائل وإشعارات واتساب',
                    'إجراء واستقبال المكالمات بصوت نقي مباشرة من الساعة',
                    'بطارية قوية تدوم من 4 إلى 6 أيام + شاحن لاسلكي سريع',
                    'هدية مجانية: استراب سيليكون رياضي + استراب أوشن شيك',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1579586337278-3befd40fd17a?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1579586337278-3befd40fd17a?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1546868871-7041f2a55e12?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'تيتانيوم برتقالي', 'sku' => 'EG010205WATCH9U', 'in_stock' => true],
                    ['label' => 'أسود ميتاليك', 'sku' => 'EG010205WATCH9U', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 420,
                'selling_price' => 649,
                'compare_at_price' => 899,
                'profit' => 229,
                'stock' => 14,
                'confirmation_rate' => 97,
                'badge' => 'عرض حصري 🎁',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '24155',
                'taager_sku' => 'EG010402BUDSPRO',
                'category_id' => $cats['electronics']->id,
                'title' => 'سماعة AirPods Pro ANC بعزل ضوضاء ذكي وصوت محيطي',
                'slug' => 'airpods-pro-anc-egypt',
                'short_pitch' => 'اعزل نفسك عن دوشة الشارع والمواصلات واستمتع بصوت نقي وبيز قوي مع مايك واضح جداً للمكالمات!',
                'description' => "سماعة لاسلكية بتقنية عزل الضوضاء النشط ANC ومكبر صوت ديناميكي نقي، تعمل مع جميع هواتف الأندرويد والآيفون فور فتح العلبة.\nمثالية للجيم، المواصلات، الشغل والمكالمات الطويلة.",
                'features' => [
                    'عزل ضوضاء حقيقي ANC + وضع الشفافية لسماع ما حولك',
                    'صوت ستيريو نقي وبيز عميق مع مايك مزدوج للمكالمات',
                    'اتصال فوري Bluetooth 5.3 مع أندرويد وآيفون',
                    'تعمل حتى 24 ساعة متواصلة مع علبة الشحن السريع',
                    'مقاومة للعرق ورذاذ الماء ومناسبة للرياضة والجيم',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1600294037681-c80b4cb5b434?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1600294037681-c80b4cb5b434?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'أبيض كلاسيك', 'sku' => 'EG010402BUDSPRO', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 290,
                'selling_price' => 450,
                'compare_at_price' => 650,
                'profit' => 160,
                'stock' => 23,
                'confirmation_rate' => 99,
                'badge' => 'تريند مصر 🔥',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '25008',
                'taager_sku' => 'EG040109BRUSH5I1',
                'category_id' => $cats['health-beauty']->id,
                'title' => 'فرشاة تصفيف وتجفيف الشعر الحرارية 5 في 1 — صالون في بيتك',
                'slug' => 'hair-styler-5in1',
                'short_pitch' => 'وفّري وقت ومصاريف الكوافير! فرد، ويفي، فوليوم وتجفيف في 5 دقايق بدون هيشان أو تقصف.',
                'description' => "مجموعة تصفيف الشعر المتكاملة 5 في 1 بتقنية الأيونات السالبة لحماية الشعر من الحرارة ومنحه لمعاناً طبيعياً ونعومة فائقة.\nتأتي مع 5 رؤوس قابلة للتبديل لكل التسريحات اليومية والمناسبات.",
                'features' => [
                    '5 رؤوس متنوعة: فرد، تجفيف، كيرلي، ويفي، وتكثيف الجذور',
                    'تقنية الأيونات السالبة تمنع الهيشان وتحمي الشعر من التقصف',
                    '3 درجات حرارة تناسب جميع أنواع الشعر (الناعم والويفي والكيرلي)',
                    'سلك دوّار 360 درجة لسهولة الاستخدام بدون تشابك',
                    'تصل لدرجة الحرارة المثالية في أقل من 30 ثانية',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1522338242992-e1a54906a8da?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1522338242992-e1a54906a8da?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'ذهبي وردي (Rose Gold)', 'sku' => 'EG040109BRUSH5I1', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 380,
                'selling_price' => 595,
                'compare_at_price' => 850,
                'profit' => 215,
                'stock' => 11,
                'confirmation_rate' => 97,
                'badge' => 'الأكثر طلباً للبنات ✨',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '25190',
                'taager_sku' => 'EG050211CHOPPER',
                'category_id' => $cats['home']->id,
                'title' => 'كبة كهربائية ستانلس 3 لتر بـ 6 شفرات — تفرم اللحوم والخضار في ثواني',
                'slug' => 'stainless-chopper-3l',
                'short_pitch' => 'وداعاً لتعب التقطيع! موتور نحاس قوي 800 وات وحلة ستانلس ضد الكسر لفرم اللحوم والبصل والملوخية في ثواني.',
                'description' => "كبة مطبخ احترافية بسعة 3 لتر من الستانلس ستيل الغذائي المقاوم للصدأ والكسر، مزودة بـ 6 شفرات حادة وموتور قوي بسرعتين لفرم اللحوم والدواجن والخضروات والمكسرات.",
                'features' => [
                    'حلة ستانلس ستيل أصلية سعة 3 لتر مقاومة للكسر والصدأ',
                    '6 شفرات فولاذية حادة جداً تفرم اللحوم في أقل من 10 ثواني',
                    'سرعتان للتحكم الكامل في درجة الفرم (ناعم أو خشن)',
                    'قاعدة مطاطية مانعة للانزلاق وسهلة الفك والتنظيف',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1556909114-f6e7ad7d3136?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1556909114-f6e7ad7d3136?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'ستانلس سعة 3 لتر', 'sku' => 'EG050211CHOPPER', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 360,
                'selling_price' => 549,
                'compare_at_price' => 750,
                'profit' => 189,
                'stock' => 19,
                'confirmation_rate' => 98,
                'badge' => 'اختيار ست البيت 🏠',
                'is_featured' => true,
            ],
            [
                'taager_product_id' => '25402',
                'taager_sku' => 'EG030107GAMEBOX',
                'category_id' => $cats['entertainment']->id,
                'title' => 'جهاز ألعاب ريترو Game Stick 4K مع 20,000 لعبة وذراعين لاسلكي',
                'slug' => 'retro-game-stick-4k',
                'short_pitch' => 'ارجع لأجمل ذكريات بلايستيشن وأتاري مع 20 ألف لعبة جاهزة مباشرة على أي شاشة HDMI بدون إنترنت!',
                'description' => "فلاشة ألعاب 4K HDMI تشتغل فوراً على التلفزيون وتضم أكثر من 20,000 لعبة كلاسيكية شهيرة (PS1، سيجا، أتاري، نينتندو) مع ذراعين تحكم لاسلكيين بجودة ممتازة.",
                'features' => [
                    'أكثر من 20,000 لعبة مدمجة جاهزة للتشغيل الفوري بدون نت',
                    'توصيل مباشر في مدخل HDMI لأي شاشة تلفزيون أو كمبيوتر',
                    'يأتي مع ذراعين تحكم لاسلكي للعب الثنائي مع العائلة والأصدقاء',
                    'إمكانية حفظ مراحل اللعب والرجوع لها في أي وقت',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1612287230202-1ff1d85d1bdf?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1612287230202-1ff1d85d1bdf?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'نسخة 64GB — 20,000 لعبة', 'sku' => 'EG030107GAMEBOX', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 410,
                'selling_price' => 625,
                'compare_at_price' => 850,
                'profit' => 215,
                'stock' => 16,
                'confirmation_rate' => 96,
                'badge' => 'هدية مثالية 🎮',
                'is_featured' => false,
            ],
            [
                'taager_product_id' => '25610',
                'taager_sku' => 'EG010815CARVAC',
                'category_id' => $cats['deals']->id,
                'title' => 'مكنسة سيارة ومنزل لاسلكية 3 في 1 بشفط جبار وشحن Type-C',
                'slug' => 'cordless-car-vacuum-3in1',
                'short_pitch' => 'نظّف عربيتك والكيبورد والكنب في دقيقة واحدة بدون أسلاك — شفط قوي + منفاخ هواء في جهاز بحجم كف اليد!',
                'description' => "مكنسة لاسلكية محمولة بقوة شفط عالية وتصميم مدمج تناسب السيارة والمكتب والمنزل، مزودة بفلتر HEPA قابل للغسيل وملحقات متعددة للوصول لأضيق الأماكن.",
                'features' => [
                    'قوة شفط عالية تنظف الأتربة وفتات الطعام وشعر الحيوانات بسهولة',
                    'تعمل كمكنسة + منفاخ هواء + شفاط أكياس تخزين',
                    'شحن سريع USB Type-C وبطارية تدوم طويلاً',
                    'فلتر HEPA قابل للغسيل وإعادة الاستخدام',
                ],
                'primary_image' => 'https://images.unsplash.com/photo-1558317374-067fb5f30001?auto=format&fit=crop&w=900&q=80',
                'gallery' => [
                    'https://images.unsplash.com/photo-1558317374-067fb5f30001?auto=format&fit=crop&w=900&q=80',
                ],
                'variants' => [
                    ['label' => 'أسود فحمي', 'sku' => 'EG010815CARVAC', 'in_stock' => true],
                ],
                'taager_wholesale_price' => 240,
                'selling_price' => 385,
                'compare_at_price' => 540,
                'profit' => 145,
                'stock' => 27,
                'confirmation_rate' => 98,
                'badge' => 'وفر 28% 🔥',
                'is_featured' => false,
            ],
        ];

        $created = [];
        foreach ($productsData as $p) {
            $price = $p['selling_price'];
            $twoTotal = ceil(($price * 2 * 0.88) / 5) * 5;
            $threeTotal = ceil(($price * 3 * 0.80) / 5) * 5;

            $p['bundle_offers'] = [
                [
                    'qty' => 1,
                    'label' => 'قطعة واحدة',
                    'badge' => null,
                    'unit_price' => $price,
                    'total_price' => $price,
                    'savings' => 0,
                    'free_shipping' => false,
                ],
                [
                    'qty' => 2,
                    'label' => 'قطعتين (وفر 12%)',
                    'badge' => 'الأكثر طلباً 🔥',
                    'unit_price' => round($twoTotal / 2, 2),
                    'total_price' => $twoTotal,
                    'savings' => max(0, ($price * 2) - $twoTotal),
                    'free_shipping' => false,
                ],
                [
                    'qty' => 3,
                    'label' => '3 قطع (وفر 20% + شحن مجاني)',
                    'badge' => 'أفضل قيمة 🎁',
                    'unit_price' => round($threeTotal / 3, 2),
                    'total_price' => $threeTotal,
                    'savings' => max(0, ($price * 3) - $threeTotal),
                    'free_shipping' => true,
                ],
            ];

            $p['faqs'] = [
                ['q' => 'هل متاح المعاينة قبل الاستلام؟', 'a' => 'نعم بالتأكيد، يمكنك فتح الشحنة ومعاينة المنتج بالكامل قبل دفع أي مبلغ للمندوب.'],
                ['q' => 'كم مدة التوصيل؟', 'a' => 'القاهرة والجيزة والإسكندرية خلال 1-3 أيام عمل، وباقي محافظات مصر خلال 2-5 أيام عمل.'],
                ['q' => 'هل يوجد ضمان استبدال واسترجاع؟', 'a' => 'نعم، معاك ضمان استبدال واسترجاع لمدة 14 يوم ضد أي عيب صناعة.'],
            ];

            $p['reviews'] = [
                ['name' => 'أحمد محمود', 'city' => 'القاهرة', 'rating' => 5, 'comment' => 'ممتاز جداً ونفس الوصف بالظبط، التوصيل كان سريع والمندوب محترم جداً.'],
                ['name' => 'منة الله خالد', 'city' => 'الإسكندرية', 'rating' => 5, 'comment' => 'طلبت عرض القطعتين ووفرت مبلغ حلو أوي، الخامة تحفة بصراحة.'],
                ['name' => 'مصطفى سعيد', 'city' => 'المنصورة', 'rating' => 5, 'comment' => 'ثاني مرة أطلب من باندا شوب وبصراحة سرعة في التأكيد وجودة مضمونة.'],
            ];

            $p['synced_at'] = now();
            $created[] = Product::updateOrCreate(['taager_sku' => $p['taager_sku']], $p);
        }

        // 6. Wire High-Converting Cross-Sells, Order Bumps & Post-Purchase 1-Click Upsells
        $count = count($created);
        foreach ($created as $i => $prod) {
            $bumpTarget = $created[($i + 1) % $count];
            $upsellTarget = $created[($i + 2) % $count];
            $cs1 = $created[($i + 3) % $count];
            $cs2 = $created[($i + 4) % $count];

            ProductCrossSell::updateOrCreate(
                ['product_id' => $prod->id, 'cross_sell_product_id' => $bumpTarget->id, 'type' => 'bump'],
                ['discount_percent' => 25, 'pitch' => 'أضف هذا المنتج لطلبك الآن بخصم فوري 25% بدون مصاريف شحن إضافية!', 'sort_order' => 1]
            );

            ProductCrossSell::updateOrCreate(
                ['product_id' => $prod->id, 'cross_sell_product_id' => $upsellTarget->id, 'type' => 'upsell'],
                ['discount_percent' => 30, 'pitch' => 'عرض حصري لمرة واحدة! أضف هذا المنتج لنفس الشحنة بخصم 30% وشحن مجاني', 'sort_order' => 1]
            );

            foreach ([$bumpTarget, $upsellTarget, $cs1, $cs2] as $idx => $target) {
                if ($target->id === $prod->id) {
                    continue;
                }
                ProductCrossSell::updateOrCreate(
                    ['product_id' => $prod->id, 'cross_sell_product_id' => $target->id, 'type' => 'cross_sell'],
                    ['discount_percent' => 15, 'pitch' => 'عملاء اشتروا هذا المنتج معاً', 'sort_order' => $idx + 1]
                );
            }
        }
    }
}
