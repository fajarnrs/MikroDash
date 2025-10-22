<?php

namespace App\Console\Commands;

use App\Services\BackupExecutionService;
use App\Services\NfsMountService;
use Illuminate\Console\Command;

class RunBackupScheduler extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:run-scheduler';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run pending backup schedules';

    /**
     * Execute the console command.
     */
    public function handle(BackupExecutionService $backupService, NfsMountService $nfsService): int
    {
        $this->info('Starting backup scheduler...');

        // Refresh mount statuses first
        $nfsService->refreshMountStatuses();
        $this->info('Refreshed NFS mount statuses');

        // Run pending schedules
        $backupService->runPendingSchedules();
        $this->info('Backup scheduler completed');

        return Command::SUCCESS;
    }
}
