<?php

namespace App\Console\Commands;

use App\Models\BackupSchedule;
use App\Models\Router;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CleanupBackupSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:cleanup-schedules {--add-new : Also add new routers to schedules}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up backup schedules by removing deleted routers and optionally adding new ones';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting backup schedule cleanup...');
        
        $schedules = BackupSchedule::all();
        
        if ($schedules->isEmpty()) {
            $this->warn('No backup schedules found.');
            return;
        }
        
        $totalOrphaned = 0;
        $totalAdded = 0;
        
        foreach ($schedules as $schedule) {
            $this->info("Processing schedule: {$schedule->name}");
            
            // Get current router IDs in schedule
            $scheduleRouterIds = $schedule->router_ids ?? [];
            $originalCount = count($scheduleRouterIds);
            
            // Get active router IDs from database
            $activeRouterIds = Router::pluck('id')->toArray();
            
            // Find orphaned router IDs (in schedule but not in database)
            $orphanedIds = array_diff($scheduleRouterIds, $activeRouterIds);
            
            // Find missing router IDs (in database but not in schedule)
            $missingIds = array_diff($activeRouterIds, $scheduleRouterIds);
            
            $updatedRouterIds = $scheduleRouterIds;
            $hasChanges = false;
            
            // Remove orphaned IDs
            if (!empty($orphanedIds)) {
                $updatedRouterIds = array_diff($updatedRouterIds, $orphanedIds);
                $hasChanges = true;
                $totalOrphaned += count($orphanedIds);
                
                $this->warn("  Removed orphaned router IDs: " . implode(', ', $orphanedIds));
            }
            
            // Add new routers if requested
            if ($this->option('add-new') && !empty($missingIds)) {
                $updatedRouterIds = array_merge($updatedRouterIds, $missingIds);
                $hasChanges = true;
                $totalAdded += count($missingIds);
                
                $this->info("  Added new router IDs: " . implode(', ', $missingIds));
            }
            
            // Update the schedule if there are changes
            if ($hasChanges) {
                $schedule->update([
                    'router_ids' => array_values(array_unique($updatedRouterIds))
                ]);
                
                $newCount = count(array_unique($updatedRouterIds));
                $this->info("  Updated: {$originalCount} → {$newCount} routers");
            } else {
                $this->info("  No changes needed");
            }
        }
        
        $this->info("\nCleanup completed:");
        $this->info("- Schedules processed: " . $schedules->count());
        $this->info("- Orphaned routers removed: {$totalOrphaned}");
        
        if ($this->option('add-new')) {
            $this->info("- New routers added: {$totalAdded}");
        } else {
            $this->info("- New routers available to add: " . count(array_diff(Router::pluck('id')->toArray(), BackupSchedule::first()->router_ids ?? [])));
            $this->info("  (Use --add-new flag to add them automatically)");
        }
        
        return 0;
    }
}
