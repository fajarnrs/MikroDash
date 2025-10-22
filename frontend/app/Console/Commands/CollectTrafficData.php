<?php

namespace App\Console\Commands;

use App\Jobs\CollectTrafficDataJob;
use Illuminate\Console\Command;

class CollectTrafficData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'traffic:collect';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Collect traffic data from all active routers';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting traffic data collection...');
        
        // Dispatch the job
        CollectTrafficDataJob::dispatch();
        
        $this->info('Traffic data collection job dispatched successfully.');
        
        return Command::SUCCESS;
    }
}
