<?php

namespace App\Http\Controllers;

use App\Models\Router;
use App\Models\TrafficData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TrafficDataController extends Controller
{
    protected $goApiBase;

    public function __construct()
    {
        $this->goApiBase = config('services.go.base', 'http://127.0.0.1:8081/api/v1');
    }

    /**
     * Get available routers for traffic monitoring
     */
    public function getRouters()
    {
        $routers = Router::select('id', 'hostname', 'host', 'status')
            ->where('status', 'UP')
            ->orderBy('hostname')
            ->get();

        return response()->json($routers);
    }

    /**
     * Get interfaces for a specific router (from Go API + stored data)
     */
    public function getInterfaces(Request $request, $routerId)
    {
        try {
            // Priority 1: Get LIVE interfaces from Go API (real-time from MikroTik)
            $liveInterfaces = $this->fetchLiveInterfacesFromGoApi($routerId);
            
            if (!empty($liveInterfaces)) {
                Log::info("Found {count} live interfaces for router {$routerId}", [
                    'count' => count($liveInterfaces),
                    'router_id' => $routerId
                ]);
                return response()->json([
                    'interfaces' => $liveInterfaces
                ]);
            }

            // Priority 2: Get from stored traffic data (historical)
            $storedInterfaces = TrafficData::where('router_id', $routerId)
                ->select('interface_name')
                ->distinct()
                ->pluck('interface_name')
                ->map(function ($interface) {
                    return [
                        'name' => $interface,
                        'display_name' => $interface,
                        'type' => 'stored'
                    ];
                })
                ->toArray();

            if (!empty($storedInterfaces)) {
                Log::info("Found {count} stored interfaces for router {$routerId}", [
                    'count' => count($storedInterfaces),
                    'router_id' => $routerId
                ]);
                return response()->json([
                    'interfaces' => $storedInterfaces
                ]);
            }

            Log::warning("No interfaces found for router {$routerId}");
            return response()->json([
                'interfaces' => []
            ]);
            
        } catch (\Exception $e) {
            Log::error("Error getting interfaces for router {$routerId}: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Fetch live interfaces from Go API (real-time from MikroTik)
     */
    protected function fetchLiveInterfacesFromGoApi($routerId)
    {
        try {
            $response = Http::timeout(10)->get("{$this->goApiBase}/routers/{$routerId}/interfaces");
            
            if ($response->successful()) {
                $data = $response->json();
                
                // Check if there's an error in the response
                if (isset($data['error'])) {
                    \Log::warning("Go API error for router {$routerId}: " . $data['error']);
                    return $this->getFallbackInterfaces($routerId);
                }
                
                $interfaces = [];
                
                // Process active interfaces only
                if (isset($data['active']) && is_array($data['active'])) {
                    foreach ($data['active'] as $interface) {
                        if (isset($interface['Name']) && !empty($interface['Name'])) {
                            $interfaces[] = [
                                'name' => $interface['Name'],
                                'display_name' => $this->formatInterfaceDisplayName($interface),
                                'type' => $interface['Type'] ?? 'unknown',
                                'running' => $interface['Running'] ?? false,
                                'live' => true
                            ];
                        }
                    }
                }
                
                // If we got valid interfaces, return them
                if (!empty($interfaces)) {
                    // Sort interfaces by importance (WAN first, then LAN, etc.)
                    usort($interfaces, function($a, $b) {
                        $priority = ['WAN' => 1, 'LAN' => 2, 'ether' => 3, 'bridge' => 4, 'vlan' => 5];
                        
                        $aPriority = 999;
                        $bPriority = 999;
                        
                        foreach ($priority as $type => $prio) {
                            if (stripos($a['name'], $type) !== false) $aPriority = $prio;
                            if (stripos($b['name'], $type) !== false) $bPriority = $prio;
                        }
                        
                        return $aPriority - $bPriority;
                    });
                
                    return $interfaces;
                }
            }
        } catch (\Exception $e) {
            \Log::warning("Failed to fetch live interfaces from Go API for router {$routerId}: " . $e->getMessage());
        }
        
        // Fallback to database interfaces if API fails
        return $this->getFallbackInterfaces($routerId);
    }

    /**
     * Get fallback interfaces from database traffic data
     */
    protected function getFallbackInterfaces($routerId)
    {
        try {
            // Get unique interface names from traffic data for this router
            $interfaces = TrafficData::where('router_id', $routerId)
                ->select('interface_name')
                ->distinct()
                ->whereNotNull('interface_name')
                ->where('interface_name', '!=', '')
                ->orderBy('interface_name')
                ->get()
                ->map(function($item) {
                    return [
                        'name' => $item->interface_name,
                        'display_name' => $item->interface_name,
                        'type' => 'unknown',
                        'running' => true,
                        'live' => false // Mark as not live since from DB
                    ];
                })
                ->toArray();

            return $interfaces;
        } catch (\Exception $e) {
            \Log::error("Failed to get fallback interfaces for router {$routerId}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Format interface display name for better UX
     */
    private function formatInterfaceDisplayName($interface)
    {
        $name = $interface['Name'];
        $type = $interface['Type'] ?? '';
        $running = $interface['Running'] ?? false;
        
        $status = $running ? '🟢' : '🔴';
        
        if ($type && $type !== 'ether') {
            return "{$status} {$name} ({$type})";
        }
        
        return "{$status} {$name}";
    }
    
    /**
     * Fetch interfaces from Go API
     */
    protected function fetchGoApiInterfaces($routerId)
    {
        try {
            $response = Http::timeout(10)->get("{$this->goApiBase}/routers/{$routerId}/interfaces");
            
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
                
                return $interfaces;
            }
        } catch (\Exception $e) {
            Log::warning("Failed to fetch interfaces from Go API for router {$routerId}: " . $e->getMessage());
        }
        
        return null;
    }
    
    /**
     * Get traffic data for monitoring widget
     */
    public function getTrafficData(Request $request)
    {
        try {
            $routerId = $request->get('router_id');
            $interfaceName = $request->get('interface');
            $hours = $request->get('hours', 24);
            
            if (!$routerId || !$interfaceName) {
                return response()->json(['error' => 'Router ID and interface name are required'], 400);
            }

            // Get LIVE current data from MikroTik
            $liveData = $this->getLiveTrafficFromMikroTik($routerId, $interfaceName);
            
            // Get historical data (5-minute intervals)
            $historicalData = $this->getHistoricalTrafficData($routerId, $interfaceName, $hours);
            
            // Merge live data with historical for seamless experience
            if ($liveData && !empty($historicalData)) {
                // Add current live data as the latest point
                $historicalData[] = [
                    'rx_rate' => $liveData['rx_rate'],
                    'tx_rate' => $liveData['tx_rate'],
                    'rx_bytes' => $liveData['rx_bytes'] ?? 0,
                    'tx_bytes' => $liveData['tx_bytes'] ?? 0,
                    'rx_packets' => $liveData['rx_packets'] ?? 0,
                    'tx_packets' => $liveData['tx_packets'] ?? 0,
                    'recorded_at' => now()->toISOString(),
                    'live' => true
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $historicalData ?: [],
                'current_stats' => $liveData ?: ($historicalData ? end($historicalData) : null),
                'count' => count($historicalData ?: []),
                'is_live' => !empty($liveData),
                'interval' => '5 minutes'
            ]);
            
        } catch (\Exception $e) {
            Log::error("Traffic data error: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get LIVE traffic data directly from MikroTik via Go API
     */
    private function getLiveTrafficFromMikroTik($routerId, $interfaceName)
    {
        try {
            $response = Http::timeout(10)->get("{$this->goApiBase}/routers/{$routerId}/if/" . urlencode($interfaceName) . "/traffic");
            
            if ($response->successful()) {
                $data = $response->json();
                
                return [
                    'rx_rate' => $data['RxBps'] ?? 0,
                    'tx_rate' => $data['TxBps'] ?? 0,
                    'rx_bytes' => $data['RxBytes'] ?? 0,
                    'tx_bytes' => $data['TxBytes'] ?? 0,
                    'rx_packets' => $data['RxPackets'] ?? 0,
                    'tx_packets' => $data['TxPackets'] ?? 0,
                    'timestamp' => now()->timestamp * 1000,
                    'live' => true
                ];
            }
        } catch (\Exception $e) {
            Log::warning("Failed to get live traffic for router {$routerId}, interface {$interfaceName}: " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Get historical traffic data with smart aggregation based on time range
     */
    private function getHistoricalTrafficData($routerId, $interfaceName, $hours)
    {
        $baseQuery = TrafficData::where('router_id', $routerId)
            ->where('interface_name', $interfaceName)
            ->where('recorded_at', '>=', now()->subHours($hours))
            ->orderBy('recorded_at');

        // Try exact match first
        $data = $this->executeTrafficQuery($baseQuery, $hours);
        
        // If no exact match found, try fuzzy matching
        if (empty($data)) {
            \Log::info("No exact match for interface '{$interfaceName}', trying fuzzy match for router {$routerId}...");
            $data = $this->getFuzzyMatchHistory($routerId, $interfaceName, $hours);
        }
        
        return $data;
    }
    
    /**
     * Execute traffic query with smart aggregation
     */
    private function executeTrafficQuery($baseQuery, $hours)
    {
        // Smart aggregation based on time range
        if ($hours <= 24) {
            // <= 24 hours: 5-minute detail (raw data)
            $maxPoints = min(288, $hours * 12); // Max 288 points (24h * 12 per hour)
            
            return $baseQuery
                ->limit($maxPoints)
                ->get(['rx_rate', 'tx_rate', 'rx_bytes', 'tx_bytes', 'rx_packets', 'tx_packets', 'recorded_at'])
                ->toArray();
                
        } elseif ($hours <= 168) {
            // 1-7 days: hourly averages
            return $baseQuery
                ->selectRaw('
                    AVG(rx_rate) as rx_rate,
                    AVG(tx_rate) as tx_rate,
                    AVG(rx_bytes) as rx_bytes,
                    AVG(tx_bytes) as tx_bytes,
                    AVG(rx_packets) as rx_packets,
                    AVG(tx_packets) as tx_packets,
                    DATE_FORMAT(recorded_at, "%Y-%m-%d %H:00:00") as recorded_at
                ')
                ->groupByRaw('DATE_FORMAT(recorded_at, "%Y-%m-%d %H")')
                ->get()
                ->toArray();
                
        } else {
            // > 7 days: daily averages
            return $baseQuery
                ->selectRaw('
                    AVG(rx_rate) as rx_rate,
                    AVG(tx_rate) as tx_rate,
                    AVG(rx_bytes) as rx_bytes,
                    AVG(tx_bytes) as tx_bytes,
                    AVG(rx_packets) as rx_packets,
                    AVG(tx_packets) as tx_packets,
                    DATE_FORMAT(recorded_at, "%Y-%m-%d 12:00:00") as recorded_at
                ')
                ->groupByRaw('DATE_FORMAT(recorded_at, "%Y-%m-%d")')
                ->get()
                ->toArray();
        }
    }

    /**
     * Get live traffic data from Go API
     */
    private function getLiveDataFromGoApi($routerId, $interfaceName)
    {
        try {
            $response = Http::timeout(5)->get("{$this->goApiBase}/routers/{$routerId}/if/" . urlencode($interfaceName) . "/traffic");
            
            if ($response->successful()) {
                $data = $response->json();
                return [
                    'rx_rate' => $data['RxBps'] ?? 0,
                    'tx_rate' => $data['TxBps'] ?? 0,
                    'timestamp' => now()->timestamp
                ];
            }
        } catch (\Exception $e) {
            Log::warning("Failed to get live data from Go API: " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Fuzzy match interface names for compatibility
     */
    private function getFuzzyMatchHistory($routerId, $interfaceName, $hours)
    {
        // Try multiple matching strategies
        $strategies = [
            // Strategy 1: Remove spaces and suffixes (e.g., "ether3-WAN biznet" -> "ether3-WAN")
            function($name) {
                $baseName = preg_replace('/\s+\([^)]*\)$/', '', $name); // Remove (ether) suffix
                return preg_replace('/\s+\w+$/', '', $baseName); // Remove last word like "biznet"
            },
            
            // Strategy 2: Extract just the ether part (e.g., "ether3-WAN biznet" -> "ether3")
            function($name) {
                if (preg_match('/^(ether\d+)/', $name, $matches)) {
                    return $matches[1];
                }
                return null;
            },
            
            // Strategy 3: Remove everything after first dash
            function($name) {
                return explode('-', $name)[0];
            },
            
            // Strategy 4: Look for similar interfaces (e.g., ether3 -> ether1)
            function($name) {
                if (preg_match('/^ether(\d+)/', $name, $matches)) {
                    return 'ether'; // Match any ether interface
                }
                return null;
            }
        ];

        foreach ($strategies as $strategy) {
            $searchPattern = $strategy($interfaceName);
            
            if ($searchPattern) {
                \Log::info("Trying fuzzy match strategy with pattern: '{$searchPattern}' for interface: '{$interfaceName}'");
                
                $baseQuery = TrafficData::where('router_id', $routerId)
                    ->where('interface_name', 'LIKE', $searchPattern . '%')
                    ->where('recorded_at', '>=', now()->subHours($hours))
                    ->orderBy('recorded_at');
                    
                $data = $this->executeTrafficQuery($baseQuery, $hours);
                
                if (!empty($data)) {
                    \Log::info("Found " . count($data) . " records using fuzzy match pattern: '{$searchPattern}'");
                    return $data;
                }
            }
        }
        
        // Last resort: get any interface data for this router
        \Log::info("No fuzzy matches found, trying any interface for router {$routerId}");
        $baseQuery = TrafficData::where('router_id', $routerId)
            ->where('recorded_at', '>=', now()->subHours($hours))
            ->orderBy('recorded_at');
            
        return $this->executeTrafficQuery($baseQuery, $hours);
    }

    /**
     * Get current live traffic data for an interface
     */
    public function getLiveTrafficData(Request $request, $routerId, $interfaceName)
    {
        try {
            $response = Http::timeout(5)->get("{$this->goApiBase}/routers/{$routerId}/if/" . urlencode($interfaceName) . "/traffic");
            
            if (!$response->successful()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Failed to fetch live traffic data from MikroTik'
                ], 500);
            }
            
            $trafficData = $response->json();
            
            return response()->json([
                'success' => true,
                'data' => [
                    'rx_rate' => $trafficData['RxBps'] ?? 0,
                    'tx_rate' => $trafficData['TxBps'] ?? 0,
                    'rx_bytes' => $trafficData['RxBytes'] ?? 0,
                    'tx_bytes' => $trafficData['TxBytes'] ?? 0,
                    'rx_packets' => $trafficData['RxPackets'] ?? 0,
                    'tx_packets' => $trafficData['TxPackets'] ?? 0,
                    'recorded_at' => now()->toISOString(),
                    'timestamp' => now()->timestamp * 1000,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error("Live traffic data error for router {$routerId}, interface {$interfaceName}: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch live traffic data: ' . $e->getMessage()
            ], 500);
        }
    }
}
