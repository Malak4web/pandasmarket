<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\SeoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeoStorefrontController extends Controller
{
    public function __construct(private readonly SeoService $seo) {}

    public function home(): Response
    {
        try {
            $categories = $this->seo->activeTopCategories();
            $featured = Product::with('category:id,name,slug,icon')
                ->where('is_active', true)
                ->where('stock', '>', 0)
                ->orderByDesc('is_featured')
                ->orderByDesc('id')
                ->limit(16)
                ->get();
            $totalProducts = Product::where('is_active', true)->count();
        } catch (\Throwable) {
            $categories = collect();
            $featured = collect();
            $totalProducts = 500;
        }
        $threshold = number_format($this->seo->freeShippingThreshold(), 0);
        $faqs = $this->seo->storeFaqs();

        $seoData = [
            'title' => 'باندا مصر | PANDA — تسوق أونلاين الدفع عند الاستلام ومعاينة قبل الدفع',
            'description' => "تسوق أكثر من {$totalProducts} منتج أصلي في متجر باندا مصر (Panda Market): إلكترونيات، منتجات منزلية، صحة وجمال، ملابس وترفيه. معاينة كاملة قبل الدفع، شحن سريع لكل محافظات مصر وشحن مجاني فوق {$threshold} ج.م.",
            'canonical' => $this->seo->absoluteUrl('/'),
            'robots' => 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            'og_type' => 'website',
            'og_image' => $this->seo->absoluteUrl((string) config('seo.default_og_image')),
            'schemas' => $this->seo->wrapGraph([
                $this->seo->organizationSchema(),
                $this->seo->websiteSchema(),
                $this->seo->productItemListSchema($featured, 'منتجات متجر باندا مصر المميزة'),
                $this->seo->faqSchema($faqs),
            ]),
            'ssr' => [
                'type' => 'home',
                'h1' => 'متجر باندا مصر (PANDA) — تسوق أونلاين بالدفع عند الاستلام ومعاينة قبل الدفع',
                'summary' => "أكثر من {$totalProducts} منتج مختار للبيت والإلكترونيات والصحة والجمال والملابس بأسعار واضحة، شحن سريع لجميع محافظات مصر خلال 2 إلى 5 أيام عمل، شحن مجاني فوق {$threshold} ج.م، وضمان استبدال 14 يوم.",
                'categories' => $categories,
                'products' => $featured,
                'faqs' => $faqs,
            ],
        ];

        return response()->view('app', ['seo' => $seoData]);
    }

    public function category(string $slug): Response
    {
        $category = Category::where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            return $this->notFoundResponse('القسم المطلوب غير موجود حالياً في متجر باندا مصر.');
        }

        $ids = [$category->id];
        $level1 = Category::where('parent_id', $category->id)->where('is_active', true)->get();
        foreach ($level1 as $child) {
            $ids[] = $child->id;
        }
        if ($level1->isNotEmpty()) {
            $level2Ids = Category::whereIn('parent_id', $level1->pluck('id'))->where('is_active', true)->pluck('id')->all();
            $ids = array_merge($ids, $level2Ids);
        }

        $products = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->whereIn('category_id', array_unique($ids))
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(36)
            ->get();

        $totalInCat = Product::where('is_active', true)->whereIn('category_id', array_unique($ids))->count();
        $minPrice = $products->min('selling_price');
        $priceNote = $minPrice ? 'بأسعار تبدأ من '.number_format((float) $minPrice, 0).' ج.م' : 'بأفضل الأسعار في مصر';

        $canonical = $this->seo->absoluteUrl('/category/'.$category->slug);
        $firstImage = $products->first()?->primary_image
            ? $this->seo->absoluteUrl((string) $products->first()->primary_image)
            : $this->seo->absoluteUrl((string) config('seo.default_og_image'));

        $seoData = [
            'title' => "تسوق {$category->name} أونلاين في مصر — الدفع عند الاستلام | باندا",
            'description' => "اكتشف {$totalInCat} منتج في قسم {$category->name} على متجر باندا مصر {$priceNote}. معاينة كاملة قبل الدفع، شحن سريع لجميع المحافظات وضمان استبدال 14 يوم.",
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large, max-snippet:-1',
            'og_type' => 'website',
            'og_image' => $firstImage,
            'schemas' => $this->seo->wrapGraph([
                $this->seo->organizationSchema(),
                [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#collection',
                    'url' => $canonical,
                    'name' => $category->name.' — باندا مصر',
                    'inLanguage' => 'ar-EG',
                    'description' => $category->description ?: "أفضل منتجات {$category->name} أونلاين في مصر مع الدفع عند الاستلام.",
                    'isPartOf' => ['@id' => $this->seo->baseUrl().'/#website'],
                ],
                $this->seo->productItemListSchema($products->take(20), $category->name),
                $this->seo->breadcrumbSchema([
                    ['name' => 'الرئيسية', 'url' => '/'],
                    ['name' => $category->name, 'url' => '/category/'.$category->slug],
                ]),
            ]),
            'ssr' => [
                'type' => 'category',
                'h1' => "منتجات {$category->name} في مصر — متجر باندا",
                'summary' => $category->description ?: "تصفح {$totalInCat} منتج في قسم {$category->name} {$priceNote} مع الدفع عند الاستلام والمعاينة قبل الدفع.",
                'category' => $category,
                'subcategories' => $level1,
                'products' => $products,
            ],
        ];

        return response()->view('app', ['seo' => $seoData]);
    }

    public function product(string $slug): Response|RedirectResponse
    {
        $product = Product::with('category:id,name,slug,icon')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $product) {
            $replacement = $this->findReplacementProduct($slug);
            if ($replacement) {
                return redirect()->to('/p/'.$replacement->slug, 301);
            }

            return $this->notFoundResponse('المنتج المطلوب غير متاح حالياً في متجر باندا مصر.');
        }

        $priceFormatted = number_format((float) $product->selling_price, 0);
        $canonical = $this->seo->absoluteUrl('/p/'.$product->slug);
        $ogImage = $product->primary_image
            ? $this->seo->absoluteUrl($product->primary_image)
            : $this->seo->absoluteUrl((string) config('seo.default_og_image'));

        $baseDesc = $this->seo->cleanText($product->short_pitch ?: $product->description ?: $product->title, 115);
        $metaDescription = "{$baseDesc} — بسعر {$priceFormatted} ج.م في متجر باندا مصر. الدفع عند الاستلام ومعاينة قبل الدفع، شحن لكل المحافظات وضمان 14 يوم.";

        $breadcrumbs = [['name' => 'الرئيسية', 'url' => '/']];
        if ($product->category) {
            $breadcrumbs[] = [
                'name' => $product->category->name,
                'url' => '/category/'.$product->category->slug,
            ];
        }
        $breadcrumbs[] = ['name' => $product->title, 'url' => '/p/'.$product->slug];

        $productFaqs = $this->seo->productFaqs($product);

        $related = Product::with('category:id,name,slug,icon')
            ->where('is_active', true)
            ->where('id', '!=', $product->id)
            ->when($product->category_id, fn ($q) => $q->where('category_id', $product->category_id))
            ->orderByDesc('is_featured')
            ->limit(6)
            ->get();

        $seoData = [
            'title' => "{$product->title} بسعر {$priceFormatted} ج.م | باندا مصر",
            'description' => $metaDescription,
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large, max-snippet:-1',
            'og_type' => 'product',
            'og_image' => $ogImage,
            'product_meta' => [
                'price' => round((float) $product->selling_price, 2),
                'currency' => 'EGP',
                'availability' => ((int) $product->stock) > 0 ? 'in stock' : 'out of stock',
            ],
            'schemas' => $this->seo->wrapGraph([
                $this->seo->organizationSchema(),
                $this->seo->productSchema($product),
                $this->seo->breadcrumbSchema($breadcrumbs),
                $this->seo->faqSchema($productFaqs),
            ]),
            'ssr' => [
                'type' => 'product',
                'product' => $product,
                'breadcrumbs' => $breadcrumbs,
                'faqs' => $productFaqs,
                'related' => $related,
            ],
        ];

        return response()->view('app', ['seo' => $seoData]);
    }

    public function infoPage(string $page): Response
    {
        $pages = $this->seo->infoPages();
        if (! isset($pages[$page])) {
            return $this->notFoundResponse('الصفحة المطلوبة غير موجودة.');
        }

        $info = $pages[$page];
        $canonical = $this->seo->absoluteUrl('/'.$page);
        $faqs = $page === 'faq' ? $this->seo->storeFaqs() : [];

        $graph = [
            $this->seo->organizationSchema(),
            [
                '@type' => $info['schema_type'],
                '@id' => $canonical.'#webpage',
                'url' => $canonical,
                'name' => $info['title'],
                'description' => $info['meta_description'],
                'inLanguage' => 'ar-EG',
                'isPartOf' => ['@id' => $this->seo->baseUrl().'/#website'],
            ],
            $this->seo->breadcrumbSchema([
                ['name' => 'الرئيسية', 'url' => '/'],
                ['name' => $info['title'], 'url' => '/'.$page],
            ]),
        ];

        if ($page === 'faq') {
            $graph[] = $this->seo->faqSchema($faqs);
        }

        $seoData = [
            'title' => $info['meta_title'],
            'description' => $info['meta_description'],
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'og_type' => 'website',
            'og_image' => $this->seo->absoluteUrl((string) config('seo.default_og_image')),
            'schemas' => $this->seo->wrapGraph($graph),
            'ssr' => [
                'type' => 'info',
                'page' => $info,
                'faqs' => $faqs,
            ],
        ];

        return response()->view('app', ['seo' => $seoData]);
    }

    public function track(): Response
    {
        $canonical = $this->seo->absoluteUrl('/track');

        $seoData = [
            'title' => 'تتبع طلبك وشحنتك لحظة بلحظة | متجر باندا مصر',
            'description' => 'تابع حالة طلبك وشحنتك في متجر باندا مصر بسهولة باستخدام رقم الطلب أو رقم الموبايل المسجل.',
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'og_type' => 'website',
            'og_image' => $this->seo->absoluteUrl((string) config('seo.default_og_image')),
            'schemas' => $this->seo->wrapGraph([
                $this->seo->organizationSchema(),
                $this->seo->breadcrumbSchema([
                    ['name' => 'الرئيسية', 'url' => '/'],
                    ['name' => 'تتبع طلبك', 'url' => '/track'],
                ]),
            ]),
            'ssr' => [
                'type' => 'track',
                'h1' => 'تتبع طلبك في متجر باندا مصر',
                'summary' => 'أدخل رقم الطلب أو رقم الموبايل لمتابعة حالة شحنتك لحظة بلحظة.',
            ],
        ];

        return response()->view('app', ['seo' => $seoData]);
    }

    public function admin(): Response
    {
        $seoData = [
            'title' => 'لوحة تحكم باندا | PANDA Admin',
            'description' => 'لوحة إدارة متجر باندا.',
            'canonical' => $this->seo->absoluteUrl('/admin'),
            'robots' => 'noindex, nofollow, noarchive',
            'og_type' => 'website',
            'og_image' => $this->seo->absoluteUrl((string) config('seo.default_og_image')),
            'schemas' => null,
            'ssr' => ['type' => 'none'],
        ];

        return response()
            ->view('app', ['seo' => $seoData])
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function fallback(Request $request): Response
    {
        return $this->notFoundResponse('الصفحة التي تبحث عنها غير موجودة في متجر باندا مصر.');
    }

    private function notFoundResponse(string $message): Response
    {
        $seoData = [
            'title' => 'الصفحة غير موجودة (404) | باندا مصر',
            'description' => $message,
            'canonical' => $this->seo->absoluteUrl('/'),
            'robots' => 'noindex, follow',
            'og_type' => 'website',
            'og_image' => $this->seo->absoluteUrl((string) config('seo.default_og_image')),
            'schemas' => null,
            'ssr' => [
                'type' => 'not_found',
                'h1' => 'الصفحة غير موجودة',
                'summary' => $message,
            ],
        ];

        return response()
            ->view('app', ['seo' => $seoData], 404)
            ->header('X-Robots-Tag', 'noindex, follow');
    }

    private function findReplacementProduct(string $slug): ?Product
    {
        $inactive = Product::where('slug', $slug)->first();
        if (! $inactive) {
            return null;
        }

        if ($inactive->category_id) {
            return Product::where('is_active', true)
                ->where('category_id', $inactive->category_id)
                ->orderByDesc('is_featured')
                ->orderByDesc('stock')
                ->first();
        }

        return null;
    }
}
