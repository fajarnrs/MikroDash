<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Live traffic collection every 5 minutes
        $schedule->command('traffic:schedule-live-collection')
                 ->everyFiveMinutes()
                 ->withoutOverlapping()
                 ->runInBackground()
                 ->appendOutputTo(storage_path('logs/traffic-collection.log'));

        // Clean old traffic data daily at 2 AM (keep 30 days)
        $schedule->command('traffic:cleanup --days=30')
                 ->dailyAt('02:00')
                 ->withoutOverlapping()
                 ->appendOutputTo(storage_path('logs/traffic-cleanup.log'));

        // Auto-cleanup backup schedules daily at 3 AM (remove orphaned routers)
        $schedule->command('backup:cleanup-schedules')
                 ->dailyAt('03:00')
                 ->withoutOverlapping()
                 ->appendOutputTo(storage_path('logs/backup-cleanup.log'));

        // Optional: Generate sample data for new routers hourly
        $schedule->command('traffic:auto-generate')
                 ->hourly()
                 ->withoutOverlapping()
                 ->appendOutputTo(storage_path('logs/auto-generate.log'));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}