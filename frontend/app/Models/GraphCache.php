<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class GraphCache extends Model
{
    protected $table = 'graph_cache';
    
    protected $fillable = [
        'router_id',
        'interface_name',
        'interface_encoded',
        'period',
        'image_path',
        'image_type',
        'image_size',
        'captured_at',
        'router_last_seen',
        'is_latest',
        'metadata',
    ];
    
    protected $casts = [
        'captured_at' => 'datetime',
        'router_last_seen' => 'datetime',
        'is_latest' => 'boolean',
        'metadata' => 'array',
    ];
    
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
    
    /**
     * Get the full path to the cached image
     */
    public function getFullImagePathAttribute(): string
    {
        return storage_path('app/' . $this->image_path);
    }
    
    /**
     * Get the public URL for the cached image
     */
    public function getImageUrlAttribute(): string
    {
        return url('storage/' . str_replace('public/', '', $this->image_path));
    }
    
    /**
     * Get latest cached graph for router and interface
     */
    public static function getLatestGraph(int $routerId, string $interfaceName, string $period = 'hour'): ?self
    {
        return self::where('router_id', $routerId)
            ->where('interface_name', $interfaceName)
            ->where('period', $period)
            ->where('is_latest', true)
            ->orderBy('captured_at', 'desc')
            ->first();
    }
    
    /**
     * Get all latest graphs for a router (when router is down)
     */
    public static function getRouterLastGraphs(int $routerId): array
    {
        $graphs = self::where('router_id', $routerId)
            ->where('is_latest', true)
            ->orderBy('captured_at', 'desc')
            ->get()
            ->groupBy('interface_name');
            
        $result = [];
        foreach ($graphs as $interfaceName => $interfaceGraphs) {
            $result[$interfaceName] = $interfaceGraphs->keyBy('period');
        }
        
        return $result;
    }
    
    /**
     * Mark previous graphs as not latest when new graph is cached
     */
    public function markAsLatest(): void
    {
        // Mark all other graphs for this router/interface/period as not latest
        self::where('router_id', $this->router_id)
            ->where('interface_name', $this->interface_name)
            ->where('period', $this->period)
            ->where('id', '!=', $this->id)
            ->update(['is_latest' => false]);
            
        // Mark this one as latest
        $this->update(['is_latest' => true]);
    }
    
    /**
     * Delete the cached image file
     */
    public function deleteImageFile(): bool
    {
        if ($this->image_path && Storage::exists($this->image_path)) {
            return Storage::delete($this->image_path);
        }
        return true;
    }
    
    /**
     * Cleanup old cached graphs (keep only last 7 days)
     */
    public static function cleanupOldGraphs(): int
    {
        $cutoffDate = now()->subDays(7);
        
        $oldGraphs = self::where('captured_at', '<', $cutoffDate)->get();
        
        $deleted = 0;
        foreach ($oldGraphs as $graph) {
            $graph->deleteImageFile();
            $graph->delete();
            $deleted++;
        }
        
        return $deleted;
    }
    
    /**
     * Get cache statistics
     */
    public static function getCacheStats(): array
    {
        $totalGraphs = self::count();
        $totalSize = self::sum('image_size');
        $latestGraphs = self::where('is_latest', true)->count();
        $oldestGraph = self::orderBy('captured_at')->first();
        $newestGraph = self::orderBy('captured_at', 'desc')->first();
        
        return [
            'total_graphs' => $totalGraphs,
            'total_size_bytes' => $totalSize,
            'total_size_mb' => round($totalSize / 1024 / 1024, 2),
            'latest_graphs' => $latestGraphs,
            'oldest_capture' => $oldestGraph?->captured_at,
            'newest_capture' => $newestGraph?->captured_at,
        ];
    }
}
