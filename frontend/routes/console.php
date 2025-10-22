<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule backup jobs to run every minute
Schedule::command('backup:run-scheduler')->everyMinute();

// Schedule traffic data collection every 2 minutes
Schedule::command('traffic:collect')->everyTwoMinutes();

// Schedule traffic data cleanup (remove data older than 30 days) daily at 2 AM
Schedule::command('traffic:cleanup --days=30')->dailyAt('02:00');
