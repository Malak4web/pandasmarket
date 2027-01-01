<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SeoAuditCommand extends Command
{
    protected $signature = 'seo:audit {--url=https://pandasmarket.com : Base URL to audit live}';

    protected $description = 'Run a live SEO, GEO, and AEO technical health check on Panda Market';

    public function handle(): int
    {
        $base = rtrim((string) $this->option('url'), '/');
        $issues = [];

        $indexNowKey = (string) config('seo.indexnow_key');

        $checks = [
            ['url' => $base.'/', 'expectStatus' => 200, 'mustContain' => ['application/ld+json', 'OnlineStore', 'FAQPage', 'rel="canonical"']],
            ['url' => $base.'/robots.txt', 'expectStatus' => 200, 'mustContain' => ['Sitemap:', 'GPTBot', 'PerplexityBot', 'Disallow: /admin']],
            ['url' => $base.'/sitemap.xml', 'expectStatus' => 200, 'mustContain' => ['<sitemapindex', 'sitemap-products.xml', 'sitemap-categories.xml']],
            ['url' => $base.'/sitemap-categories.xml', 'expectStatus' => 200, 'mustContain' => ['<urlset', '/category/']],
            ['url' => $base.'/sitemap-products.xml', 'expectStatus' => 200, 'mustContain' => ['<urlset', 'image:image']],
            ['url' => $base.'/llms.txt', 'expectStatus' => 200, 'mustContain' => ['Panda Market', 'llms-full.txt', 'PANDA10']],
            ['url' => $base.'/llms-full.txt', 'expectStatus' => 200, 'mustContain' => ['Active Product Catalog', 'Frequently Asked Questions']],
            ['url' => $base.'/'.$indexNowKey.'.txt', 'expectStatus' => 200, 'mustContain' => [$indexNowKey]],
            ['url' => $base.'/faq', 'expectStatus' => 200, 'mustContain' => ['FAQPage', 'معاينة']],
            ['url' => $base.'/admin', 'expectStatus' => 200, 'mustContain' => ['noindex, nofollow']],
            ['url' => $base.'/this-page-should-not-exist-404-check', 'expectStatus' => 404, 'mustContain' => ['noindex']],
        ];

        $sampleUrls = [
            ['sitemap' => $base.'/sitemap-categories.xml', 'mustContain' => ['CollectionPage', 'ItemList', 'BreadcrumbList']],
            ['sitemap' => $base.'/sitemap-products.xml', 'mustContain' => ['"@type":"Product"', 'OfferShippingDetails', 'MerchantReturnPolicy', 'FAQPage']],
        ];
        foreach ($sampleUrls as $sample) {
            try {
                $xmlBody = Http::timeout(15)->get($sample['sitemap'])->body();
                if (preg_match('#<loc>(.*?)</loc>#', $xmlBody, $m)) {
                    $checks[] = [
                        'url' => html_entity_decode($m[1], ENT_XML1 | ENT_QUOTES, 'UTF-8'),
                        'expectStatus' => 200,
                        'mustContain' => $sample['mustContain'],
                    ];
                }
            } catch (\Throwable) {
                // Handled by primary sitemap check above.
            }
        }

        foreach ($checks as $check) {
            try {
                $res = Http::timeout(15)->get($check['url']);
                $status = $res->status();
                $body = $res->body();

                if ($status !== $check['expectStatus']) {
                    $issues[] = "[STATUS] {$check['url']} returned {$status} (expected {$check['expectStatus']})";
                    $this->error("FAIL {$check['url']} — HTTP {$status}");

                    continue;
                }

                $missing = [];
                foreach ($check['mustContain'] as $needle) {
                    if (! str_contains($body, $needle)) {
                        $missing[] = $needle;
                    }
                }

                if (! empty($missing)) {
                    $issues[] = "[CONTENT] {$check['url']} missing: ".implode(', ', $missing);
                    $this->warn("WARN {$check['url']} — missing: ".implode(', ', $missing));
                } else {
                    $this->info("PASS {$check['url']} (HTTP {$status})");
                }
            } catch (\Throwable $e) {
                $issues[] = "[ERROR] {$check['url']} — {$e->getMessage()}";
                $this->error("ERR  {$check['url']} — {$e->getMessage()}");
            }
        }

        if (empty($issues)) {
            $this->info('ALL SEO / GEO / AEO LIVE CHECKS PASSED!');

            return self::SUCCESS;
        }

        $this->error('Found '.count($issues).' issue(s).');

        return self::FAILURE;
    }
}
