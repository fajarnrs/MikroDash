<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class TrafficHistory extends Model
{
    protected $table = 'traffic_history';
    
    protected $fillable = [
        'router_id',
        'interface_name',
        'rx_bytes_per_second',
        'tx_bytes_per_second',
        'rx_packets_per_second',
        'tx_packets_per_second',
        'recorded_at',
    ];
    
    protected $casts = [
        'recorded_at' => 'datetime',
        'rx_bytes_per_second' => 'integer',
        'tx_bytes_per_second' => 'integer',
        'rx_packets_per_second' => 'integer',
        'tx_packets_per_second' => 'integer',
    ];
    
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
    
    /**
     * Get traffic data for specific router and interface within time range
     */
    public static function getTrafficData(int $routerId, string $interfaceName, string $timeRange): array
    {
        $endTime = now();
        $startTime = match($timeRange) {
            '5min' => $endTime->copy()->subMinutes(5),
            '30min' => $endTime->copy()->subMinutes(30),
            '2hour' => $endTime->copy()->subHours(2),
            '6hour' => $endTime->copy()->subHours(6),
            '24hour' => $endTime->copy()->subHours(24),
            '7day' => $endTime->copy()->subDays(7),
            default => $endTime->copy()->subMinutes(30),
        };
        
        $data = self::where('router_id', $routerId)
            ->where('interface_name', $interfaceName)
            ->whereBetween('recorded_at', [$startTime, $endTime])
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'rx_bytes_per_second', 'tx_bytes_per_second']);
            
        return $data->map(function ($item) {
            return [
                'time' => $item->recorded_at->format('H:i:s'),
                'timestamp' => $item->recorded_at->timestamp * 1000, // JavaScript timestamp
                'rx' => $item->rx_bytes_per_second,
                'tx' => $item->tx_bytes_per_second,
            ];
        })->toArray();
    }
    
    /**
     * Cleanup old traffic data (older than 1 month)
     */
    public static function cleanupOldData(): int
    {
        $cutoffDate = now()->subMonth();
        return self::where('recorded_at', '<', $cutoffDate)->delete();
    }
}
