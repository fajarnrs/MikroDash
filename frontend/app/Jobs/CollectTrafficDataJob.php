<?php

namespace App\Jobs;

use App\Models\Router;
use App\Models\TrafficData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CollectTrafficDataJob implements ShouldQueue
{
    use Queueable;

    protected $goApiBase;

    public function __construct()
    {
        $this->goApiBase = config('services.go.base', 'http://127.0.0.1:8081/api/v1');
    }

    public function handle(): void
    {
        Log::info('Starting traffic data collection job');
        
        $routers = Router::where('status', 'UP')->get();
        $totalCollected = 0;
        
        foreach ($routers as $router) {
            try {
                $collected = $this->collectRouterTrafficData($router);
                $totalCollected += $collected;
                Log::info("Collected {$collected} interface data from router {$router->hostname}");
            } catch (\Exception $e) {
                Log::warning("Failed to collect traffic data for router {$router->hostname}: " . $e->getMessage());
            }
        }
        
        Log::info("Traffic data collection completed. Total interfaces: {$totalCollected}");
    }

    protected function collectRouterTrafficData(Router $router): int
    {
        // Get interfaces for this router
        $response = Http::timeout(30)->get("{$this->goApiBase}/routers/{$router->id}/interfaces");
        
        if (!$response->successful()) {
            Log::warning("Failed to get interfaces for router {$router->hostname}");
            return 0;
        }
        
        $interfacesData = $response->json();
        $interfaces = $interfacesData['active'] ?? [];
        
        $recordedAt = now();
        $collected = 0;
        
        foreach ($interfaces as $interface) {
            try {
                $collected += $this->collectInterfaceTrafficData($router, $interface['Name'], $recordedAt);
            } catch (\Exception $e) {
                Log::warning("Failed to collect traffic for interface {$interface['Name']} on router {$router->hostname}: " . $e->getMessage());
            }
        }
        
        return $collected;
    }

    protected function collectInterfaceTrafficData(Router $router, string $interfaceName, Carbon $recordedAt): int
    {
        // Get traffic data for this interface
        $response = Http::timeout(30)->get("{$this->goApiBase}/routers/{$router->id}/if/" . urlencode($interfaceName) . "/traffic");
        
        if (!$response->successful()) {
            return 0; // Skip if interface traffic not available
        }
        
        $trafficData = $response->json();
        
        // Save traffic data
        TrafficData::create([
            'router_id' => $router->id,
            'interface_name' => $interfaceName,
            'rx_bytes' => $trafficData['RxBytes'] ?? 0,
            'tx_bytes' => $trafficData['TxBytes'] ?? 0,
            'rx_packets' => $trafficData['RxPackets'] ?? 0,
            'tx_packets' => $trafficData['TxPackets'] ?? 0,
            'rx_rate' => $trafficData['RxBps'] ?? 0,
            'tx_rate' => $trafficData['TxBps'] ?? 0,
            'recorded_at' => $recordedAt,
        ]);
        
        return 1;
    }
}
