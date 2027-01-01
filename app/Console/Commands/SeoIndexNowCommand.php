<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\SeoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SeoIndexNowCommand extends Command
{
    protected $signature = 'seo:indexnow {--url= : Base URL to submit} {--limit=600 : Max product URLs to submit} {--from-sitemap : Fetch URLs from live XML sitemaps instead of local DB} {--dry-run : Show payload without sending}';

    protected $description = 'Submit key Panda Market URLs to IndexNow (Bing, ChatGPT Search, Yandex, Seznam, Naver)';

    public function handle(SeoService $seo): int
    {
        $optUrl = rtrim((string) $this->option('url'), '/');
        $baseUrl = $optUrl !== '' ? $optUrl : $seo->baseUrl();
        $fromSitemap = (bool) $this->option('from-sitemap');
        if ($fromSitemap && $optUrl === '' && (str_contains($baseUrl, 'localhost') || str_contains($baseUrl, '127.0.0.1'))) {
            $baseUrl = 'https://pandasmarket.com';
        }
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $key = (string) config('seo.indexnow_key');
        $limit = max(1, (int) $this->option('limit'));

        $urls = $fromSitemap
            ? $this->collectFromSitemaps($baseUrl, $limit)
            : $this->collectFromDatabase($seo, $limit);

        if (empty($urls) && ! $fromSitemap) {
            $this->warn('Local database empty or unavailable — falling back to live XML sitemaps.');
            if ($optUrl === '' && (str_contains($baseUrl, 'localhost') || str_contains($baseUrl, '127.0.0.1'))) {
                $baseUrl = 'https://pandasmarket.com';
                $host = (string) parse_url($baseUrl, PHP_URL_HOST);
            }
            $urls = $this->collectFromSitemaps($baseUrl, $limit);
        }

        $urls = array_values(array_unique($urls));

        if (empty($urls)) {
            $this->error('No URLs found to submit to IndexNow.');

            return self::FAILURE;
        }

        $payload = [
            'host' => $host,
            'key' => $key,
            'keyLocation' => $baseUrl.'/'.$key.'.txt',
            'urlList' => $urls,
        ];

        if ($this->option('dry-run')) {
            $this->info('Dry run: '.count($urls).' URLs prepared for host '.$host);
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->post('https://api.indexnow.org/indexnow', $payload);

        if ($response->successful()) {
            $this->info('IndexNow accepted '.count($urls).' URLs (HTTP '.$response->status().').');

            return self::SUCCESS;
        }

        $this->error('IndexNow failed (HTTP '.$response->status().'): '.$response->body());

        return self::FAILURE;
    }

    /**
     * @return array<int, string>
     */
    private function collectFromDatabase(SeoService $seo, int $limit): array
    {
        try {
            $urls = [
                $seo->absoluteUrl('/'),
                $seo->absoluteUrl('/faq'),
                $seo->absoluteUrl('/about'),
                $seo->absoluteUrl('/shipping'),
                $seo->absoluteUrl('/returns'),
                $seo->absoluteUrl('/contact'),
                $seo->absoluteUrl('/privacy'),
                $seo->absoluteUrl('/track'),
            ];

            $categories = Category::where('is_active', true)->pluck('slug');
            foreach ($categories as $slug) {
                $urls[] = $seo->absoluteUrl('/category/'.$slug);
            }

            $products = Product::where('is_active', true)
                ->orderByDesc('updated_at')
                ->limit($limit)
                ->pluck('slug');
            foreach ($products as $slug) {
                $urls[] = $seo->absoluteUrl('/p/'.$slug);
            }

            return $products->isEmpty() && $categories->isEmpty() ? [] : $urls;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, string>
     */
    private function collectFromSitemaps(string $baseUrl, int $limit): array
    {
        $urls = [];
        foreach (['/sitemap-pages.xml', '/sitemap-categories.xml'] as $path) {
            $urls = array_merge($urls, $this->extractSitemapLocs($baseUrl.$path));
        }

        $productUrls = array_slice($this->extractSitemapLocs($baseUrl.'/sitemap-products.xml'), 0, $limit);

        return array_merge($urls, $productUrls);
    }

    /**
     * @return array<int, string>
     */
    private function extractSitemapLocs(string $sitemapUrl): array
    {
        try {
            $body = Http::timeout(20)->get($sitemapUrl)->body();
            if (preg_match_all('#<loc>(.*?)</loc>#', $body, $matches)) {
                return array_map(
                    fn ($u) => html_entity_decode(trim($u), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
                    $matches[1]
                );
            }
        } catch (\Throwable) {
            return [];
        }

        return [];
    }
}
