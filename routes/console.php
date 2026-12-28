<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic Daily 100% Taager Egypt Catalog Sync (03:00 AM Cairo time)
Schedule::command('taager:sync')
    ->dailyAt('03:00')
    ->timezone('Africa/Cairo')
    ->withoutOverlapping()
    ->runInBackground();
