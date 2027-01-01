<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoGeoAeoTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): array
    {
        $category = Category::create([
            'name' => 'إلكترونيات',
            'slug' => 'electronics',
            'icon' => '⚡',
            'description' => 'أحدث الإلكترونيات الذكية في مصر',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'title' => 'كشاف تخييم ذكي مع باور بانك',
            'slug' => 'smart-camping-lantern',
            'short_pitch' => 'كشاف عملي للرحلات والطوارئ مع بطارية قوية',
            'description' => 'كشاف تخييم متعدد الاستخدامات مناسب للرحلات والمنزل.',
            'features' => ['بطارية تدوم طويلاً', 'مقاوم للماء'],
            'primary_image' => '/images/campaigns/banner-electronics.jpg',
            'gallery' => ['/images/campaigns/banner-electronics.jpg'],
            'selling_price' => 450,
            'compare_at_price' => 600,
            'stock' => 25,
            'is_featured' => true,
            'is_active' => true,
        ]);

        return [$category, $product];
    }

    public function test_homepage_renders_seo_meta_json_ld_and_ssr_content(): void
    {
        [$category, $product] = $this->seedCatalog();

        $response = $this->get('/');

        $response->assertStatus(200)
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('hreflang="ar-EG"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('OnlineStore', false)
            ->assertSee('SearchAction', false)
            ->assertSee('FAQPage', false)
            ->assertSee($product->title)
            ->assertSee('/category/'.$category->slug, false)
            ->assertSee('/p/'.$product->slug, false);
    }

    public function test_product_page_renders_product_schema_breadcrumbs_and_faqs(): void
    {
        [$category, $product] = $this->seedCatalog();

        $response = $this->get('/p/'.$product->slug);

        $response->assertStatus(200)
            ->assertSee($product->title)
            ->assertSee('og:type" content="product"', false)
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"priceCurrency":"EGP"', false)
            ->assertSee('MerchantReturnPolicy', false)
            ->assertSee('OfferShippingDetails', false)
            ->assertSee('BreadcrumbList', false)
            ->assertSee('FAQPage', false);
    }

    public function test_missing_product_returns_real_404_not_soft_404(): void
    {
        $response = $this->get('/p/nonexistent-product-slug-999');

        $response->assertStatus(404)
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('noindex, follow', false);
    }

    public function test_category_page_renders_collection_schema_and_products(): void
    {
        [$category, $product] = $this->seedCatalog();

        $response = $this->get('/category/'.$category->slug);

        $response->assertStatus(200)
            ->assertSee('CollectionPage', false)
            ->assertSee('ItemList', false)
            ->assertSee($category->name)
            ->assertSee($product->title);
    }

    public function test_faq_and_info_pages_render_correctly(): void
    {
        $this->get('/faq')
            ->assertStatus(200)
            ->assertSee('FAQPage', false)
            ->assertSee('معاينة');

        $this->get('/shipping')->assertStatus(200)->assertSee('سياسة الشحن');
        $this->get('/returns')->assertStatus(200)->assertSee('14 يوم');
        $this->get('/about')->assertStatus(200)->assertSee('باندا مصر');
        $this->get('/track')->assertStatus(200)->assertSee('تتبع طلبك');
    }

    public function test_admin_route_is_marked_noindex_nofollow(): void
    {
        $this->get('/admin')
            ->assertStatus(200)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertSee('noindex, nofollow, noarchive', false);
    }

    public function test_xml_sitemaps_return_valid_xml(): void
    {
        [$category, $product] = $this->seedCatalog();

        $this->get('/sitemap.xml')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<sitemapindex', false)
            ->assertSee('sitemap-products.xml', false);

        $this->get('/sitemap-pages.xml')
            ->assertStatus(200)
            ->assertSee('/faq', false);

        $this->get('/sitemap-categories.xml')
            ->assertStatus(200)
            ->assertSee('/category/'.$category->slug, false);

        $this->get('/sitemap-products.xml')
            ->assertStatus(200)
            ->assertSee('/p/'.$product->slug, false)
            ->assertSee('<image:image>', false);
    }

    public function test_llms_txt_and_llms_full_txt_and_indexnow_key_work(): void
    {
        [$category, $product] = $this->seedCatalog();

        $this->get('/llms.txt')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Panda Market')
            ->assertSee('/category/'.$category->slug)
            ->assertSee('/p/'.$product->slug);

        $this->get('/llms-full.txt')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Active Product Catalog')
            ->assertSee($product->title);

        $key = (string) config('seo.indexnow_key');
        $this->get('/'.$key.'.txt')
            ->assertStatus(200)
            ->assertSee($key);
    }

    public function test_product_faqs_and_shipping_fee_are_clean_and_accurate(): void
    {
        Governorate::create([
            'name' => 'القاهرة',
            'shipping_fee' => 85,
            'delivery_eta' => '2-3 أيام',
            'is_active' => true,
        ]);

        [$category, $product] = $this->seedCatalog();
        $product->update([
            'faqs' => [
                ['q' => 'تفاصيل <b>المنتج</b>؟', 'a' => '3 متر <br><br><strong>مقاوم للماء</strong>'],
            ],
        ]);

        $response = $this->get('/p/'.$product->slug);

        $response->assertStatus(200)
            ->assertDontSee('<br>', false)
            ->assertDontSee('&lt;br&gt;', false)
            ->assertDontSee('&lt;strong&gt;', false)
            ->assertDontSee('<b>', false)
            ->assertSee('"value":85', false)
            ->assertSee('3 متر مقاوم للماء', false);

        $apiResponse = $this->getJson('/api/products/'.$product->slug);
        $apiResponse->assertStatus(200);
        $apiFaqAnswer = $apiResponse->json('product.faqs.0.a');
        $this->assertStringNotContainsString('<br>', (string) $apiFaqAnswer);
        $this->assertStringNotContainsString('<strong>', (string) $apiFaqAnswer);
        $this->assertStringContainsString('مقاوم للماء', (string) $apiFaqAnswer);
    }
}
