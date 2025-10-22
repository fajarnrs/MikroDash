<?php

namespace App\Console\Commands;

use App\Jobs\CollectTrafficDataJob;
use App\Models\TrafficHistory;
use Illuminate\Console\Command;

class CollectTrafficDataCommand extends Command
{
    protected $signature = 'traffic:collect {--cleanup : Also cleanup old data}';
    protected $description = 'Collect traffic data from all active routers';

    public function handle()
    {
        $this->info('Starting traffic data collection...');
        
        // Dispatch the job
        CollectTrafficDataJob::dispatch();
        
        $this->info('Traffic data collection job dispatched.');
        
        // Cleanup old data if requested
        if ($this->option('cleanup')) {
            $this->info('Cleaning up old traffic data...');
            $deletedCount = TrafficHistory::cleanupOldData();
            $this->info("Deleted {$deletedCount} old traffic records.");
        }
        
        return 0;
    }
}
