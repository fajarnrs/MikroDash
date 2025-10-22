<?php

namespace App\Jobs;

use App\Models\Router;
use App\Models\GraphCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Spatie\Browsershot\Browsershot;
use Carbon\Carbon;

class CaptureGraphsJob implements ShouldQueue
{
    use Queueable;

    protected $timeout = 300; // 5 minutes timeout
    protected $periods = ['hour', 'day', 'week'];

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        $routers = Router::where('status', 'UP')->get();
        
        foreach ($routers as $router) {
            try {
                $this->captureRouterGraphs($router);
            } catch (\Exception $e) {
                Log::warning("Failed to capture graphs for router {$router->id}: " . $e->getMessage());
            }
        }
    }

    protected function captureRouterGraphs(Router $router): void
    {
        try {
            // Get interfaces from MikroTik graphs page
            $response = Http::timeout(30)->get("http://{$router->host}/graphs/");
            
            if (!$response->successful()) {
                Log::warning("Failed to access graphs page for router {$router->id}");
                return;
            }
            
            $html = $response->body();
            
            // Parse interface links from HTML
            preg_match_all('/href=\'\/graphs\/iface\/([^\']+)\'>([^<]+)</', $html, $matches);
            
            if (empty($matches[1]) || empty($matches[2])) {
                Log::warning("No interfaces found for router {$router->id}");
                return;
            }
            
            // Limit to first 5 interfaces to avoid too many captures
            $maxInterfaces = 5;
            $interfaceCount = min(count($matches[1]), $maxInterfaces);
            
            for ($i = 0; $i < $interfaceCount; $i++) {
                $encodedName = $matches[1][$i];
                $displayName = html_entity_decode($matches[2][$i]);
                $cleanName = trim($displayName, '<>');
                
                try {
                    $this->captureInterfaceGraphs($router, $cleanName, $encodedName);
                } catch (\Exception $e) {
                    Log::warning("Failed to capture graphs for interface {$cleanName} on router {$router->id}: " . $e->getMessage());
                }
            }
            
        } catch (\Exception $e) {
            Log::error("Failed to process router {$router->id}: " . $e->getMessage());
        }
    }

    protected function captureInterfaceGraphs(Router $router, string $interfaceName, string $encodedName): void
    {
        foreach ($this->periods as $period) {
            try {
                $this->captureGraph($router, $interfaceName, $encodedName, $period);
            } catch (\Exception $e) {
                Log::warning("Failed to capture {$period} graph for interface {$interfaceName} on router {$router->id}: " . $e->getMessage());
            }
        }
    }

    protected function captureGraph(Router $router, string $interfaceName, string $encodedName, string $period): void
    {
        $graphUrl = "http://{$router->host}/graphs/iface/{$encodedName}/?period={$period}";
        
        // Create filename for cached image
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "graph_cache/{$router->id}_{$interfaceName}_{$period}_{$timestamp}.png";
        $filepath = storage_path("app/public/{$filename}");
        
        // Ensure directory exists
        $directory = dirname($filepath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        
        try {
            // Use Browsershot to capture screenshot
            // Configure for headless operation
            Browsershot::url($graphUrl)
                ->setChromePath('/snap/bin/chromium') // Path to snap chromium
                ->noSandbox() // Required for headless operation
                ->dismissDialogs()
                ->hideBackground()
                ->waitUntilNetworkIdle()
                ->timeout(60)
                ->windowSize(1200, 800)
                ->setDelay(3000) // Wait 3 seconds for graph to load
                ->save($filepath);
            
            if (!file_exists($filepath)) {
                throw new \Exception("Screenshot file was not created");
            }
            
            $fileSize = filesize($filepath);
            
            // Mark previous graphs as not latest
            GraphCache::where('router_id', $router->id)
                ->where('interface_name', $interfaceName)
                ->where('period', $period)
                ->update(['is_latest' => false]);
            
            // Save to database
            $graphCache = GraphCache::create([
                'router_id' => $router->id,
                'interface_name' => $interfaceName,
                'interface_encoded' => $encodedName,
                'period' => $period,
                'image_path' => "public/{$filename}",
                'image_type' => 'png',
                'image_size' => $fileSize,
                'captured_at' => now(),
                'router_last_seen' => now(),
                'is_latest' => true,
                'metadata' => [
                    'graph_url' => $graphUrl,
                    'window_size' => '1200x800',
                    'capture_method' => 'browsershot'
                ]
            ]);
            
            Log::info("Successfully captured {$period} graph for interface {$interfaceName} on router {$router->hostname} (Size: {$fileSize} bytes)");
            
        } catch (\Exception $e) {
            // Clean up file if exists but capture failed
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            throw $e;
        }
    }
}
