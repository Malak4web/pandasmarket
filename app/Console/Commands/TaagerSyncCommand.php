<?php

namespace App\Console\Commands;

use App\Services\TaagerService;
use Illuminate\Console\Command;

class TaagerSyncCommand extends Command
{
    protected $signature = 'taager:sync {--pages=2 : Number of product pages to sync} {--category= : Optional Taager Category ID}';
    protected $description = 'Sync categories, Egypt provinces, and products live from Taager Egypt API';

    public function handle(TaagerService $taager): int
    {
        $this->info('Starting Taager Egypt (EGY) API Sync...');

        $cat = $taager->syncCategories();
        $this->line('Categories: ' . ($cat['message'] ?? 'done'));

        $prov = $taager->syncProvinces();
        $this->line('Provinces: ' . ($prov['message'] ?? 'done'));

        $pages = max(1, (int) $this->option('pages'));
        $catId = $this->option('category');

        for ($p = 1; $p <= $pages; $p++) {
            $res = $taager->syncProducts($catId ?: null, $p, 25);
            $this->line("Products page {$p}: " . ($res['message'] ?? 'done'));
            if (!($res['ok'] ?? false)) {
                return self::FAILURE;
            }
        }

        $this->info('Taager Egypt sync completed!');
        return self::SUCCESS;
    }
}
