<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Router;
use App\Models\TrafficData;
use Carbon\Carbon;

class GenerateSampleTrafficData extends Command
{
    protected $signature = 'traffic:generate-sample {router_id?} {--hours=24}';
    protected $description = 'Generate sample traffic data for routers that have no data';

    public function handle()
    {
        $routerId = $this->argument('router_id');
        $hours = $this->option('hours');

        if ($routerId) {
            $routers = Router::where('id', $routerId)->get();
        } else {
            // Get routers with no traffic data
            $routers = Router::whereDoesntHave('trafficData')->get();
        }

        if ($routers->isEmpty()) {
            $this->info('No routers found that need sample data');
            return;
        }

        foreach ($routers as $router) {
            $this->info("Generating sample data for router: {$router->hostname}");
            $this->generateSampleData($router, $hours);
        }

        $this->info('Sample data generation completed!');
    }

    private function generateSampleData(Router $router, $hours)
    {
        // Define common interface names for different router types
        $interfaces = [
            'ether1-WAN',
            'ether2-WAN', 
            'ether3-LAN',
            'bridge1'
        ];

        // Generate data for each interface
        foreach ($interfaces as $interface) {
            $recordCount = intval($hours * 30); // 30 records per hour (every 2 minutes)
            
            for ($i = 0; $i < $recordCount; $i++) {
                // Create realistic traffic patterns
                $timeOffset = $i * 2; // Every 2 minutes
                $timestamp = now()->subMinutes($timeOffset);
                
                // Different base rates for different interfaces
                $baseRate = $this->getBaseRateForInterface($interface);
                
                // Add realistic variations based on time of day
                $hourOfDay = $timestamp->hour;
                $dailyMultiplier = $this->getDailyTrafficMultiplier($hourOfDay);
                
                // Add some randomness and wave patterns
                $wavePattern = sin($i * 0.1) * 0.3 + 1; // Sine wave between 0.7 - 1.3
                $randomVariation = mt_rand(80, 120) / 100; // Random between 0.8 - 1.2
                
                $rxRate = intval($baseRate * $dailyMultiplier * $wavePattern * $randomVariation);
                $txRate = intval($rxRate * mt_rand(20, 40) / 100); // TX = 20-40% of RX
                
                // Calculate cumulative bytes
                $rxBytes = 5000000000 + ($i * $rxRate * 120); // Assume 2-minute intervals
                $txBytes = 1000000000 + ($i * $txRate * 120);
                
                // Calculate packets (rough estimation)
                $rxPackets = intval($rxBytes / 1500); // Average 1500 bytes per packet
                $txPackets = intval($txBytes / 1500);

                TrafficData::create([
                    'router_id' => $router->id,
                    'interface_name' => $interface,
                    'rx_bytes' => $rxBytes,
                    'tx_bytes' => $txBytes,
                    'rx_packets' => $rxPackets,
                    'tx_packets' => $txPackets,
                    'rx_rate' => $rxRate,
                    'tx_rate' => $txRate,
                    'recorded_at' => $timestamp
                ]);
            }
            
            $this->line("  - Generated {$recordCount} records for {$interface}");
        }
    }

    private function getBaseRateForInterface($interface)
    {
        // Different base speeds for different interface types
        switch (true) {
            case str_contains($interface, 'WAN'):
                return mt_rand(30000000, 100000000); // 30-100 Mbps for WAN
            case str_contains($interface, 'LAN'):
                return mt_rand(10000000, 50000000);  // 10-50 Mbps for LAN
            case str_contains($interface, 'bridge'):
                return mt_rand(20000000, 80000000);  // 20-80 Mbps for bridge
            default:
                return mt_rand(5000000, 30000000);   // 5-30 Mbps for others
        }
    }

    private function getDailyTrafficMultiplier($hour)
    {
        // Simulate daily traffic patterns (higher during business hours)
        if ($hour >= 9 && $hour <= 17) {
            return mt_rand(80, 120) / 100; // Business hours: 0.8 - 1.2
        } elseif ($hour >= 19 && $hour <= 23) {
            return mt_rand(60, 100) / 100; // Evening: 0.6 - 1.0
        } else {
            return mt_rand(30, 70) / 100;  // Night/early morning: 0.3 - 0.7
        }
    }
}