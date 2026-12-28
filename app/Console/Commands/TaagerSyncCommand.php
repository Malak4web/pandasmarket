<?php

namespace App\Console\Commands;

use App\Services\TaagerService;
use Illuminate\Console\Command;

class TaagerSyncCommand extends Command
{
    protected $signature = 'taager:sync';
    protected $description = 'Sync 100% of Taager Egypt categories, provinces, and products live from Taager API';

    public function handle(TaagerService $taager): int
    {
        $this->info('Starting Full 100% Taager Egypt (EGY) Catalog Sync...');
        $res = $taager->syncFullEgyptCatalog(true);
        $this->line($res['message'] ?? 'done');
        return ($res['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
