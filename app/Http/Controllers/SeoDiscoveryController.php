<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\SeoService;
use Illuminate\Http\Response;

class SeoDiscoveryController extends Controller
{
    public function __construct(private readonly SeoService $seo) {}

    public function sitemapIndex(): Response
    {
        $latestProduct = Product::where('is_active', true)->max('updated_at');
        $latestCategory = Category::where('is_active', true)->max('updated_at');
        $now = now()->toAtomString();

        $productLastMod = $latestProduct ? now()->parse((string) $latestProduct)->toAtomString() : $now;
        $categoryLastMod = $latestCategory ? now()->parse((string) $latestCategory)->toAtomString() : $now;

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $xml .= $this->sitemapEntry($this->seo->absoluteUrl('/sitemap-pages.xml'), $now);
        $xml .= $this->sitemapEntry($this->seo->absoluteUrl('/sitemap-categories.xml'), $categoryLastMod);
        $xml .= $this->sitemapEntry($this->seo->absoluteUrl('/sitemap-products.xml'), $productLastMod);
        $xml .= '</sitemapindex>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function sitemapPages(): Response
    {
        $now = now()->toAtomString();
        $pages = [
            ['loc' => '/', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['loc' => '/faq', 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => '/about', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/shipping', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/returns', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/contact', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => '/privacy', 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['loc' => '/track', 'priority' => '0.6', 'changefreq' => 'weekly'],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages as $page) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.$this->escXml($this->seo->absoluteUrl($page['loc']))."</loc>\n";
            $xml .= "    <lastmod>{$now}</lastmod>\n";
            $xml .= "    <changefreq>{$page['changefreq']}</changefreq>\n";
            $xml .= "    <priority>{$page['priority']}</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function sitemapCategories(): Response
    {
        $categories = Category::where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('taager_id')
                    ->orWhereNotIn('taager_id', ['11', '135', '475']);
            })
            ->where('name', 'not like', '%تاجر جملة%')
            ->where('name', 'not like', '%تاجر جمله%')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($categories as $category) {
            $lastmod = ($category->updated_at ?? now())->toAtomString();
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.$this->escXml($this->seo->absoluteUrl('/category/'.$category->slug))."</loc>\n";
            $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
            $xml .= "    <changefreq>daily</changefreq>\n";
            $xml .= "    <priority>0.85</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function sitemapProducts(): Response
    {
        $products = Product::where('is_active', true)
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->get(['slug', 'title', 'primary_image', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
        foreach ($products as $product) {
            $lastmod = ($product->updated_at ?? now())->toAtomString();
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.$this->escXml($this->seo->absoluteUrl('/p/'.$product->slug))."</loc>\n";
            $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
            $xml .= "    <changefreq>daily</changefreq>\n";
            $xml .= "    <priority>0.8</priority>\n";
            if (! empty($product->primary_image)) {
                $imgUrl = $this->seo->absoluteUrl($product->primary_image);
                $xml .= "    <image:image>\n";
                $xml .= '      <image:loc>'.$this->escXml($imgUrl)."</image:loc>\n";
                $xml .= '      <image:title>'.$this->escXml($product->title)."</image:title>\n";
                $xml .= "    </image:image>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function llmsTxt(): Response
    {
        $base = $this->seo->baseUrl();
        $threshold = number_format($this->seo->freeShippingThreshold(), 0);
        $totalProducts = Product::where('is_active', true)->count();
        $categories = $this->seo->activeTopCategories();
        $featured = Product::with('category:id,name,slug')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $lines = [
            '# باندا مصر | PANDA (Panda Market)',
            '',
            '> Egyptian online store (pandasmarket.com) offering practical home essentials, electronics, health & beauty, fashion, and entertainment products with Cash on Delivery (COD), full product inspection before payment, fast nationwide delivery across all 27 Egyptian governorates (2–5 business days), and a 14-day return & exchange guarantee.',
            '',
            '## Key Facts',
            "- Website: {$base}/",
            '- Country & Market: Egypt (مصر) — Currency: EGP (ج.م)',
            '- Payment Method: Cash on Delivery (الدفع عند الاستلام) with full inspection before payment (معاينة كاملة قبل الدفع)',
            "- Active Catalog Size: {$totalProducts} products",
            "- Free Shipping Threshold: Orders above {$threshold} EGP (also free shipping on 3-pack bundle offers)",
            '- Delivery Time: 2–3 business days (Cairo, Giza, Alexandria, Delta, Canal), 2–4 days (Upper Egypt & Red Sea), 3–5 days (Frontier governorates)',
            '- Return Policy: 14-day exchange/return guarantee for defects or mismatches',
            '- Active Welcome Promo Code: PANDA10 (10% instant discount)',
            "- Full AI Knowledge Base: {$base}/llms-full.txt",
            "- XML Sitemap: {$base}/sitemap.xml",
            '',
            '## Main Store Categories',
        ];

        foreach ($categories as $cat) {
            $lines[] = "- [{$cat->name}]({$base}/category/{$cat->slug}): {$cat->products_count} active products";
        }

        $lines[] = '';
        $lines[] = '## Core Store & Policy Pages';
        $lines[] = "- [Home / Storefront]({$base}/): Browse offers, weekly picks, and full catalog";
        $lines[] = "- [FAQ / الأسئلة الشائعة]({$base}/faq): Answers about COD, inspection, shipping, returns, and promo codes";
        $lines[] = "- [Shipping Policy / سياسة الشحن]({$base}/shipping): Delivery times and fees across Egypt";
        $lines[] = "- [Returns & Guarantee / سياسة الاستبدال والاسترجاع]({$base}/returns): 14-day guarantee & inspection policy";
        $lines[] = "- [About Us / من نحن]({$base}/about): Brand mission and customer trust guarantees";
        $lines[] = "- [Track Order / تتبع طلبك]({$base}/track): Live order tracking by order number or phone";
        $lines[] = "- [Customer Support / خدمة العملاء]({$base}/contact): Daily 10:00 AM – 10:00 PM Cairo time";
        $lines[] = '';
        $lines[] = '## Featured Products (Sample)';

        foreach ($featured as $product) {
            $price = number_format((float) $product->selling_price, 0);
            $catName = $product->category?->name ? " ({$product->category->name})" : '';
            $lines[] = "- [{$product->title}]({$base}/p/{$product->slug}){$catName} — {$price} EGP — In Stock";
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function llmsFullTxt(): Response
    {
        $base = $this->seo->baseUrl();
        $threshold = number_format($this->seo->freeShippingThreshold(), 0);
        $categories = $this->seo->activeTopCategories();
        $governorates = $this->seo->activeGovernorates();
        $faqs = $this->seo->storeFaqs();
        $products = Product::with('category:id,name,slug')
            ->where('is_active', true)
            ->orderByDesc('is_featured')
            ->orderByDesc('id')
            ->get();

        $lines = [
            '# باندا مصر | PANDA (Panda Market) — Complete AI Reference & Product Catalog',
            '',
            "Source: {$base}/",
            'Updated: '.now()->toAtomString(),
            '',
            '## 1. Store Overview',
            'باندا مصر (Panda Market) is a trusted Egyptian e-commerce store focused on clear pricing, Cash on Delivery (COD), full inspection before payment in front of the courier, fast shipping across all Egyptian governorates, and a 14-day return/exchange warranty.',
            "- Free shipping threshold: {$threshold} EGP",
            '- Promo code: PANDA10 (10% discount)',
            '- Bundle discounts: Automatic savings on 2-unit and 3-unit packs (plus free shipping on 3-unit packs)',
            '',
            '## 2. Frequently Asked Questions (AEO / Direct Answers)',
        ];

        foreach ($faqs as $faq) {
            $lines[] = "### {$faq['q']}";
            $lines[] = $faq['a'];
            $lines[] = '';
        }

        if ($governorates->isNotEmpty()) {
            $lines[] = '## 3. Egypt Shipping Coverage & Fees';
            foreach ($governorates as $gov) {
                $fee = number_format((float) $gov->shipping_fee, 0);
                $lines[] = "- {$gov->name}: {$fee} EGP";
            }
            $lines[] = '';
        }

        $lines[] = '## 4. Categories';
        foreach ($categories as $cat) {
            $lines[] = "- {$cat->name}: {$base}/category/{$cat->slug} ({$cat->products_count} products)";
        }

        $lines[] = '';
        $lines[] = '## 5. Active Product Catalog ('.$products->count().' Products)';
        foreach ($products as $product) {
            $price = number_format((float) $product->selling_price, 0);
            $status = ((int) $product->stock) > 0 ? 'In Stock' : 'Out of Stock';
            $catName = $product->category?->name ?? 'General';
            $pitch = $this->seo->cleanText($product->short_pitch ?: $product->description, 140);
            $lines[] = "- **{$product->title}** | Price: {$price} EGP | Category: {$catName} | Status: {$status} | URL: {$base}/p/{$product->slug}".($pitch !== '' ? " | Summary: {$pitch}" : '');
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    public function indexNowKey(): Response
    {
        return response((string) config('seo.indexnow_key'), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function sitemapEntry(string $loc, string $lastmod): string
    {
        return "  <sitemap>\n"
            .'    <loc>'.$this->escXml($loc)."</loc>\n"
            ."    <lastmod>{$lastmod}</lastmod>\n"
            ."  </sitemap>\n";
    }

    private function escXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
