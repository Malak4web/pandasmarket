<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\TaagerSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SeoService
{
    private const BOILERPLATE_REVIEWS = [
        'المنتج ممتاز جداً وخامته أعلى من المتوقع، والتوصيل وصلني تاني يوم!',
        'طلبت عرض القطعتين ووفرت كتير، نفس الصور بالظبط والتغليف شيك جداً.',
        'تعامل محترم وسرعة في التأكيد، أنصح بالتجربة فعلاً.',
    ];

    public function baseUrl(): string
    {
        $configured = rtrim((string) config('seo.canonical_url'), '/');

        if ($configured !== '' && ! str_contains($configured, 'localhost') && ! str_contains($configured, '127.0.0.1')) {
            return $configured;
        }

        $appUrl = rtrim((string) config('app.url', 'https://pandasmarket.com'), '/');

        return $appUrl !== '' ? $appUrl : 'https://pandasmarket.com';
    }

    public function absoluteUrl(string $path = '/'): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $cleanPath = '/'.ltrim($path, '/');

        return $cleanPath === '/' ? $this->baseUrl().'/' : $this->baseUrl().$cleanPath;
    }

    public function freeShippingThreshold(): float
    {
        try {
            return (float) (TaagerSetting::current()->free_shipping_threshold ?? 999);
        } catch (\Throwable) {
            return 999.0;
        }
    }

    /**
     * @return array<int, array{q: string, a: string}>
     */
    public function storeFaqs(): array
    {
        $threshold = number_format($this->freeShippingThreshold(), 0);
        $promoCode = (string) config('seo.promo_code', 'PANDA10');

        return [
            [
                'q' => 'ما هو متجر باندا مصر (Panda Market)؟',
                'a' => 'متجر باندا مصر (pandasmarket.com) هو متجر إلكتروني مصري متخصص في المنتجات العملية للمنزل، الإلكترونيات، الصحة والجمال، الملابس، والمنتجات الترفيهية بأسعار واضحة مع الدفع عند الاستلام وحق المعاينة الكاملة قبل الدفع.',
            ],
            [
                'q' => 'هل يمكنني معاينة المنتج قبل الدفع؟',
                'a' => 'نعم بالتأكيد! في متجر باندا لك الحق الكامل في فتح الشحنة ومعاينة المنتج والتأكد من جودته ومطابقته أمام مندوب الشحن قبل دفع أي مبلغ.',
            ],
            [
                'q' => 'ما هي طرق الدفع المتاحة في متجر باندا؟',
                'a' => 'الدفع عند الاستلام (Cash on Delivery) متاح لجميع محافظات مصر بدون الحاجة لبطاقة بنكية أو دفع مسبق — ادفع كاش للمندوب بعد المعاينة.',
            ],
            [
                'q' => 'كم تستغرق مدة الشحن والتوصيل في مصر؟',
                'a' => 'يتم تأكيد الطلب خلال 24 ساعة ثم التوصيل خلال 2 إلى 3 أيام عمل للقاهرة والجيزة والإسكندرية والدلتا والقناة، و2 إلى 4 أيام عمل للصعيد والبحر الأحمر، و3 إلى 5 أيام عمل للمناطق الحدودية.',
            ],
            [
                'q' => 'متى أحصل على شحن مجاني في باندا؟',
                'a' => "تحصل تلقائياً على شحن مجاني بالكامل لأي طلب تتجاوز قيمته {$threshold} ج.م، كما يتوفر شحن مجاني تلقائي على عروض الـ 3 قطع داخل صفحة كل منتج.",
            ],
            [
                'q' => 'ما هي سياسة الاستبدال والاسترجاع؟',
                'a' => 'يوفر متجر باندا ضمان استبدال واسترجاع لمدة 14 يوم من تاريخ الاستلام في حالة وجود أي عيب صناعة أو عدم مطابقة للمواصفات، ويتحمل المتجر مصاريف الشحن بالكامل في حالة العيب أو الخطأ.',
            ],
            [
                'q' => 'هل يوجد كود خصم لمتجر باندا؟',
                'a' => "نعم، يمكنك استخدام كود الخصم {$promoCode} عند إتمام الطلب للحصول على خصم فوري 10% على قيمة مشترياتك.",
            ],
            [
                'q' => 'كيف أتابع حالة طلبي في متجر باندا؟',
                'a' => 'يمكنك متابعة حالة شحنتك لحظة بلحظة عبر صفحة تتبع الطلب (pandasmarket.com/track) باستخدام رقم الطلب أو رقم الموبايل المسجل.',
            ],
        ];
    }

    /**
     * @return array<string, array{kicker: string, title: string, meta_title: string, meta_description: string, schema_type: string, sections: array<int, array<string, mixed>>}>
     */
    public function infoPages(): array
    {
        $threshold = number_format($this->freeShippingThreshold(), 0);

        return [
            'about' => [
                'kicker' => 'قصتنا وهويتنا',
                'title' => 'من نحن — متجر باندا مصر',
                'meta_title' => 'من نحن — متجر باندا مصر (Panda Market) | الدفع عند الاستلام',
                'meta_description' => 'تعرف على متجر باندا مصر (Panda Market): تسوق أونلاين بثقة مع معاينة كاملة قبل الدفع، الدفع عند الاستلام، شحن سريع لكل محافظات مصر وضمان استبدال 14 يوم.',
                'schema_type' => 'AboutPage',
                'sections' => [
                    [
                        'heading' => 'تسوق أونلاين بثقة وبدون أي مخاطرة',
                        'text' => 'باندا مصر (Panda Market) هو متجر إلكتروني مصري هدفه إن تجربة الشراء أونلاين تكون واضحة، سريعة، ومضمونة 100%. بنختار منتجات عملية ومفيدة للبيت والإلكترونيات والعناية الشخصية بأسعار واضحة بدون أي تكاليف مخفية.',
                    ],
                    [
                        'heading' => 'لماذا يثق العملاء في متجر باندا؟',
                        'points' => [
                            'معاينة كاملة قبل الدفع: افتح الشحنة وتأكد من المنتج ومطابقته قبل دفع أي مبلغ للمندوب.',
                            'الدفع عند الاستلام (COD): بدون بطاقة بنكية — ادفع كاش وقت الاستلام.',
                            'شحن سريع لكل محافظات مصر: من القاهرة والجيزة والإسكندرية وحتى الصعيد والدلتا.',
                            'ضمان استبدال واسترجاع لمدة 14 يوم وفقاً لحماية المستهلك.',
                        ],
                    ],
                ],
            ],
            'shipping' => [
                'kicker' => 'التوصيل لكل مصر',
                'title' => 'سياسة الشحن والتوصيل في مصر',
                'meta_title' => 'سياسة الشحن والتوصيل لكل محافظات مصر | متجر باندا',
                'meta_description' => "تعرف على مدة ومصاريف الشحن في متجر باندا مصر: توصيل خلال 2 إلى 5 أيام عمل لجميع محافظات مصر وشحن مجاني للطلبات فوق {$threshold} ج.م.",
                'schema_type' => 'WebPage',
                'sections' => [
                    [
                        'heading' => 'مدة التوصيل المتوقعة (2 إلى 5 أيام عمل)',
                        'text' => 'بعد تسجيل طلبك، يتم تأكيد البيانات خلال 24 ساعة ثم شحن الطلب فوراً عبر شركة الشحن ليصلك خلال 2 إلى 5 أيام عمل كحد أقصى حسب المحافظة:',
                        'points' => [
                            'القاهرة والجيزة والإسكندرية ومحافظات الدلتا والقناة: خلال 2 إلى 3 أيام عمل من تأكيد الطلب.',
                            'محافظات الصعيد والبحر الأحمر: خلال 2 إلى 4 أيام عمل.',
                            'الوادي الجديد وجنوب سيناء ومرسى مطروح والمناطق الحدودية: خلال 3 إلى 5 أيام عمل.',
                        ],
                    ],
                    [
                        'heading' => 'مصاريف الشحن والشحن المجاني',
                        'text' => "تُحسب مصاريف الشحن بشفافية كاملة حسب المحافظة قبل تأكيد الطلب مباشرة. كما تحصل تلقائياً على شحن مجاني بالكامل لأي طلب تتجاوز قيمته {$threshold} ج.م.",
                    ],
                ],
            ],
            'returns' => [
                'kicker' => 'ضمان حقيقي 14 يوم',
                'title' => 'سياسة الاستبدال والاسترجاع (14 يوم)',
                'meta_title' => 'سياسة الاستبدال والاسترجاع 14 يوم والمعاينة قبل الدفع | باندا مصر',
                'meta_description' => 'ضمان متجر باندا مصر: حق المعاينة الكاملة أمام المندوب قبل الدفع، واستبدال أو استرجاع خلال 14 يوم في حالة أي عيب صناعة أو عدم مطابقة.',
                'schema_type' => 'WebPage',
                'sections' => [
                    [
                        'heading' => 'حقك في المعاينة قبل الدفع',
                        'text' => 'في باندا، لك الحق الكامل في فتح الشحنة ومعاينة المنتج أمام مندوب الشحن قبل دفع أي مبلغ. لو المنتج غير مطابق للمواصفات، يمكنك رفض الاستلام فوراً.',
                    ],
                    [
                        'heading' => 'شروط الاستبدال والاسترجاع خلال 14 يوم',
                        'points' => [
                            'يمكنك طلب استبدال أو استرجاع المنتج خلال 14 يوم من تاريخ الاستلام في حالة وجود أي عيب صناعة أو عدم مطابقة.',
                            'يشترط أن يكون المنتج بحالته الأصلية داخل عبوته مع كامل الملحقات.',
                            'في حالة وجود عيب صناعة أو خطأ في الطلب، يتحمل متجر باندا مصاريف الشحن بالكامل.',
                        ],
                    ],
                ],
            ],
            'contact' => [
                'kicker' => 'خدمة عملاء باندا',
                'title' => 'خدمة العملاء والمساعدة',
                'meta_title' => 'خدمة العملاء والمساعدة | متجر باندا مصر (PANDA)',
                'meta_description' => 'تواصل مع خدمة عملاء متجر باندا مصر وتابع طلبك بسهولة يومياً من 10 صباحاً حتى 10 مساءً بتوقيت القاهرة.',
                'schema_type' => 'ContactPage',
                'sections' => [
                    [
                        'heading' => 'نحن هنا لخدمتك في كل خطوة',
                        'text' => 'بمجرد تسجيل طلبك على متجر باندا، يقوم فريقنا بتأكيد بيانات الطلب معك قبل الشحن لضمان وصول الشحنة بدقة وسرعة، مع كامل حق المعاينة قبل الدفع.',
                    ],
                    [
                        'heading' => 'كيف تتابع طلبك بسهولة؟',
                        'points' => [
                            'تتبع حالة الشحنة لحظة بلحظة برقم الطلب أو رقم الموبايل من صفحة تتبع الطلب.',
                            'تأكيد الطلب تلقائياً خلال 24 ساعة من تسجيله على الموقع.',
                            'مواعيد العمل: يومياً من الساعة 10 صباحاً حتى 10 مساءً بتوقيت القاهرة.',
                        ],
                    ],
                ],
            ],
            'privacy' => [
                'kicker' => 'حماية بياناتك',
                'title' => 'سياسة الخصوصية',
                'meta_title' => 'سياسة الخصوصية وحماية البيانات | متجر باندا مصر',
                'meta_description' => 'سياسة الخصوصية في متجر باندا مصر: بياناتك محمية وتُستخدم فقط لتأكيد وتوصيل طلبك بدون مشاركة خارجية وبدون طلب بيانات بنكية.',
                'schema_type' => 'WebPage',
                'sections' => [
                    [
                        'heading' => 'كيف نحمي بياناتك الشخصية؟',
                        'text' => 'نحترم خصوصيتك بالكامل في متجر باندا. البيانات التي تدخلها عند الطلب (الاسم، رقم الموبايل، المحافظة، والعنوان) تُستخدم حصرياً لتأكيد طلبك وتوصيل الشحنة إليك والتواصل معك بخصوص خدمة ما بعد البيع.',
                    ],
                    [
                        'heading' => 'التزامنا تجاهك',
                        'points' => [
                            'لا نبيع أو نشارك بياناتك الشخصية مع أي جهات تسويقية خارجية.',
                            'لا نطلب منك أي بيانات بطاقات بنكية — الدفع يتم نقداً عند الاستلام بعد المعاينة.',
                            'يمكنك طلب حذف أو تعديل بياناتك في أي وقت عبر خدمة العملاء.',
                        ],
                    ],
                ],
            ],
            'faq' => [
                'kicker' => 'إجابات سريعة وواضحة',
                'title' => 'الأسئلة الشائعة عن متجر باندا مصر',
                'meta_title' => 'الأسئلة الشائعة | الدفع عند الاستلام والشحن والاسترجاع — باندا مصر',
                'meta_description' => 'إجابات وافية حول الشراء من متجر باندا مصر: الدفع عند الاستلام، المعاينة قبل الدفع، مدة الشحن لكل المحافظات، الشحن المجاني، كود الخصم PANDA10، وضمان 14 يوم.',
                'schema_type' => 'FAQPage',
                'sections' => [
                    [
                        'heading' => 'كل ما تحتاج معرفته قبل الطلب من باندا',
                        'text' => 'جمعنا لك أكثر الأسئلة شيوعاً حول الطلب، المعاينة قبل الدفع، مواعيد الشحن، وسياسة الاستبدال في متجر باندا مصر.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function organizationSchema(): array
    {
        return [
            '@type' => 'OnlineStore',
            '@id' => $this->baseUrl().'/#organization',
            'name' => config('seo.site_name'),
            'alternateName' => [config('seo.brand_ar'), config('seo.brand_en'), 'Pandas Market'],
            'url' => $this->baseUrl().'/',
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $this->absoluteUrl((string) config('seo.logo_path')),
            ],
            'image' => $this->absoluteUrl((string) config('seo.default_og_image')),
            'description' => 'متجر باندا مصر الإلكتروني — تسوق منتجات المنزل والإلكترونيات والصحة والجمال والملابس في مصر مع الدفع عند الاستلام، معاينة كاملة قبل الدفع، وشحن سريع لجميع المحافظات.',
            'areaServed' => [
                '@type' => 'Country',
                'name' => 'Egypt',
            ],
            'currenciesAccepted' => 'EGP',
            'paymentAccepted' => 'Cash on Delivery',
            'priceRange' => 'EGP',
            'hasMerchantReturnPolicy' => $this->merchantReturnPolicySchema(),
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'areaServed' => 'EG',
                'availableLanguage' => ['Arabic', 'English'],
                'url' => $this->absoluteUrl('/contact'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function websiteSchema(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => $this->baseUrl().'/#website',
            'url' => $this->baseUrl().'/',
            'name' => config('seo.site_name'),
            'inLanguage' => 'ar-EG',
            'publisher' => ['@id' => $this->baseUrl().'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $this->baseUrl().'/?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function merchantReturnPolicySchema(): array
    {
        return [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'EG',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => (int) config('seo.return_days', 14),
            'returnMethod' => 'https://schema.org/ReturnByMail',
            'returnFees' => 'https://schema.org/FreeReturn',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shippingDetailsSchema(float $productPrice): array
    {
        $freeThreshold = $this->freeShippingThreshold();
        $baseShipping = 85.0;
        try {
            $minFee = Governorate::where('is_active', true)->min('shipping_fee');
            if ($minFee !== null) {
                $baseShipping = (float) $minFee;
            }
        } catch (\Throwable) {
            $baseShipping = 85.0;
        }
        $shippingValue = $productPrice >= $freeThreshold ? 0 : $baseShipping;

        return [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => [
                '@type' => 'MonetaryAmount',
                'value' => $shippingValue,
                'currency' => 'EGP',
            ],
            'shippingDestination' => [
                '@type' => 'DefinedRegion',
                'addressCountry' => 'EG',
            ],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => 0,
                    'maxValue' => (int) config('seo.handling_max_days', 1),
                    'unitCode' => 'DAY',
                ],
                'transitTime' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => (int) config('seo.delivery_min_days', 2),
                    'maxValue' => (int) config('seo.delivery_max_days', 5),
                    'unitCode' => 'DAY',
                ],
            ],
        ];
    }

    /**
     * @param  array<int, array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public function breadcrumbSchema(array $items): array
    {
        $elements = [];
        foreach (array_values($items) as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $this->absoluteUrl($item['url']),
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @param  array<int, array{q: string, a: string}>  $faqs
     * @return array<string, mixed>
     */
    public function faqSchema(array $faqs): array
    {
        $entities = [];
        foreach ($faqs as $faq) {
            $q = $this->cleanText((string) ($faq['q'] ?? ''), 300);
            $a = $this->cleanText((string) ($faq['a'] ?? ''), 1200);
            if ($q === '' || $a === '') {
                continue;
            }
            $entities[] = [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $a,
                ],
            ];
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        ];
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<string, mixed>
     */
    public function productItemListSchema(Collection $products, string $name): array
    {
        $elements = [];
        foreach ($products->values() as $idx => $product) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'url' => $this->absoluteUrl('/p/'.$product->slug),
                'name' => $product->title,
            ];
        }

        return [
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($elements),
            'itemListElement' => $elements,
        ];
    }

    /**
     * @return array<int, array{q: string, a: string}>
     */
    public function productFaqs(Product $product): array
    {
        $custom = collect($product->faqs ?? [])
            ->filter(fn ($f) => is_array($f) && ! empty($f['q']) && ! empty($f['a']))
            ->map(fn ($f) => [
                'q' => $this->cleanMultilineText((string) $f['q']),
                'a' => $this->cleanMultilineText((string) $f['a']),
            ])
            ->filter(fn ($f) => $f['q'] !== '' && $f['a'] !== '')
            ->values()
            ->all();

        if (! empty($custom)) {
            return $custom;
        }

        $price = number_format((float) $product->selling_price, 0);
        $threshold = number_format($this->freeShippingThreshold(), 0);

        return [
            [
                'q' => "ما هو سعر {$product->title} في مصر؟",
                'a' => "سعر {$product->title} على متجر باندا مصر هو {$price} ج.م مع إمكانية الدفع عند الاستلام ومعاينة المنتج قبل الدفع.",
            ],
            [
                'q' => "هل يمكن معاينة {$product->title} قبل الدفع؟",
                'a' => 'نعم، يوفر متجر باندا حق المعاينة الكاملة للمنتج أمام مندوب الشحن قبل دفع أي مبلغ، مع ضمان استبدال واسترجاع لمدة 14 يوم.',
            ],
            [
                'q' => 'كم تستغرق مدة التوصيل وهل يوجد شحن مجاني؟',
                'a' => "التوصيل لجميع محافظات مصر خلال 2 إلى 5 أيام عمل، والشحن مجاني تلقائياً للطلبات فوق {$threshold} ج.م أو عند طلب عرض الـ 3 قطع.",
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function realReviews(Product $product): array
    {
        return collect($product->reviews ?? [])
            ->filter(function ($review): bool {
                if (! is_array($review)) {
                    return false;
                }
                $comment = trim((string) ($review['comment'] ?? ''));

                return $comment !== '' && ! in_array($comment, self::BOILERPLATE_REVIEWS, true);
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function productSchema(Product $product): array
    {
        $images = collect([$product->primary_image])
            ->merge(is_array($product->gallery) ? $product->gallery : [])
            ->filter(fn ($img) => is_string($img) && trim($img) !== '')
            ->unique()
            ->map(fn ($img) => $this->absoluteUrl($img))
            ->values()
            ->all();

        $description = $this->cleanText($product->short_pitch ?: $product->description ?: $product->title, 320);

        $schema = [
            '@type' => 'Product',
            '@id' => $this->absoluteUrl('/p/'.$product->slug).'#product',
            'url' => $this->absoluteUrl('/p/'.$product->slug),
            'name' => $product->title,
            'description' => $description,
            'image' => $images,
            'sku' => $product->taager_sku ?: 'PANDA-'.$product->id,
            'mpn' => $product->taager_sku ?: 'PANDA-'.$product->id,
            'brand' => [
                '@type' => 'Brand',
                'name' => config('seo.site_name'),
            ],
            'category' => $product->category?->name ?? 'متجر باندا مصر',
            'offers' => [
                '@type' => 'Offer',
                'url' => $this->absoluteUrl('/p/'.$product->slug),
                'priceCurrency' => 'EGP',
                'price' => round((float) $product->selling_price, 2),
                'priceValidUntil' => now()->addMonths(6)->toDateString(),
                'availability' => ((int) $product->stock) > 0
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => $this->baseUrl().'/#organization'],
                'shippingDetails' => $this->shippingDetailsSchema((float) $product->selling_price),
                'hasMerchantReturnPolicy' => $this->merchantReturnPolicySchema(),
            ],
        ];

        $realReviews = $this->realReviews($product);
        if (! empty($realReviews)) {
            $ratings = array_map(fn ($r) => max(1, min(5, (float) ($r['rating'] ?? 5))), $realReviews);
            $avg = round(array_sum($ratings) / count($ratings), 1);

            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $avg,
                'reviewCount' => count($realReviews),
                'bestRating' => 5,
                'worstRating' => 1,
            ];

            $schema['review'] = array_map(fn ($r) => [
                '@type' => 'Review',
                'author' => [
                    '@type' => 'Person',
                    'name' => trim((string) ($r['name'] ?? 'عميل باندا')),
                ],
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => max(1, min(5, (int) ($r['rating'] ?? 5))),
                    'bestRating' => 5,
                    'worstRating' => 1,
                ],
                'reviewBody' => trim((string) $r['comment']),
            ], array_slice($realReviews, 0, 10));
        }

        return $schema;
    }

    /**
     * @param  array<int, array<string, mixed>>  $graph
     * @return array<string, mixed>
     */
    public function wrapGraph(array $graph): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter($graph)),
        ];
    }

    public function cleanText(?string $text, int $limit = 160): string
    {
        $plain = $this->cleanMultilineText($text);
        $singleLine = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');

        return Str::limit($singleLine, $limit, '...');
    }

    public function cleanMultilineText(?string $text): string
    {
        $spaced = preg_replace('/<(?:br\s*\/?|\/p|\/div|\/li|\/h[1-6])>/iu', "\n", (string) $text);
        $decoded = html_entity_decode(strip_tags((string) $spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $linesNormalized = preg_replace('/[ \t]+/u', ' ', $decoded) ?? '';
        $linesTrimmed = preg_replace('/ *\n */u', "\n", $linesNormalized) ?? '';

        return trim(preg_replace('/\n{3,}/u', "\n\n", $linesTrimmed) ?? '');
    }

    /**
     * @return Collection<int, Category>
     */
    public function activeTopCategories(): Collection
    {
        return Category::where('is_active', true)
            ->whereNull('parent_id')
            ->where(function ($q): void {
                $q->whereNull('taager_id')
                    ->orWhereNotIn('taager_id', ['11', '135', '475']);
            })
            ->where('name', 'not like', '%تاجر جملة%')
            ->where('name', 'not like', '%تاجر جمله%')
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Governorate>
     */
    public function activeGovernorates(): Collection
    {
        return Governorate::where('is_active', true)
            ->orderBy('shipping_fee')
            ->orderBy('name')
            ->get();
    }
}
