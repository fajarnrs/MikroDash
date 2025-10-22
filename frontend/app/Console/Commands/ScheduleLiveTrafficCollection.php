<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Router;
use App\Jobs\CollectLiveTrafficDataJob;

class ScheduleLiveTrafficCollection extends Command
{
    protected $signature = 'traffic:schedule-live-collection';
    protected $description = 'Schedule live traffic data collection for all active routers every 5 minutes';

    public function handle()
    {
        $activeRouters = Router::where('status', 'UP')->get();
        
        if ($activeRouters->isEmpty()) {
            $this->info('No active routers found for live traffic collection');
            return;
        }

        foreach ($activeRouters as $router) {
            // Dispatch job for each router
            CollectLiveTrafficDataJob::dispatch($router);
            $this->info("Scheduled live traffic collection for: {$router->hostname}");
        }

        $this->info("Scheduled live traffic collection for {$activeRouters->count()} routers");
    }
}