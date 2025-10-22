<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use App\Models\Router;

class GenerateRouterTrafficDataJob implements ShouldQueue
{
    use Queueable;

    protected $router;
    protected $hours;

    /**
     * Create a new job instance.
     */
    public function __construct(Router $router, int $hours = 24)
    {
        $this->router = $router;
        $this->hours = $hours;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info("Starting background generation of traffic data for router: {$this->router->hostname}");
            
            Artisan::call('traffic:generate-sample', [
                'router_id' => $this->router->id,
                '--hours' => $this->hours
            ]);
            
            Log::info("Successfully generated traffic data for router: {$this->router->hostname} (ID: {$this->router->id})");
            
        } catch (\Exception $e) {
            Log::error("Failed to generate traffic data for router {$this->router->hostname}: " . $e->getMessage());
            throw $e;
        }
    }
}
