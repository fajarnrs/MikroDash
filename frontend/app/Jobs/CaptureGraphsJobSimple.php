<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Router;
use App\Models\GraphCache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CaptureGraphsJobSimple implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $router;
    protected $timeout = 300; // 5 minutes

    public function __construct(Router $router)
    {
        $this->router = $router;
    }

    public function handle(): void
    {
        // Skip if router is down
        if (!$this->router->isUp()) {
            return;
        }

        try {
            // Get interfaces from router
            $interfaces = $this->getInterfaces();
            
            foreach ($interfaces as $interface) {
                $this->captureGraphForInterface($interface);
            }
        } catch (\Exception $e) {
            logger()->error("Graph capture failed for router {$this->router->host}", [
                'error' => $e->getMessage()
            ]);
        }
    }

    private function getInterfaces(): array
    {
        try {
            // Use our existing MikroTikProxyController logic
            $url = "http://{$this->router->host}/graphs/";
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36');
            
            $html = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200 || !$html) {
                return [];
            }
            
            // Parse interfaces from HTML - look for iface links
            preg_match_all('/href=\'\/graphs\/iface\/([^\/\']+)/i', $html, $matches);
            
            $interfaces = [];
            if (!empty($matches[1])) {
                foreach ($matches[1] as $encodedName) {
                    $decodedName = urldecode($encodedName);
                    $cleanName = str_replace(['<', '>', '/'], '', $decodedName);
                    
                    $interfaces[] = [
                        'name' => $cleanName,
                        'encoded_name' => $encodedName,
                        'display_name' => $decodedName
                    ];
                }
            }
            
            // Remove duplicates
            $interfaces = array_unique($interfaces, SORT_REGULAR);
            
            return $interfaces;
            
        } catch (\Exception $e) {
            logger()->error("Failed to get interfaces from {$this->router->host}", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    private function captureGraphForInterface(array $interface): void
    {
        $interfaceName = $interface['name'];
        $interfaceEncoded = $interface['encoded_name'] ?? $interfaceName;
        
        // Get graph HTML untuk parse image sources
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $graphPageUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // Follow redirects
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (X11; Linux x86_64)');
        
        try {
            $html = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200 || !$html) {
                throw new \Exception("Failed to access graph page: HTTP {$httpCode}");
            }
            
            // Look for daily.gif (hourly graph) which is most useful
            if (preg_match('/daily\.gif/', $html)) {
                $imageUrl = "http://{$this->router->host}/graphs/iface/{$interfaceEncoded}/daily.gif";
                $this->captureImageFromUrl($imageUrl, $interfaceName, $interfaceEncoded, 'hour', 'gif');
            }
            
            // Also capture weekly.gif for weekly view
            if (preg_match('/weekly\.gif/', $html)) {
                $imageUrl = "http://{$this->router->host}/graphs/iface/{$interfaceEncoded}/weekly.gif";
                $this->captureImageFromUrl($imageUrl, $interfaceName, $interfaceEncoded, 'week', 'gif');
            }
            
        } catch (\Exception $e) {
            logger()->error("Failed to capture graph for {$this->router->host} - {$interfaceName}", [
                'error' => $e->getMessage(),
                'url' => $graphPageUrl
            ]);
        }
    }
    
    private function captureImageFromUrl(string $imageUrl, string $interfaceName, string $interfaceEncoded, string $period, string $imageType): void
    {
        try {
            // Download image
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $imageUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36');
            
            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            
            if ($httpCode === 200 && $imageData && strlen($imageData) > 1000 && strpos($contentType, 'image') !== false) {
                // Generate unique filename
                $filename = Str::slug($this->router->hostname . '_' . $interfaceName) . '_' . $period . '_' . now()->format('Y-m-d_H-i-s') . '.' . $imageType;
                $path = "graph_cache/{$filename}";
                $fullPath = storage_path("app/public/{$path}");
                
                // Ensure directory exists
                $dir = dirname($fullPath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                
                // Save image file
                file_put_contents($fullPath, $imageData);
                
                // Verify image was saved and has content
                if (file_exists($fullPath) && filesize($fullPath) > 1000) {
                    // Update existing record or create new
                    GraphCache::updateOrCreate(
                        [
                            'router_id' => $this->router->id,
                            'interface_name' => $interfaceName,
                            'period' => $period
                        ],
                        [
                            'interface_encoded' => $interfaceEncoded,
                            'image_path' => $path,
                            'image_type' => $imageType,
                            'image_size' => filesize($fullPath),
                            'captured_at' => now(),
                            'router_last_seen' => now(),
                            'is_latest' => true
                        ]
                    );
                    
                    logger()->info("Graph captured for {$this->router->hostname} - {$interfaceName} ({$period})", [
                        'file_size' => filesize($fullPath),
                        'image_url' => $imageUrl
                    ]);
                } else {
                    // Remove invalid file
                    if (file_exists($fullPath)) {
                        unlink($fullPath);
                    }
                    throw new \Exception('Invalid image data saved');
                }
            } else {
                throw new \Exception("HTTP {$httpCode} - Failed to download image or invalid content type: {$contentType}");
            }
            
        } catch (\Exception $e) {
            logger()->error("Failed to capture image from {$imageUrl}", [
                'error' => $e->getMessage()
            ]);
        }
    }
}