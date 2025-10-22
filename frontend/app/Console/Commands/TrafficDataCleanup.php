<?php

namespace App\Console\Commands;

use App\Models\TrafficData;
use Illuminate\Console\Command;

class TrafficDataCleanup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'traffic:cleanup {--days=33 : Number of days to keep (default: 33 days = 1 month + 3 days)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up old traffic data (keeps 1 month + 3 days by default)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $days = $this->option('days');
        
        $this->info("🧹 Cleaning up traffic data older than {$days} days...");
        
        $cutoffDate = now()->subDays($days);
        
        $deletedCount = TrafficData::where('recorded_at', '<', $cutoffDate)->delete();
        
        $this->info("✅ Deleted {$deletedCount} old traffic records (older than {$cutoffDate->format('Y-m-d H:i:s')})");
        
        // Show current data statistics
        $this->showDataStatistics();
    }
    
    private function showDataStatistics()
    {
        $this->newLine();
        $this->info("📊 Current traffic data statistics:");
        
        $totalRecords = TrafficData::count();
        $this->line("Total records: " . number_format($totalRecords));
        
        $oldestRecord = TrafficData::orderBy('recorded_at')->first();
        $newestRecord = TrafficData::orderBy('recorded_at', 'desc')->first();
        
        if ($oldestRecord && $newestRecord) {
            $this->line("Date range: {$oldestRecord->recorded_at->format('Y-m-d')} to {$newestRecord->recorded_at->format('Y-m-d')}");
            $this->line("Data retention: " . $oldestRecord->recorded_at->diffInDays(now()) . " days");
        }
        
        $routerCounts = TrafficData::selectRaw('router_id, COUNT(*) as count')
            ->groupBy('router_id')
            ->with('router:id,hostname')
            ->get();
            
        $this->line("Records per router:");
        foreach ($routerCounts as $routerCount) {
            $hostname = $routerCount->router->hostname ?? "Router {$routerCount->router_id}";
            $this->line("  - {$hostname}: " . number_format($routerCount->count) . " records");
        }
    }
}
