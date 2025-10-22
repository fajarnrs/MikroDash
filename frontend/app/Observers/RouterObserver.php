<?php

namespace App\Observers;

use App\Models\Router;
use App\Jobs\GenerateRouterTrafficDataJob;
use App\Jobs\CollectLiveTrafficDataJob;
use Illuminate\Support\Facades\Log;

class RouterObserver
{
    /**
     * Handle the Router "created" event.
     */
    public function created(Router $router): void
    {
        Log::info("New router created: {$router->hostname} (ID: {$router->id})");
        
        // Auto-generate sample traffic data for new router (1 month history)
        $this->scheduleTrafficDataGeneration($router);
        
        // Start live traffic collection if router is UP
        if ($router->status === 'UP') {
            $this->startLiveTrafficCollection($router);
        }
    }

    /**
     * Handle the Router "updated" event.
     */
    public function updated(Router $router): void
    {
        // If router status changed to UP
        if ($router->status === 'UP' && $router->wasChanged('status')) {
            Log::info("Router status changed to UP: {$router->hostname} (ID: {$router->id})");
            
            // Generate sample data if none exists
            if (!$router->trafficData()->exists()) {
                $this->scheduleTrafficDataGeneration($router);
            }
            
            // Start live collection
            $this->startLiveTrafficCollection($router);
        }
    }

    private function scheduleTrafficDataGeneration(Router $router): void
    {
        // Generate 30 days of sample data for new router (queue it to avoid blocking request)
        GenerateRouterTrafficDataJob::dispatch($router, 720); // 30 days = 720 hours
        Log::info("Queued auto-generation of 30 days of traffic data for new router: {$router->hostname} (ID: {$router->id})");
    }

    /**
     * Start live traffic collection for active router
     */
    private function startLiveTrafficCollection(Router $router): void
    {
        try {
            // Start immediate live traffic collection
            CollectLiveTrafficDataJob::dispatch($router)
                ->delay(now()->addSeconds(30));
            
            Log::info("Scheduled live traffic collection for router: {$router->hostname}");
            
        } catch (\Exception $e) {
            Log::error("Failed to schedule live traffic collection for router {$router->hostname}: " . $e->getMessage());
        }
    }
}
