<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Router;
use App\Models\TrafficData;
use Carbon\Carbon;

class CollectLiveTrafficDataJob implements ShouldQueue
{
    use Queueable;

    protected $router;

    /**
     * Create a new job instance.
     */
    public function __construct(Router $router)
    {
        $this->router = $router;
    }

    /**
     * Execute the job - Collect live traffic data every 5 minutes
     */
    public function handle(): void
    {
        try {
            Log::info("Starting live traffic collection for router: {$this->router->hostname}");
            
            $goApiBase = env('GO_API_URL', 'http://localhost:8081/api/v1');
            
            // Get live interfaces first
            $response = Http::timeout(15)->get("{$goApiBase}/routers/{$this->router->id}/interfaces");
            
            if (!$response->successful()) {
                Log::warning("Failed to get interfaces for router {$this->router->hostname}");
                return;
            }
            
            $interfacesData = $response->json();
            $activeInterfaces = $interfacesData['active'] ?? [];
            
            $collected = 0;
            
            foreach ($activeInterfaces as $interface) {
                $interfaceName = $interface['Name'] ?? null;
                
                if (!$interfaceName || !($interface['Running'] ?? false)) {
                    continue; // Skip non-running interfaces
                }
                
                try {
                    // Get live traffic data for this interface
                    $trafficResponse = Http::timeout(10)->get("{$goApiBase}/routers/{$this->router->id}/if/" . urlencode($interfaceName) . "/traffic");
                    
                    if ($trafficResponse->successful()) {
                        $trafficData = $trafficResponse->json();
                        
                        // Store the traffic data (5-minute intervals)
                        TrafficData::create([
                            'router_id' => $this->router->id,
                            'interface_name' => $interfaceName,
                            'rx_bytes' => $trafficData['RxBytes'] ?? 0,
                            'tx_bytes' => $trafficData['TxBytes'] ?? 0,
                            'rx_packets' => $trafficData['RxPackets'] ?? 0,
                            'tx_packets' => $trafficData['TxPackets'] ?? 0,
                            'rx_rate' => $trafficData['RxBps'] ?? 0,
                            'tx_rate' => $trafficData['TxBps'] ?? 0,
                            'recorded_at' => now()
                        ]);
                        
                        $collected++;
                    }
                    
                } catch (\Exception $e) {
                    Log::warning("Failed to collect traffic for interface {$interfaceName}: " . $e->getMessage());
                }
            }
            
            Log::info("Collected live traffic data for {$collected} interfaces on router: {$this->router->hostname}");
            
        } catch (\Exception $e) {
            Log::error("Failed to collect live traffic for router {$this->router->hostname}: " . $e->getMessage());
            throw $e;
        }
    }
}
