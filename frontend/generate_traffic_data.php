<?php

require_once 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\TrafficData;
use Carbon\Carbon;

// Hapus data lama untuk router 4
echo "Deleting old data...\n";
TrafficData::where('router_id', 4)->delete();

// Interface dari Go API dengan nama lengkap
$interfaces = [
    'ether1-WAN fat 11D',
    'ether2-WAN Biznet', 
    'ether3-LAN blkp sph',
    'bridge1',
    'bridgeVLAN'
];

$routerId = 4;
$startTime = Carbon::now()->subHours(24);

foreach ($interfaces as $interface) {
    echo "Generating data for $interface...\n";
    
    for ($i = 0; $i < 289; $i++) {
        $recordTime = $startTime->copy()->addMinutes($i * 5);
        
        TrafficData::create([
            'router_id' => $routerId,
            'interface_name' => $interface,
            'rx_bytes' => rand(1000000000, 9999999999),
            'tx_bytes' => rand(500000000, 4999999999),
            'rx_packets' => rand(1000000, 9999999),
            'tx_packets' => rand(500000, 4999999),
            'rx_rate' => rand(1000000, 5000000),
            'tx_rate' => rand(500000, 2000000),
            'recorded_at' => $recordTime,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now()
        ]);
    }
}

echo "Sample data generated successfully!\n";
echo "Total records created: " . TrafficData::where('router_id', 4)->count() . "\n";