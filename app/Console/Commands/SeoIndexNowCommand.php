<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\SeoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SeoIndexNowCommand extends Command
{
    protected $signature = 'seo:indexnow {--limit=200 : Max product URLs to submit} {--dry-run : Show payload without sending}';

    protected $description = 'Submit key Panda Market URLs to IndexNow (Bing, ChatGPT Search, Yandex, Seznam, Naver)';

    public function handle(SeoService $seo): int
    {
        $baseUrl = $seo->baseUrl();
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $key = (string) config('seo.indexnow_key');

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

        $limit = max(1, (int) $this->option('limit'));
        $products = Product::where('is_active', true)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->pluck('slug');
        foreach ($products as $slug) {
            $urls[] = $seo->absoluteUrl('/p/'.$slug);
        }

        $urls = array_values(array_unique($urls));

        $payload = [
            'host' => $host,
            'key' => $key,
            'keyLocation' => $seo->absoluteUrl('/'.$key.'.txt'),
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
}
