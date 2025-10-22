<?php

namespace App\Console\Commands;

use App\Jobs\CaptureGraphsJob;
use App\Models\GraphCache;
use Illuminate\Console\Command;

class CaptureGraphsCommand extends Command
{
    protected $signature = 'graphs:capture {--cleanup : Also cleanup old cached graphs}';
    protected $description = 'Capture graphs from all active routers for offline viewing';

    public function handle()
    {
        $this->info('Starting graph capture...');
        
        // Dispatch the job
        CaptureGraphsJob::dispatch();
        
        $this->info('Graph capture job dispatched.');
        
        // Cleanup old graphs if requested
        if ($this->option('cleanup')) {
            $this->info('Cleaning up old cached graphs...');
            $deletedCount = GraphCache::cleanupOldGraphs();
            $this->info("Deleted {$deletedCount} old graph cache entries.");
        }
        
        // Show cache statistics
        $stats = GraphCache::getCacheStats();
        $this->info("Cache Statistics:");
        $this->info("- Total graphs: {$stats['total_graphs']}");
        $this->info("- Latest graphs: {$stats['latest_graphs']}");
        $this->info("- Total size: {$stats['total_size_mb']} MB");
        
        return 0;
    }
}
