<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCrossSell;
use App\Models\TaagerSetting;
use App\Models\TaagerSyncLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class SafkaService
{
    protected const BASE_URL = 'https://api.safka-eg.com/api/v1/public';

    protected TaagerSetting $settings;

    public function __construct()
    {
        $this->settings = TaagerSetting::current();
    }

    public function refreshSettings(): TaagerSetting
    {
        $this->settings = TaagerSetting::current()->fresh();

        return $this->settings;
    }

    public function getApiKey(): string
    {
        return trim((string) ($this->settings->api_key ?: env('SAFKA_API_KEY', '')));
    }

    public function hasCredentials(): bool
    {
        return $this->getApiKey() !== '';
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'api-safka-key' => $this->getApiKey(),
            ])
            ->timeout(30);
    }

    protected function log(string $action, string $status, string $summary, ?array $req = null, ?array $res = null, ?string $err = null): TaagerSyncLog
    {
        return TaagerSyncLog::create([
            'action' => $action,
            'status' => $status,
            'summary' => $summary,
            'request_payload' => $req,
            'response_payload' => $res,
            'error_message' => $err,
        ]);
    }

    public function testConnection(): array
    {
        if (! $this->hasCredentials()) {
            return ['ok' => false, 'message' => 'لم يتم إدخال مفتاح Safka Public API بعد.'];
        }

        try {
            $res = $this->client()->get('/price-list', ['page' => 1, 'size' => 5]);
            if ($res->successful()) {
                $count = (int) ($res->json('itemsCount') ?? count((array) $res->json('data')));
                $this->settings->update([
                    'last_sync_at' => now(),
                    'last_sync_status' => 'safka_connected',
                ]);
                $this->log('safka_test', 'success', "متصل بنجاح مع Safka Public API ({$count} محافظة متاحة)");

                return [
                    'ok' => true,
                    'provinces_count' => $count,
                    'message' => "متصل بنجاح مع صفقة (Safka Public API) ✅ — {$count} محافظة متاحة.",
                ];
            }

            $err = 'HTTP '.$res->status().': '.Str::limit($res->body(), 250);
            $this->log('safka_test', 'error', 'فشل الاتصال بـ Safka Public API', null, null, $err);

            return ['ok' => false, 'message' => 'رفض خادم صفقة الاتصال: '.$err];
        } catch (Throwable $e) {
            $this->log('safka_test', 'error', 'خطأ شبكة مع Safka', null, null, $e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Sync all 27 Egyptian governorates, shipping prices, and default city IDs from Safka Public API.
     */
    public function syncProvinces(): array
    {
        if (! $this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إدخال مفتاح Safka API أولاً.'];
        }

        try {
            $res = $this->client()->get('/price-list', ['page' => 1, 'size' => 100]);
            if (! $res->successful()) {
                $err = 'HTTP '.$res->status().': '.Str::limit($res->body(), 250);
                $this->log('safka_sync_provinces', 'error', 'فشل سحب المحافظات من صفقة', null, null, $err);

                return ['ok' => false, 'message' => 'فشل سحب المحافظات: '.$err];
            }

            $rows = (array) ($res->json('data') ?? []);
            $synced = 0;
            $activeNames = [];

            foreach ($rows as $row) {
                if (array_key_exists('is_active', $row) && ! $row['is_active']) {
                    continue;
                }
                $safkaId = trim((string) ($row['_id'] ?? ''));
                $name = trim((string) ($row['governorateNameAr'] ?? $row['governorateName'] ?? ''));
                if ($safkaId === '' || $name === '') {
                    continue;
                }

                $fee = (float) ($row['price'] ?? 95);
                $cities = is_array($row['cities'] ?? null) ? $row['cities'] : [];
                $firstCityId = ! empty($cities[0]['id']) ? (string) $cities[0]['id'] : null;

                Governorate::where('taager_province_id', $safkaId)
                    ->where('name', '!=', $name)
                    ->update(['taager_province_id' => null]);

                Governorate::updateOrCreate(
                    ['name' => $name],
                    [
                        'taager_province_id' => $safkaId,
                        'safka_city_id' => $firstCityId,
                        'shipping_fee' => $fee > 0 ? $fee : 95,
                        'delivery_days' => $fee <= 85 ? '2-3 أيام عمل' : ($fee <= 95 ? '2-4 أيام عمل' : '3-5 أيام عمل'),
                        'is_active' => true,
                    ]
                );
                $activeNames[] = $name;
                $synced++;
            }

            if (count($activeNames) > 0) {
                Governorate::whereNotIn('name', $activeNames)->update(['is_active' => false]);
            }

            $this->log('safka_sync_provinces', 'success', "تمت مزامنة {$synced} محافظة مصرية من صفقة ✅");

            return ['ok' => true, 'synced' => $synced, 'message' => "تمت مزامنة {$synced} محافظة من صفقة بنجاح ✅"];
        } catch (Throwable $e) {
            $this->log('safka_sync_provinces', 'error', 'استثناء أثناء مزامنة المحافظات من صفقة', null, null, $e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Ensure our 5 clean Panda storefront categories exist and are active.
     */
    protected function ensureStoreCategories(): array
    {
        $defs = [
            ['slug' => 'electronics', 'name' => 'إلكترونيات', 'icon' => '⚡', 'sort_order' => 1],
            ['slug' => 'clothing', 'name' => 'ملابس', 'icon' => '👕', 'sort_order' => 2],
            ['slug' => 'health-beauty', 'name' => 'الصحة والجمال', 'icon' => '✨', 'sort_order' => 3],
            ['slug' => 'home', 'name' => 'المنزل', 'icon' => '🏠', 'sort_order' => 4],
            ['slug' => 'entertainment', 'name' => 'منتجات ترفيهية', 'icon' => '🎮', 'sort_order' => 5],
        ];

        $map = [];
        $activeIds = [];
        foreach ($defs as $d) {
            $cat = Category::where('slug', $d['slug'])->orWhere('name', $d['name'])->first();
            if ($cat) {
                $cat->update([
                    'name' => $d['name'],
                    'slug' => $d['slug'],
                    'icon' => $d['icon'],
                    'parent_id' => null,
                    'sort_order' => $d['sort_order'],
                    'is_active' => true,
                ]);
            } else {
                $cat = Category::create([
                    'name' => $d['name'],
                    'slug' => $d['slug'],
                    'icon' => $d['icon'],
                    'parent_id' => null,
                    'sort_order' => $d['sort_order'],
                    'is_active' => true,
                ]);
            }
            $map[$d['slug']] = $cat;
            $activeIds[] = $cat->id;
        }

        Category::whereNotIn('id', $activeIds)->update(['is_active' => false]);

        return $map;
    }

    public function classifyCategory(string $title, string $desc, array $catMap): Category
    {
        $t = mb_strtolower(trim($title));
        $d = mb_strtolower(trim($desc));

        $has = static function (string $haystack, array $needles): bool {
            foreach ($needles as $n) {
                if ($n !== '' && str_contains($haystack, $n)) {
                    return true;
                }
            }

            return false;
        };

        // ------------------------------------------------------------------
        // PASS 1: HIGH-PRECISION TITLE RULES (Priority order prevents collisions)
        // ------------------------------------------------------------------

        // 0. Explicit Phones & Decorative LED Lights that contain words like "ألعاب" or "نظارة"
        if ($has($t, ['موبايل', 'إضاءة الألعاب النارية', 'نظارة إضاءة'])) {
            return $catMap['electronics'];
        }

        // 1. Toys, Games, Kids Play & Entertainment (checked BEFORE electronics so LED/USB toys stay here)
        $entertainmentTitle = [
            'لعبة', 'لعبه', 'ألعاب', 'العاب', 'بازل', 'ليجو', 'الليجو', 'صلصال', 'فخار',
            'دبدوب', 'عروسة', 'العروسة', 'عروسه', 'بغبغان', 'سبايدر مان', 'الأخطبوط الراقص',
            'الفقاعات', 'البابلز', 'بيانو', 'تلوين', 'الرسم', 'سبورة', 'سبوره', 'السبورة',
            'كرة قدم', 'تنس', 'بينج بونج', 'ملاكم', 'سكيت بورد', 'نطاطة', 'نطاطه', 'الكرة النطاطه',
            'سلم البط', 'صيد السمك', 'المرح الموسيقية', 'الأستعراض', 'الاستعراض', 'مضرب بطوط',
            'سجادة الأطفال', 'سجادة البيانو', 'ترابيزة الليجو', 'طارة القيادة الموسيقية',
            'عصفور طائر للقطط', 'الحيوانات الأليفة', 'الكلاب', 'أنابيب الاحتفالات', 'glow sticks',
            'r36s', 'retroplay', 'game stick', 'بلايستيشن', 'صنارة', 'عوامة',
            'تابلت التعليم', 'كتب تعليمية', 'كتاب الادراك', 'كتاب التلوين', 'قارئ كروت إلكتروني',
            'ساعة الابطال الخارقين', 'قفص عصافير', 'طاولة السفر الذكية للأطفال', 'طاولة السفر للأطفال',
            'مشاية اطفال', 'مشاية أطفال', 'كرسي هزاز للأطفال', 'كرسي أمان الأطفال', 'سوار حماية الأطفال',
            'حمالة الأطفال', 'خوذة واقية للأطفال', 'وسادة حماية الطفل', 'ناموسية بيبي', 'حزام أمان الأطفال',
            'ميدالية الكاسيت', 'قلم الرسم 3d',
        ];
        if ($has($t, $entertainmentTitle)) {
            return $catMap['entertainment'];
        }

        // 2. Explicit Fashion/Wallets/Bags/Clothing Accessories (checked BEFORE health-beauty so "محفظة جلد طبيعي" goes to clothing!)
        $clothingTitle = [
            'أحزمة تثبيت الملابس', 'تثبيت الملابس', 'تقصير البناطيل', 'البناطيل', 'جاكيت', 'تيشيرت', 'بنطلون',
            'سويت شيرت', 'هودي', 'قميص', 'فستان', 'عباية', 'بيجامة', 'شراب', 'حذاء', 'كوتشي',
            'شنطة تسوق', 'شنطة الجيم', 'شنطة crossbody', 'محفظة', 'نظارة شمس', 'طاقية شمسية', 'طاقية الارنوب',
            'سلسلة القلب', 'ماسك الشبح', 'كيس غسيل الأحذية', 'مناديل تنظيف للأحذية', 'كريم إزالة البقع والأوساخ من الأحذية',
        ];
        if ($has($t, $clothingTitle)) {
            return $catMap['clothing'];
        }

        // 3. Health, Beauty, Personal Care, Grooming, Fitness & Medical (checked BEFORE electronics & home)
        $healthBeautyTitle = [
            'حلاقة', 'الحلاقه', 'الحلاقة', 'تنعيم', 'التنعيم', 'إزالة الشعر', 'ازالة الشعر', 'إزالة شعر', 'ازالة شعر',
            'مكواة الشعر', 'مكواة فرد الشعر', 'مكواة تمويج', 'مكواة لف', 'مصفف الشعر', 'مصفف الرموش',
            'مجفف الشعر', 'فرشاة شعر', 'فرشاة تصفيف', 'فرشاة فرد الشعر', 'فرشاة الشعر', 'فرشة الليزر',
            'مشط', 'المشط الحراري', 'بروكاب', 'القبعة الحرارية للشعر', 'كثافة الشعر', 'الشعر الأبيض', 'تنشيف الشعر',
            'بشرة', 'البشرة', 'البشره', 'الوجه', 'الوجة', 'التجاعيد', 'نحت الوجه', 'شد الوجه', 'الرؤوس السوداء', 'المسام',
            'مساج', 'مساچ', 'تدليك', 'الاسترخاء العضلي', 'استرخاء العضلات', 'الحجامة', 'الدورة الدموية',
            'أسنان', 'الأسنان', 'الاسنان', 'مانكير', 'بادكير', 'البادكير', 'الأظافر', 'الأذن', 'القدمين', 'القدم', 'الكعبين', 'كعب جل',
            'مكياج', 'المكياج', 'شمع', 'wax pro', 'فلاوليس', 'kemei', 'vgr', 'كيمي', 'سيلوليت', 'الزوائد الجلدية',
            'تخسيس', 'مشد', 'حزام ضهر', 'حزام شداد الضهر', 'استقامة الظهر', 'مسند الضهر', 'حزام التدفئة الذكي', 'حزام الحمل',
            'دعامة الركبة', 'دعم وتقوية الركبة', 'مثبت الركبة', 'الركبة الحراري', 'الركبة الرياضية',
            'تمرين', 'تمارين', 'التمرين', 'التمارين', 'عضلات', 'قبضة اليد', 'معصم اليد', 'أربطة المقاومة', 'مقاومة العضلات',
            'العقلة', 'اللياقة', 'fittwist', 'ملاكمة', 'تقوية الاعصاب', 'جوارب ضاغطة طبية', 'طبي', 'طبية',
            'ترمومتر', 'ضغط الدم', 'الأكسجين', 'نبض الجنين', 'استنشاق', 'منبه الأدوية', 'الصداع', 'الشخير', 'الدوالي', 'السموم',
            'مصحح إبهام', 'سماعة تكبير الصوت', 'تحسين السمع', 'شفط مخاط', 'شفاط مخاط', 'شفاط المخاط',
            'شفاط حليب', 'شفاط الحليب', 'العناية بالاطفال', 'تدفئة رضاعات', 'طاقية استحمام', 'استحمام', 'ليفة سيلكون',
            'سوار تتبع المؤشرات الصحية', 'مبولة', 'جامع البول', 'ميزان أشخاص', 'in boody', 'العناية الشخصية', 'العناية بالبشرة',
            'العنايه بالبشرة', 'العناية بالأظافر', 'العناية بالقدمين', 'العناية بالوجه', 'لاصقات مانع التعرق',
            'عطر', 'برفان', 'سيروم', 'صابونة', 'واقي وجه',
        ];
        if ($has($t, $healthBeautyTitle)) {
            return $catMap['health-beauty'];
        }

        // 4. Kitchen, Home, Cleaning, Tools, Hardware & Car Accessories (non-electronic)
        $homeTitle = [
            'سكاكين', 'سكين', 'خضار', 'خضروات', 'الخضروات', 'الخضار', 'تقطيع', 'التقطيع', 'قطاعة', 'قطّاعة', 'قطاعه', 'مبشرة', 'قشارة',
            'كبة', 'كبه', 'مقلاة', 'شواية', 'شوايه', 'طهي', 'الطهي', 'تحمير', 'بوتجاز', 'فشار', 'القطايف', 'سمبوسه', 'الممبار', 'السجق',
            'توابل', 'التوابل', 'البهارات', 'الزيت', 'زيوت وحبوب', 'الطعام', 'طعام', 'حفظ الطعام', 'تخزين الطعام', 'الثوم', 'بذور التمر',
            'القهوة', 'القهوه', 'نسكافية', 'المشروبات', 'سموذي', 'السموذي', 'خلاط', 'ملعقة القياس', 'مطبخ', 'المطبخ', 'الأطباق', 'الأكواب',
            'لانش بوكس', 'حوض', 'الحوض', 'حنفية', 'حنفيه', 'صنبور', 'دش', 'صابون', 'الصابون', 'الحمام', 'حمام', 'تواليت', 'المراحض', 'التواليت', 'البلاعات',
            'شرشوبه', 'مساحة', 'المساحة', 'جردل', 'موب', 'تنظيف', 'التنظيف', 'تتظيف', 'منظف', 'دهون', 'الدهون', 'الصدأ', 'الصداء', 'البقع', 'الملصقات', 'الخشب',
            'غسالة', 'الغسالة', 'الغساله', 'منشر', 'المنشر', 'شماعة', 'الشماعة', 'مكواة البخار', 'كرمشة الملابس', 'الوبرة', 'الوبره', 'تجفيف الملابس', 'تجفيف الأحذية', 'مجفف ومعقم الأحذية', 'بهتان للملابس', 'تثبيت الملاية', 'دولاب الأحذية', 'فوطة', 'فوط',
            'ثلاجة', 'الثلاجة', 'تكييف', 'التكييف', 'التكيف', 'دفاية', 'سخان', 'بلاطة', 'مروحة', 'مروحه', 'مكنسة', 'المكنسة', 'مضرب صاعق', 'صراصير', 'الناموس', 'الحشرات',
            'رف ', 'الرف ', 'ركنة', 'ترابيزة متحركة', 'الترابيزة الجانبية', 'ستاند', 'دواسة', 'مفرش', 'كفر', 'ستيكر', 'رول دهان', 'دهان', 'بوية', 'مسدس بخاخ',
            'صيانة', 'الصيانة', 'مفاتيح', 'مفتاح ربط', 'مفك', 'المفكات', 'كماشة', 'مثقاب', 'المثقاب', 'شنيور', 'الشنيور', 'منشار', 'المنشار', 'لحام', 'لاصق', 'اللزق', 'عازل', 'العازل', 'سيلانت', 'السيلانت', 'مالئ فراغات', 'مسامير', 'مسدس تثبيت', 'بديل المسمار', 'ميزان الليزر', 'قشارة الأسلاك', 'تناية', 'التقاط مغناطيسية',
            'نقل وتحريك الأثاث', 'محرك الأجهزة المنزلية', 'أمان الأبواب', 'غالق الباب', 'إطفاء الحرائق', 'دسبنسر', 'حامل المياه', 'مضخة', 'رشاش', 'الخرطوم', 'حدائق', 'الحدائق',
            'سيارة', 'السيارة', 'السياره', 'السيارات', 'العربية', 'للعربية', 'صاج السيارة', 'الإطارات', 'كمبروسور', 'زجاج السياره', 'حاجب الشمس', 'حامل اكواب', 'ظهر كرسي السيارة', 'مياة المساحات',
            'وسادة التدفئة', 'مخدة الرقبه', 'كرسي محمول', 'كرسي الصلاة', 'شيزلونج', 'الكرسي العائم', 'بين باج', 'خداديه', 'طقم الصلاه', 'لوحة القرآن', 'فواحة', 'بخاخ السوائل', 'تورش', 'كاتيل', 'الكاتيل', 'ربط وغلق الأكياس', 'لحام الاكياس', 'بلاور', 'منفاخ الهواء', 'منفاخ',
            'تسخين الأكواب', 'الشواء', 'الرحلات المحمولة', 'شواية التخييم', 'منظم الأكسسورات', 'منظم الحوض', 'شريط ديكوريشن', 'معالج السلك',
        ];
        $carElectronics = ['شاحن سيارة', 'شاحن باور كار', 'داش كام', 'كشف أعطال', 'حامل موبايل', 'حامل وماسك موبايل', 'مرآة المكياج للسيارة بإضاءة'];
        if ($has($t, $homeTitle) && ! $has($t, $carElectronics)) {
            if ($has($t, ['موبايل', 'كاميرا', 'شاحن', 'باور بانك', 'لابتوب', 'تابلت', 'سماعة', 'مايك', 'ميكروفون', 'كيبورد', 'بلوتوث', 'واي فاي', 'wifi', 'طابعة']) && ! $has($t, ['سماعة دش'])) {
                return $catMap['electronics'];
            }

            return $catMap['home'];
        }

        // 5. Electronics, Smart Gadgets, Chargers, Lighting, Audio, Cameras
        $electronicsTitle = [
            'شاحن', 'كابل', 'باور بانك', 'موبايل', 'nokia', 'هاتف', 'الهاتف', 'تليفون',
            'حامل موبايل', 'حامل وماسك موبايل', 'حامل لابتوب', 'حامل اللابتوب', 'حامل تابلت',
            'كاميرا', 'داش كام', 'كاشف أجهزة التجسس', 'ميكروفون', 'مايك', 'سبيكر', 'راديو', 'بلوتوث', 'wifi', 'واي فاي',
            'كيبورد', 'ماوس', 'طابعة حرارية', 'قفل البصمة', 'كشف أعطال السيارات',
            'كشاف', 'لمبة', 'أباجورة', 'اباجورة', 'إضاءة', 'اضاءة', 'ستارة نور', 'ستارة بهجة', 'ستارة الفوانيس', 'ستارة فوانيس', 'ستارة شبك نور',
            'ليد', 'led', 'بروجكتور', 'بروجيكتور', 'ساعة ومنبه', 'مشترك', 'المشترك الذكي', 'دواية', 'الدواية الذكية',
            'ولاعة', 'الولاعه', 'ميدالية الطوارئ', 'قلم المحترفين', 'لوجو السياره المضئ', 'سماعة', 'سماعه',
        ];
        if ($has($t, $electronicsTitle)) {
            return $catMap['electronics'];
        }

        // ------------------------------------------------------------------
        // PASS 2: FALLBACK TO DESCRIPTION ONLY IF TITLE WAS AMBIGUOUS
        // ------------------------------------------------------------------
        if ($has($d, ['أطفال', 'اطفال', 'لعبة', 'ألعاب', 'تلوين'])) {
            return $catMap['entertainment'];
        }
        if ($has($d, ['بشرة', 'شعر', 'مساج', 'حلاقة', 'تجميل', 'تمارين', 'رياضية'])) {
            return $catMap['health-beauty'];
        }
        if ($has($d, ['مطبخ', 'تنظيف', 'منزل', 'سيارة', 'صيانة'])) {
            return $catMap['home'];
        }
        if ($has($d, ['شاحن', 'بلوتوث', 'usb', 'type-c', 'كاميرا', 'موبايل'])) {
            return $catMap['electronics'];
        }

        return $catMap['home'];
    }

    /**
     * Full automatic sync of all available Safka products + 27 governorates.
     * Deactivates all old non-Safka (Taager) products cleanly!
     */
    public function syncFullCatalog(): array
    {
        if (! $this->hasCredentials()) {
            return ['ok' => false, 'message' => 'يرجى إدخال مفتاح Safka API أولاً.'];
        }

        @set_time_limit(0);

        $provRes = $this->syncProvinces();
        if (! ($provRes['ok'] ?? false)) {
            return $provRes;
        }

        $catMap = $this->ensureStoreCategories();
        $syncedIds = [];
        $page = 1;
        $totalPages = 1;
        $size = 50;

        try {
            while ($page <= $totalPages && $page <= 40) {
                $res = $this->client()->get('/products', [
                    'page' => $page,
                    'size' => $size,
                ]);

                if (! $res->successful()) {
                    $err = 'HTTP '.$res->status().': '.Str::limit($res->body(), 250);
                    $this->log('safka_sync_catalog', 'error', "فشل سحب صفحة {$page} من صفقة", null, null, $err);
                    break;
                }

                $json = $res->json() ?? [];
                $items = (array) ($json['data'] ?? []);
                $totalPages = max(1, (int) ($json['pages'] ?? 1));

                foreach ($items as $raw) {
                    $product = $this->upsertFromSafkaProduct($raw, $catMap);
                    if ($product) {
                        $syncedIds[] = $product->id;
                    }
                }

                if (count($items) < $size) {
                    break;
                }
                $page++;
            }

            $deactivated = 0;
            if (count($syncedIds) > 0) {
                $deactivated = Product::whereNotIn('id', $syncedIds)->update(['is_active' => false]);
            }

            $this->wireMissingCrossSells();

            $activeCount = Product::where('is_active', true)->count();
            $this->settings->update([
                'last_sync_at' => now(),
                'last_sync_status' => "safka_sync_{$activeCount}_products",
            ]);

            $this->log(
                'safka_sync_catalog',
                'success',
                "مزامنة شاملة مع صفقة: {$activeCount} منتج متاح و {$provRes['synced']} محافظة (تم إخفاء {$deactivated} منتج قديم/غير متاح)"
            );

            return [
                'ok' => true,
                'synced' => count($syncedIds),
                'active_products' => $activeCount,
                'provinces_synced' => $provRes['synced'] ?? 0,
                'deactivated_old' => $deactivated,
                'message' => "تمت المزامنة الشاملة مع صفقة بنجاح ✅ ({$activeCount} منتج متاح و ".($provRes['synced'] ?? 0).' محافظة)',
            ];
        } catch (Throwable $e) {
            $this->log('safka_sync_catalog', 'error', 'استثناء أثناء مزامنة منتجات صفقة', null, null, $e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Refresh a single product live from GET /api/v1/public/product/{_id}.
     */
    public function refreshProduct(Product $product): Product
    {
        if (! $product->taager_product_id || ! $this->hasCredentials()) {
            return $product;
        }

        try {
            $res = $this->client()->get('/product/'.$product->taager_product_id);
            if (! $res->successful()) {
                return $product;
            }
            $raw = $res->json('product') ?? $res->json('data') ?? null;
            if (! is_array($raw) || empty($raw['_id'])) {
                return $product;
            }

            $catMap = $this->ensureStoreCategories();
            $updated = $this->upsertFromSafkaProduct($raw, $catMap, $product);

            return $updated ? $updated->fresh('category') : $product;
        } catch (Throwable) {
            return $product;
        }
    }

    public function upsertFromSafkaProduct(array $raw, ?array $catMap = null, ?Product $existing = null): ?Product
    {
        $safkaId = trim((string) ($raw['_id'] ?? ''));
        $title = trim((string) ($raw['name'] ?? ''));
        $barcode = trim((string) ($raw['barcode'] ?? ('SK-'.substr($safkaId, -6))));
        if ($safkaId === '' || $title === '') {
            return null;
        }

        $catMap ??= $this->ensureStoreCategories();
        $isActiveFlag = (bool) ($raw['is_active'] ?? true);

        // Parse properties (variants)
        $props = is_array($raw['properties'] ?? null) ? $raw['properties'] : [];
        $variantsList = [];
        $totalStock = 0;
        $anyAvailable = false;
        $baseCost = (float) ($raw['sale_price'] ?? 0);

        foreach ($props as $prop) {
            $pId = trim((string) ($prop['_id'] ?? ''));
            $pKey = trim((string) ($prop['key'] ?? 'قياسي'));
            $pQty = (int) ($prop['value'] ?? 0);
            $pCost = (float) ($prop['sale_price'] ?? $baseCost);
            $pAvail = (bool) ($prop['is_available'] ?? true) && $pQty > 0;

            if ($pAvail) {
                $anyAvailable = true;
                $totalStock += $pQty;
                if ($baseCost <= 0 && $pCost > 0) {
                    $baseCost = $pCost;
                }
            }

            $variantsList[] = [
                'label' => $pKey ?: 'قياسي',
                'sku' => $barcode,
                'legacy_id' => $pId,
                'cost' => $pCost,
                'stock' => $pQty,
                'in_stock' => $pAvail,
            ];
        }

        $isOrderable = $isActiveFlag && $anyAvailable && $totalStock > 0;

        // Parse selling price: prefer Safka's suggested selling price in `note` if present, else markup
        $wholesale = $baseCost > 0 ? $baseCost : 150;
        $note = trim((string) ($raw['note'] ?? ''));
        $suggestedSelling = 0.0;
        if ($note !== '' && preg_match('/سعر\s*البيع\s*(?:المقترح)?\s*[:\-]?\s*(\d+)/u', $note, $m)) {
            $suggestedSelling = (float) $m[1];
        }
        $minProfit = max(60, (float) ($this->settings->min_profit_egp ?? 60));
        $markupPct = max(25, (float) ($this->settings->default_markup_percent ?? 35));
        $markupPrice = round($wholesale * (1 + ($markupPct / 100)));
        $sellingPrice = max($suggestedSelling, $markupPrice, $wholesale + $minProfit);
        $sellingPrice = ceil($sellingPrice / 5) * 5;
        $compareAt = ceil(($sellingPrice * 1.25) / 5) * 5;

        // Images
        $images = [];
        if (! empty($raw['image'])) {
            $images[] = $this->normalizeImageUrl((string) $raw['image']);
        }
        foreach ((array) ($raw['images'] ?? []) as $img) {
            if (is_string($img) && trim($img) !== '') {
                $images[] = $this->normalizeImageUrl($img);
            }
        }
        $images = array_values(array_unique(array_filter($images)));
        $primaryImg = $images[0] ?? 'https://safka.fra1.cdn.digitaloceanspaces.com/media/products/placeholder.jpg';

        // Description & FAQs (preserve spaces/newlines across HTML block tags)
        $descPlain = $this->cleanHtmlText((string) ($raw['description'] ?? ''));
        $desc = $descPlain !== '' ? $descPlain : ($title."\n\nمنتج أصلي متوفر بشحن سريع لجميع محافظات مصر والدفع عند الاستلام مع المعاينة.");
        $shortPitch = Str::limit(preg_replace('/\s+/', ' ', $desc), 185);

        $faqs = [];
        foreach ((array) ($raw['faqs'] ?? []) as $fq) {
            if (! empty($fq['question']) && ! empty($fq['answer']) && ($fq['is_active'] ?? true)) {
                $q = $this->cleanHtmlText((string) $fq['question']);
                $a = $this->cleanHtmlText((string) $fq['answer']);
                if ($q !== '' && $a !== '') {
                    $faqs[] = ['q' => $q, 'a' => $a];
                }
            }
        }
        if (empty($faqs)) {
            $faqs = $this->defaultFaqs();
        }

        $category = $this->classifyCategory($title, $desc, $catMap);
        $bundles = $this->buildBundles($sellingPrice, $wholesale);

        $existing ??= Product::where('taager_product_id', $safkaId)->orWhere('taager_sku', $barcode)->first();

        $payload = [
            'taager_product_id' => $safkaId,
            'taager_sku' => $barcode,
            'category_id' => $category->id,
            'title' => $title,
            'short_pitch' => $shortPitch,
            'description' => $desc,
            'features' => $this->buildLandingFeatures($desc),
            'faqs' => $faqs,
            'primary_image' => $primaryImg,
            'gallery' => count($images) ? $images : [$primaryImg],
            'variants' => $variantsList,
            'taager_wholesale_price' => $wholesale,
            'selling_price' => $sellingPrice,
            'compare_at_price' => $compareAt,
            'profit' => max(0, $sellingPrice - $wholesale),
            'bundle_offers' => $bundles,
            'stock' => $isOrderable ? $totalStock : 0,
            'is_active' => $isOrderable,
            'taager_raw' => $raw,
            'synced_at' => now(),
        ];

        if ($existing) {
            // Preserve admin's custom/bulk selling price if manually adjusted (base_selling_price is set)
            if ($existing->base_selling_price !== null) {
                $payload['selling_price'] = (float) $existing->selling_price;
                $payload['compare_at_price'] = (float) $existing->compare_at_price;
                $payload['profit'] = max(0, round($payload['selling_price'] - $wholesale, 2));
                $payload['bundle_offers'] = $this->buildBundles($payload['selling_price'], $wholesale);
            }
            $existing->update($payload);

            return $existing;
        }

        $payload['slug'] = $this->uniqueProductSlug($title, $safkaId);
        $payload['reviews'] = $this->defaultReviews();
        $payload['confirmation_rate'] = 98;
        $payload['badge'] = $totalStock <= 25 ? 'كمية محدودة 🔥' : 'متاح الآن ⚡';
        $payload['is_featured'] = $totalStock >= 50 && ! self::isNicheOrSensitiveTitle($title);

        return Product::create($payload);
    }

    /**
     * Push customer order directly to Safka Public API (POST /api/v1/public/orders).
     */
    public function pushOrder(Order $order): array
    {
        $order->loadMissing(['items.product', 'governorate']);

        if (! $this->hasCredentials()) {
            $order->update([
                'taager_sync_status' => 'local_only',
                'taager_status' => 'بانتظار إدخال مفتاح Safka API',
            ]);

            return ['ok' => false, 'message' => 'مفتاح Safka API غير مضاف بعد.'];
        }

        $gov = $order->governorate ?: Governorate::where('name', $order->governorate_name)->first();
        $shippingGovId = trim((string) ($gov?->taager_province_id ?? ''));
        $cityId = trim((string) ($gov?->safka_city_id ?? ''));

        if ($shippingGovId === '') {
            $this->syncProvinces();
            $gov = Governorate::where('name', $order->governorate_name)->first();
            $shippingGovId = trim((string) ($gov?->taager_province_id ?? ''));
            $cityId = trim((string) ($gov?->safka_city_id ?? ''));
        }

        if ($shippingGovId === '') {
            $err = "المحافظة ({$order->governorate_name}) غير مربوطة بمعرف صفقة.";
            $order->update(['taager_sync_status' => 'failed', 'taager_response' => ['error' => $err]]);
            $this->log('safka_push_order', 'error', "فشل إرسال الطلب {$order->order_number} لصفقة", null, null, $err);

            return ['ok' => false, 'message' => $err];
        }

        $safkaItems = [];
        $totalCost = 0.0;

        foreach ($order->items as $item) {
            $product = $item->product;
            if (! $product || ! $product->taager_product_id) {
                $err = "المنتج ({$item->title}) غير مربوط بصفقة.";
                $order->update(['taager_sync_status' => 'failed', 'taager_response' => ['error' => $err]]);
                $this->log('safka_push_order', 'error', "فشل إرسال الطلب {$order->order_number} لصفقة", null, null, $err);

                return ['ok' => false, 'message' => $err];
            }

            $propertyId = $this->resolvePropertyId($product, $item->variant_label);
            if ($propertyId === '') {
                $product = $this->refreshProduct($product);
                $propertyId = $this->resolvePropertyId($product, $item->variant_label);
            }

            if ($propertyId === '') {
                $err = "لا يوجد مقاس/خاصية متاحة للمنتج ({$item->title}) في صفقة.";
                $order->update(['taager_sync_status' => 'failed', 'taager_response' => ['error' => $err]]);
                $this->log('safka_push_order', 'error', "فشل إرسال الطلب {$order->order_number} لصفقة", null, null, $err);

                return ['ok' => false, 'message' => $err];
            }

            $qty = max(1, (int) $item->quantity);
            $totalCost += ((float) $item->wholesale_price * $qty);

            $safkaItems[] = [
                'product' => (string) $product->taager_product_id,
                'property' => $propertyId,
                'qty' => $qty,
            ];
        }

        $shippingFee = (float) ($gov?->shipping_fee ?? $order->shipping_fee ?? 95);
        $commission = max(10, round((float) $order->total - $shippingFee - $totalCost, 2));

        $payload = [
            'items' => $safkaItems,
            'client_name' => $order->customer_name,
            'client_phone1' => $this->normalizeEgyptPhone($order->customer_phone),
            'client_phone2' => $order->customer_alt_phone ? $this->normalizeEgyptPhone($order->customer_alt_phone) : '',
            'client_address' => trim(($order->city_zone ? $order->city_zone.' - ' : '').$order->address),
            'shipping_governorate' => $shippingGovId,
            'page_name' => 'Panda Store',
            'page_id' => null,
            'commission' => $commission,
            'total' => round((float) $order->total, 2),
            'note' => trim(($order->notes ? $order->notes.' | ' : '').'Panda Order: '.$order->order_number),
        ];
        if ($cityId !== '') {
            $payload['city'] = $cityId;
        }

        try {
            $res = $this->client()->post('/orders', $payload);

            if ($res->successful() && ($res->json('success') !== false)) {
                $data = (array) ($res->json('data') ?? []);
                $serial = (string) ($data['serial_number'] ?? $data['_id'] ?? ('SK-'.$order->id));
                $safkaStatus = (string) ($data['status'] ?? 'pending');

                $order->update([
                    'taager_order_id' => $serial,
                    'taager_status' => $this->arabicSafkaStatus($safkaStatus),
                    'taager_sync_status' => 'synced',
                    'taager_response' => $res->json(),
                ]);

                $this->log('safka_push_order', 'success', "تم إرسال الطلب {$order->order_number} لصفقة بنجاح ({$serial})", ['order_number' => $order->order_number], $res->json());

                return [
                    'ok' => true,
                    'safka_order_id' => $serial,
                    'message' => "تم إرسال الطلب إلى صفقة بنجاح ({$serial}) ✅",
                ];
            }

            $err = 'HTTP '.$res->status().': '.Str::limit($res->body(), 350);
            $order->update([
                'taager_sync_status' => $order->taager_order_id ? 'synced' : 'failed',
                'taager_response' => ['http_status' => $res->status(), 'body' => $res->json() ?? $res->body()],
            ]);
            $this->log('safka_push_order', 'error', "فشل إرسال الطلب {$order->order_number} لصفقة", ['order_number' => $order->order_number, 'payload' => $payload], null, $err);

            return ['ok' => false, 'message' => 'فشل إرسال الطلب لصفقة: '.$err];
        } catch (Throwable $e) {
            $order->update(['taager_sync_status' => 'failed', 'taager_response' => ['error' => $e->getMessage()]]);
            $this->log('safka_push_order', 'error', "خطأ شبكة أثناء إرسال الطلب {$order->order_number} لصفقة", null, null, $e->getMessage());

            return ['ok' => false, 'message' => 'خطأ في الاتصال بصفقة: '.$e->getMessage()];
        }
    }

    /**
     * Handle Safka Order Status Webhook (order.status.updated).
     */
    public function handleOrderWebhook(array $payload): array
    {
        $ord = is_array($payload['order'] ?? null) ? $payload['order'] : $payload;
        $serial = trim((string) ($ord['serial_number'] ?? ''));
        $safkaId = trim((string) ($ord['_id'] ?? ''));
        $phone = trim((string) ($ord['client_phone1'] ?? ''));
        $status = (string) ($ord['status'] ?? '');
        $statusAr = (string) ($ord['status_ar'] ?? $this->arabicSafkaStatus($status));
        $reasonLabel = (string) ($ord['customer_rejection_reason']['label_ar'] ?? '');

        $order = null;
        if ($serial !== '') {
            $order = Order::where('taager_order_id', $serial)->first();
        }
        if (! $order && $safkaId !== '') {
            $order = Order::where('taager_order_id', $safkaId)->first();
        }
        if (! $order && $phone !== '') {
            $order = Order::where('customer_phone', $this->normalizeEgyptPhone($phone))->orderByDesc('id')->first();
        }

        if (! $order) {
            $this->log('safka_webhook_order', 'info', "Webhook من صفقة لطلب غير مسجل محلياً ({$serial})", $payload);

            return ['ok' => true, 'matched' => false];
        }

        $mapped = $this->mapSafkaStatus($status);
        $displayStatus = $reasonLabel !== '' ? "{$statusAr} — {$reasonLabel}" : $statusAr;

        $order->update([
            'status' => $mapped,
            'taager_order_id' => $serial ?: $order->taager_order_id,
            'taager_status' => $displayStatus,
            'taager_sync_status' => 'synced',
        ]);

        $this->log('safka_webhook_order', 'success', "تحديث تلقائي من صفقة للطلب {$order->order_number}: {$displayStatus}");

        return ['ok' => true, 'matched' => true, 'order_number' => $order->order_number, 'status' => $mapped];
    }

    /**
     * Handle Safka Product Hook (when marketer pushes a product directly from Safka dashboard).
     */
    public function handleProductWebhook(array $payload): array
    {
        $raw = is_array($payload['product'] ?? null) ? $payload['product'] : $payload;
        if (empty($raw['_id'])) {
            return ['ok' => false, 'message' => 'Missing product data'];
        }

        $product = $this->upsertFromSafkaProduct($raw);
        if (! $product) {
            return ['ok' => false, 'message' => 'Could not import product'];
        }

        $this->log('safka_webhook_product', 'success', "تم استقبال/تحديث المنتج ({$product->title}) مباشرة من صفقة ✅");

        return ['ok' => true, 'product_id' => $product->id, 'slug' => $product->slug];
    }

    /**
     * Crystal-clear Arabic diagnosis for any order that failed to sync to Safka.
     */
    public static function explainOrderSyncIssue(Order $order): ?array
    {
        if ($order->taager_sync_status === 'synced' && ! empty($order->taager_order_id)) {
            return null;
        }

        $resp = is_array($order->taager_response) ? $order->taager_response : [];
        $httpStatus = (int) ($resp['http_status'] ?? 0);
        $body = $resp['body'] ?? $resp;

        $msg = '';
        if (is_array($body)) {
            if (! empty($body['errors'][0]['msg'])) {
                $msg = (string) $body['errors'][0]['msg'];
            } else {
                $msg = (string) ($body['msg'] ?? $body['message'] ?? $body['error'] ?? '');
            }
        } elseif (is_string($body)) {
            $msg = $body;
        }

        if (in_array($httpStatus, [401, 403], true)) {
            return [
                'code' => 'auth_error',
                'title' => 'مفتاح Safka API غير صحيح أو غير مفعّل',
                'detail' => $msg ?: 'تأكد من صحة مفتاح api-safka-key في تبويب الربط مع صفقة.',
                'action' => 'راجع مفتاح API في تبويب "الربط مع صفقة" ثم اضغط إعادة إرسال.',
            ];
        }

        if (str_contains(mb_strtolower($msg), 'stock') || str_contains(mb_strtolower($msg), 'available') || str_contains($msg, 'كمية') || str_contains($msg, 'متاح')) {
            return [
                'code' => 'out_of_stock',
                'title' => 'المنتج أو المقاس نفد من مخزن صفقة',
                'detail' => $msg,
                'action' => 'تواصل مع العميل على واتساب لاختيار مقاس أو منتج بديل.',
            ];
        }

        if ($order->taager_sync_status === 'local_only' || $order->taager_sync_status === 'pending') {
            return [
                'code' => 'not_pushed',
                'title' => 'الطلب محفوظ بالمتجر ولم يُرسل لصفقة بعد',
                'detail' => $order->taager_status ?: 'اضغط زر الإرسال لصفقة لإرساله الآن.',
                'action' => 'اضغط "🚀 إرسال لصفقة" بجانب الطلب.',
            ];
        }

        return [
            'code' => 'safka_error',
            'title' => 'لم يتم قبول الطلب في صفقة'.($httpStatus ? " (HTTP {$httpStatus})" : ''),
            'detail' => $msg ?: 'حدث خطأ أثناء الإرسال لصفقة.',
            'action' => 'راجع السبب أو اضغط "🚀 إرسال لصفقة" لإعادة المحاولة.',
        ];
    }

    protected function resolvePropertyId(Product $product, ?string $variantLabel): string
    {
        $variants = is_array($product->variants) ? $product->variants : [];
        if ($variantLabel) {
            foreach ($variants as $v) {
                if (($v['label'] ?? '') === $variantLabel && ! empty($v['legacy_id']) && ($v['in_stock'] ?? true)) {
                    return (string) $v['legacy_id'];
                }
            }
        }
        foreach ($variants as $v) {
            if (! empty($v['legacy_id']) && ($v['in_stock'] ?? true)) {
                return (string) $v['legacy_id'];
            }
        }
        foreach ($variants as $v) {
            if (! empty($v['legacy_id'])) {
                return (string) $v['legacy_id'];
            }
        }

        return '';
    }

    public function mapSafkaStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'preparing', 'printing' => 'confirmed',
            'shipped' => 'shipping',
            'available', 'collected' => 'delivered',
            'declined1', 'declined2' => 'cancelled',
            'skip', 'returned1', 'returned2', 'returned_exchange', 'ask_to_return' => 'returned',
            default => 'pending',
        };
    }

    public function arabicSafkaStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'pending' => 'معلق في صفقة',
            'preparing' => 'جار التحضير',
            'printing' => 'جار الطباعة',
            'shipped' => 'في الشحن',
            'available' => 'تم التوصيل',
            'collected' => 'تم التحصيل',
            'holding' => 'مؤجل',
            'skip' => 'جار الاسترجاع',
            'returned1' => 'مرتجع',
            'returned2' => 'مرتجع بعد التسليم',
            'declined1' => 'ملغي',
            'declined2' => 'ملغي بعد التحضير',
            default => $status ?: 'معلق',
        };
    }

    protected function normalizeImageUrl(string $url): string
    {
        $u = trim($url);
        if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://')) {
            return $u;
        }

        return 'https://safka.fra1.cdn.digitaloceanspaces.com/'.ltrim($u, '/');
    }

    protected function normalizeEgyptPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '20') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }

    protected function buildBundles(float $price, float $wholesale): array
    {
        return self::calculateBundles($price, $wholesale);
    }

    /**
     * Build mathematically exact quantity bundle offers where every displayed
     * percentage matches the actual savings after wholesale safety clamping & 5 EGP rounding.
     */
    public static function calculateBundles(float $price, float $wholesale): array
    {
        $minSafe = $wholesale > 0 ? (ceil(max($wholesale + 40, $wholesale * 1.15) / 5) * 5) : 0;
        $twoUnit = min($price, max($minSafe, ceil(($price * 0.90) / 5) * 5));
        $threeUnit = min($price, max($minSafe, ceil(($price * 0.84) / 5) * 5));
        $twoTotal = $twoUnit * 2;
        $threeTotal = $threeUnit * 3;

        $twoFull = $price * 2;
        $threeFull = $price * 3;
        $twoSavings = max(0, $twoFull - $twoTotal);
        $threeSavings = max(0, $threeFull - $threeTotal);

        $twoPct = $twoFull > 0 ? (int) round(($twoSavings / $twoFull) * 100) : 0;
        $threePct = $threeFull > 0 ? (int) round(($threeSavings / $threeFull) * 100) : 0;

        $twoLabel = $twoPct > 0 ? "قطعتين (وفر {$twoPct}%)" : 'قطعتين';
        $threeLabel = $threePct > 0 ? "3 قطع (وفر {$threePct}% + شحن مجاني)" : '3 قطع (+ شحن مجاني)';

        return [
            [
                'qty' => 1,
                'label' => 'قطعة واحدة',
                'badge' => null,
                'unit_price' => $price,
                'total_price' => $price,
                'savings' => 0,
                'discount_percent' => 0,
                'free_shipping' => false,
            ],
            [
                'qty' => 2,
                'label' => $twoLabel,
                'badge' => 'الأكثر طلباً 🔥',
                'unit_price' => $twoUnit,
                'total_price' => $twoTotal,
                'savings' => $twoSavings,
                'discount_percent' => $twoPct,
                'free_shipping' => false,
            ],
            [
                'qty' => 3,
                'label' => $threeLabel,
                'badge' => 'أفضل قيمة 🎁',
                'unit_price' => $threeUnit,
                'total_price' => $threeTotal,
                'savings' => $threeSavings,
                'discount_percent' => $threePct,
                'free_shipping' => true,
            ],
        ];
    }

    protected function buildLandingFeatures(string $desc): array
    {
        // Split only on newlines, bullets, or spaced dashes (never inside hyphenated words like Type-C / USB-C)
        $lines = array_values(array_filter(array_map('trim', preg_split('/(?:[\r\n•]+|\s+-\s+)/u', $desc)), fn ($s) => mb_strlen($s) >= 8));
        $picked = array_slice($lines, 0, 5);
        if (count($picked) < 3) {
            return [
                'خامات أصلية مختارة بعناية وجودة مضمونة 100%',
                'توصيل سريع لباب البيت لجميع محافظات مصر خلال 2-5 أيام عمل',
                'الدفع عند الاستلام مع حق المعاينة الكاملة قبل الدفع',
                'ضمان استبدال واسترجاع خلال 14 يوم بدون تعقيد',
            ];
        }

        return $picked;
    }

    protected function defaultFaqs(): array
    {
        return [
            ['q' => 'هل متاح المعاينة قبل الاستلام؟', 'a' => 'نعم بالتأكيد، يمكنك معاينة المنتج بالكامل قبل دفع أي مبلغ للمندوب.'],
            ['q' => 'مدة التوصيل لمحافظات مصر قد إيه؟', 'a' => 'يتم تأكيد الطلب خلال 24 ساعة، ويصلك خلال 2-3 أيام عمل للقاهرة والجيزة والإسكندرية والدلتا، و2-5 أيام عمل لباقي المحافظات (بحد أقصى 5 أيام عمل).'],
            ['q' => 'هل يوجد ضمان استبدال واسترجاع؟', 'a' => 'نعم، معاك ضمان استبدال واسترجاع خلال 14 يوم ضد أي عيب صناعة.'],
        ];
    }

    protected function defaultReviews(): array
    {
        return [
            ['name' => 'أحمد محمود', 'city' => 'القاهرة', 'rating' => 5, 'comment' => 'المنتج ممتاز جداً وخامته أعلى من المتوقع، والتوصيل وصلني بسرعة!'],
            ['name' => 'سارة إبراهيم', 'city' => 'الإسكندرية', 'rating' => 5, 'comment' => 'طلبت عرض القطعتين ووفرت كتير، نفس الصور بالظبط والتغليف شيك جداً.'],
            ['name' => 'كريم طارق', 'city' => 'الجيزة', 'rating' => 5, 'comment' => 'تعامل محترم وسرعة في التأكيد، أنصح بالتجربة فعلاً.'],
        ];
    }

    protected function wireMissingCrossSells(): void
    {
        $pool = Product::where('is_active', true)->orderByDesc('is_featured')->limit(15)->get();
        if ($pool->count() < 2) {
            return;
        }
        $without = Product::where('is_active', true)->whereDoesntHave('crossSellLinks')->limit(1000)->get(['id']);
        $ids = $pool->pluck('id')->all();
        $n = count($ids);

        foreach ($without as $i => $p) {
            $b = $ids[$i % $n];
            if ($b === $p->id) {
                $b = $ids[($i + 1) % $n];
            }
            $u = $ids[($i + 2) % $n];
            if ($u === $p->id) {
                $u = $ids[($i + 3) % $n];
            }

            ProductCrossSell::firstOrCreate(
                ['product_id' => $p->id, 'cross_sell_product_id' => $b, 'type' => 'bump'],
                ['discount_percent' => 15, 'pitch' => 'أضف هذا المنتج لطلبك الآن بخصم فوري بدون شحن إضافي!', 'sort_order' => 1]
            );
            ProductCrossSell::firstOrCreate(
                ['product_id' => $p->id, 'cross_sell_product_id' => $u, 'type' => 'upsell'],
                ['discount_percent' => 20, 'pitch' => 'عرض حصري لمرة واحدة مع نفس الشحنة بدون شحن إضافي!', 'sort_order' => 1]
            );
        }
    }

    /**
     * Detect niche, medical-intimate, or visually unappealing items that should never
     * appear as first-impression hero cards in Featured / Weekly Picks sections.
     */
    public static function isNicheOrSensitiveTitle(string $title): bool
    {
        $t = mb_strtolower($title);
        $blocked = [
            'مبولة', 'جامع البول', 'شفط مخاط', 'شفاط مخاط', 'شفاط المخاط',
            'شفاط حليب', 'شفاط الحليب', 'الدورة الشهرية', 'دوالي', 'الشخير',
            'نبض الجنين', 'صراصير', 'بلاعات', 'البلاعات', 'تواليت', 'التواليت',
            'المراحض', 'الزوائد الجلدية', 'حزام الحمل', 'جوارب ضاغطة',
            'مصحح إبهام', 'كعب جل', 'مانع التعرق', 'الأذن بكاميرا', 'تنظيف الأذن',
            'السموم', 'طرد الحشرات', 'طرد وتدريب الكلاب',
        ];
        foreach ($blocked as $kw) {
            if (str_contains($t, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Commercial hero-appeal score for storefront curation (Weekly Picks & Special Offers).
     * Favors visually appealing, mass-market items (smart chargers, kitchen tools, accessories).
     */
    public static function storefrontAppealScore(Product $product): int
    {
        if (self::isNicheOrSensitiveTitle((string) $product->title)) {
            return -1000;
        }

        $t = mb_strtolower((string) $product->title);
        $score = 0;

        $highAppeal = [
            'شاحن', 'باور بانك', 'حامل موبايل', 'حامل لابتوب', 'كابل', 'ميكروفون', 'كيبورد', 'ساعة ومنبه', 'بروجكتور', 'بروجيكتور', 'أباجورة', 'اباجورة', 'كشاف',
            'كبة', 'مقلاة', 'شواية', 'قهوة', 'القهوة', 'القهوه', 'سكاكين', 'قطاعة', 'مبشرة', 'توابل', 'التوابل', 'مطبخ', 'المطبخ', 'ميزان الليزر', 'طهي', 'خلاط',
            'مجفف الشعر', 'مصفف الشعر', 'مكواة البخار', 'شنطة', 'محفظة', 'إكسسوارات', 'الأكسسورات',
        ];
        foreach ($highAppeal as $kw) {
            if (str_contains($t, $kw)) {
                $score += 30;
            }
        }

        $price = (float) $product->selling_price;
        if ($price >= 250 && $price <= 1600) {
            $score += 15;
        }
        if ((int) $product->stock >= 20) {
            $score += 10;
        }
        if ($product->is_featured) {
            $score += 10;
        }
        if (is_array($product->gallery) && count($product->gallery) >= 2) {
            $score += 5;
        }

        return $score;
    }

    protected function cleanHtmlText(string $html): string
    {
        return app(SeoService::class)->cleanMultilineText($html);
    }

    protected function uniqueProductSlug(string $title, string $safkaId): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'product';
        }
        $slug = Str::limit($base, 75, '').'-'.substr($safkaId, -6);
        if (Product::where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        return $slug;
    }
}
