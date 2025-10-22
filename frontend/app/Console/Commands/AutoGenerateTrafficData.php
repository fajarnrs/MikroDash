<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Router;

class AutoGenerateTrafficData extends Command
{
    protected $signature = 'traffic:auto-generate';
    protected $description = 'Automatically generate sample data for new routers without traffic data';

    public function handle()
    {
        $routersWithoutData = Router::where('status', 'UP')
            ->whereDoesntHave('trafficData')
            ->get();

        if ($routersWithoutData->isEmpty()) {
            $this->info('No new routers found that need sample data');
            return;
        }

        foreach ($routersWithoutData as $router) {
            $this->info("Auto-generating sample data for new router: {$router->hostname}");
            
            $this->call('traffic:generate-sample', [
                'router_id' => $router->id,
                '--hours' => 24 // Generate 24 hours of sample data for new routers
            ]);
        }

        $this->info('Auto-generation completed for all new routers!');
    }
}