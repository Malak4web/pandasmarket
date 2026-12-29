<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic 100% Taager Egypt Catalog & Keep-Alive Sync (Every 4 hours)
Schedule::command('taager:sync')
    ->everyFourHours()
    ->timezone('Africa/Cairo')
    ->withoutOverlapping()
    ->runInBackground();
