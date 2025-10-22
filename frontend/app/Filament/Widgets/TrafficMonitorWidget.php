<?php

namespace App\Filament\Widgets;

use App\Models\Router;
use App\Models\TrafficData;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;

class TrafficMonitorWidget extends Widget
{
    protected static string $view = 'filament.widgets.traffic-monitor-clean';
    
    protected static ?int $sort = 4; // Kembalikan ke posisi asli
    
    protected int | string | array $columnSpan = 'full';
    
    protected static bool $isLazy = false;
    
    public function getHeading(): string
    {
        return 'Traffic Monitoring';
    }
    
    protected function getGoApiUrl(): string
    {
        return env('GO_API_URL', 'http://localhost:8081/api/v1');
    }
    
    public function getAvailableRouters()
    {
        return Router::where('status', 'UP')->select('id', 'hostname', 'host')->get();
    }
    
    public function getRouterInterfaces($routerId)
    {
        try {
            // First try to get from Go API for real-time data
            $response = Http::timeout(10)->get($this->getGoApiUrl() . "/routers/{$routerId}/interfaces");
            
            if ($response->successful()) {
                $data = $response->json();
                $interfaces = [];
                
                // Use active interfaces from the API
                if (isset($data['active']) && is_array($data['active'])) {
                    foreach ($data['active'] as $interface) {
                        $interfaces[] = [
                            'name' => $interface['Name'],
                            'display_name' => $interface['Name'] . ' (' . $interface['Type'] . ')',
                            'type' => $interface['Type']
                        ];
                    }
                }
                
                return collect($interfaces);
            }
        } catch (\Exception $e) {
            Log::warning("Failed to fetch interfaces from Go API: " . $e->getMessage());
        }
        
        // Fallback to database data if API fails
        return TrafficData::where('router_id', $routerId)
            ->select('interface_name')
            ->distinct()
            ->pluck('interface_name')
            ->map(function ($interface) {
                return [
                    'name' => $interface,
                    'display_name' => $interface
                ];
            });
    }
    
    public function getTrafficHistory($routerId, $interfaceName, $hours = 24)
    {
        return TrafficData::getTrafficHistory($routerId, $interfaceName, $hours);
    }
    
    public function getLatestTrafficData($routerId, $interfaceName)
    {
        return TrafficData::getLatestForInterface($routerId, $interfaceName);
    }
    
    public function getRealTimeTrafficData($routerId, $interfaceName)
    {
        try {
            $response = Http::timeout(10)->get($this->getGoApiUrl() . "/routers/{$routerId}/if/{$interfaceName}/traffic");
            
            if ($response->successful()) {
                return $response->json();
            }
        } catch (\Exception $e) {
            Log::warning("Failed to fetch real-time traffic data: " . $e->getMessage());
        }
        
        return null;
    }
}