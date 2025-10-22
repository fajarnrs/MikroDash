<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrafficData extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'router_id',
        'interface_name',
        'rx_bytes',
        'tx_bytes',
        'rx_packets',
        'tx_packets',
        'rx_rate',
        'tx_rate',
        'recorded_at',
    ];
    
    protected $casts = [
        'recorded_at' => 'datetime',
        'rx_bytes' => 'integer',
        'tx_bytes' => 'integer',
        'rx_packets' => 'integer',
        'tx_packets' => 'integer',
        'rx_rate' => 'integer',
        'tx_rate' => 'integer',
    ];
    
    public function router()
    {
        return $this->belongsTo(Router::class);
    }
    
    /**
     * Get traffic data for specific router and interface within time range
     */
    public static function getTrafficHistory($routerId, $interfaceName, $hours = 24)
    {
        return self::where('router_id', $routerId)
            ->where('interface_name', $interfaceName)
            ->where('recorded_at', '>=', now()->subHours($hours))
            ->orderBy('recorded_at')
            ->get();
    }
    
    /**
     * Get latest traffic data for interface
     */
    public static function getLatestForInterface($routerId, $interfaceName)
    {
        return self::where('router_id', $routerId)
            ->where('interface_name', $interfaceName)
            ->latest('recorded_at')
            ->first();
    }
    
    /**
     * Clean old data older than specified days
     */
    public static function cleanOldData($days = 30)
    {
        return self::where('recorded_at', '<', now()->subDays($days))->delete();
    }
    
    /**
     * Format bytes to human readable format
     */
    public function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
    
    /**
     * Format rate to human readable format (bps to Kbps, Mbps, etc.)
     */
    public function formatRate($bps, $precision = 2)
    {
        $units = ['bps', 'Kbps', 'Mbps', 'Gbps'];
        
        for ($i = 0; $bps > 1000 && $i < count($units) - 1; $i++) {
            $bps /= 1000;
        }
        
        return round($bps, $precision) . ' ' . $units[$i];
    }
}