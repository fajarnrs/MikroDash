<?php

namespace App\Services;

use App\Models\BackupSchedule;
use App\Models\Router;
use App\Models\StorageBackup;
use App\Support\Crypto;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class BackupExecutionService
{
    protected NfsMountService $nfsService;
    protected Crypto $crypto;
    protected string $goApiBase;

    public function __construct(NfsMountService $nfsService, Crypto $crypto)
    {
        $this->nfsService = $nfsService;
        $this->crypto = $crypto;
        $this->goApiBase = config('services.go.base');
    }

    /**
     * Execute a backup schedule
     */
    public function executeSchedule(BackupSchedule $schedule): bool
    {
        Log::info("Starting backup execution for schedule: {$schedule->name}", [
            'schedule_id' => $schedule->id
        ]);

        try {
            // Auto-cleanup orphaned router IDs from schedule before execution
            $this->cleanupOrphanedRouters($schedule);

            // Update status to running
            $schedule->update([
                'last_status' => 'running',
                'last_run_at' => Carbon::now(),
                'last_error' => null
            ]);

            // Check if storage is mounted
            $storage = $schedule->storageBackup;
            if (!$storage) {
                throw new \Exception('Storage backup configuration not found');
            }

            if (!$storage->is_mounted) {
                if (!$this->nfsService->mount($storage)) {
                    throw new \Exception('Failed to mount storage');
                }
            }

            // Get routers to backup
            $routers = Router::whereIn('id', $schedule->router_ids ?? [])->get();
            if ($routers->isEmpty()) {
                throw new \Exception('No routers found for backup');
            }

            $backupResults = [];
            $hasFailures = false;

            // Execute backup for each router
            foreach ($routers as $router) {
                try {
                    $result = $this->backupRouter($router, $storage, $schedule);
                    $backupResults[] = $result;
                    
                    if (!$result['success']) {
                        $hasFailures = true;
                    }
                } catch (\Exception $e) {
                    $hasFailures = true;
                    $backupResults[] = [
                        'success' => false,
                        'router_id' => $router->id,
                        'router_hostname' => $router->hostname,
                        'error' => $e->getMessage()
                    ];
                    
                    Log::error("Failed to backup router: {$router->hostname}", [
                        'router_id' => $router->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Update schedule status
            $finalStatus = $hasFailures ? 'failed' : 'success';
            $errorMessage = null;
            
            if ($hasFailures) {
                $failures = collect($backupResults)->where('success', false);
                $errorMessage = "Failed to backup " . $failures->count() . " router(s): " . 
                    $failures->pluck('router_hostname')->join(', ');
            }

            $schedule->update([
                'last_status' => $finalStatus,
                'last_error' => $errorMessage,
                'next_run_at' => $schedule->calculateNextRun()
            ]);

            Log::info("Backup execution completed", [
                'schedule_id' => $schedule->id,
                'status' => $finalStatus,
                'total_routers' => count($backupResults),
                'failed_routers' => collect($backupResults)->where('success', false)->count()
            ]);

            return !$hasFailures;

        } catch (\Exception $e) {
            $schedule->update([
                'last_status' => 'failed',
                'last_error' => $e->getMessage(),
                'next_run_at' => $schedule->calculateNextRun()
            ]);

            Log::error("Backup schedule execution failed", [
                'schedule_id' => $schedule->id,
                'error' => $e->getMessage()
            ]);

            return false;
        }
    }

    /**
     * Backup a single router
     */
    public function backupRouter(Router $router, StorageBackup $storage, BackupSchedule $schedule): array
    {
        Log::info("Starting backup for router: {$router->hostname}", [
            'router_id' => $router->id,
            'schedule_id' => $schedule->id
        ]);

        try {
            // Safety check: Skip router with incomplete data
            if (empty($router->host) || empty($router->username)) {
                Log::warning("Skipping router with incomplete data", [
                    'router_id' => $router->id,
                    'hostname' => $router->hostname,
                    'missing_fields' => [
                        'host' => empty($router->host),
                        'username' => empty($router->username)
                    ]
                ]);
                
                return [
                    'success' => false,
                    'skipped' => true,
                    'router_id' => $router->id,
                    'router_hostname' => $router->hostname,
                    'error' => 'Router has incomplete data (missing host or username)'
                ];
            }

            // Call Go API to run backup for specific router with scheduler info
            $schedulerFolder = $this->sanitizeSchedulerName($schedule->name);
            $response = Http::timeout(300)->post("{$this->goApiBase}/backup/router/{$router->id}", [
                'scheduler_name' => $schedulerFolder,
                'schedule_id' => $schedule->id
            ]);

            if (!$response->successful()) {
                throw new \Exception("Go API backup failed: " . $response->body());
            }

            $backupData = $response->json();
            
            // Go API returns: {"success": true, "stdout": "...", "stderr": "..."}
            if (!isset($backupData['success']) || !$backupData['success']) {
                $error = $backupData['stderr'] ?? 'Unknown error';
                throw new \Exception("Backup script failed: " . $error);
            }

            // Generate backup path with scheduler name structure: scheduler-name/date/filename
            $timestamp = Carbon::now()->format('Y-m-d');
            $lastTwoOctets = implode('.', array_slice(explode('.', $router->host), -2));
            $filename = "{$router->hostname}_{$lastTwoOctets}.backup";
            
            // New structure: /storage/scheduler-name/date/filename
            $schedulerFolder = $this->sanitizeSchedulerName($schedule->name);
            $backupPath = $storage->full_mount_path . '/' . $schedulerFolder . '/' . $timestamp . '/' . $filename;

            // Check if backup file was created by Python script
            if (file_exists($backupPath)) {
                $fileSize = filesize($backupPath);
                Log::info("Successfully backed up router: {$router->hostname}", [
                    'router_id' => $router->id,
                    'backup_file' => $filename,
                    'file_size' => $fileSize,
                    'backup_path' => $backupPath
                ]);

                return [
                    'success' => true,
                    'router_id' => $router->id,
                    'router_hostname' => $router->hostname,
                    'filename' => $filename,
                    'file_size' => $fileSize,
                    'backup_path' => $backupPath
                ];
            } else {
                throw new \Exception("Backup file not found at expected location: " . $backupPath);
            }

        } catch (\Exception $e) {
            Log::error("Failed to backup router: {$router->hostname}", [
                'router_id' => $router->id,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'router_id' => $router->id,
                'router_hostname' => $router->hostname,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Run all pending schedules
     */
    public function runPendingSchedules(): void
    {
        $now = Carbon::now();
        
        $pendingSchedules = BackupSchedule::where('is_active', true)
            ->where(function ($query) use ($now) {
                $query->whereNull('next_run_at')
                    ->orWhere('next_run_at', '<=', $now);
            })
            ->get();

        Log::info("Found {$pendingSchedules->count()} pending backup schedules");

        foreach ($pendingSchedules as $schedule) {
            $this->executeSchedule($schedule);
        }
    }

    /**
     * Test backup connectivity for a router
     */
    public function testRouterBackup(Router $router): array
    {
        try {
            // Call Go API to test backup for specific router
            $response = Http::timeout(30)->post("{$this->goApiBase}/backup/router/{$router->id}");

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'error' => "Go API test failed: " . $response->body()
                ];
            }

            $backupData = $response->json();
            
            if (!isset($backupData['success']) || !$backupData['success']) {
                return [
                    'success' => false,
                    'error' => $backupData['stderr'] ?? 'Backup test failed'
                ];
            }

            return [
                'success' => true,
                'message' => 'Router backup test successful',
                'details' => $backupData['stderr'] ?? ''
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Get backup history for a storage location with scheduler support
     */
    public function getBackupHistory(StorageBackup $storage, int $limit = 100, ?string $schedulerName = null): array
    {
        if (!$storage->is_mounted) {
            return [];
        }

        $backupPath = $storage->full_mount_path;
        if (!is_dir($backupPath)) {
            return [];
        }

        $files = [];
        
        if ($schedulerName) {
            // Get backups for specific scheduler: /storage/scheduler-name/*/*.backup
            $schedulerPath = $backupPath . '/' . $schedulerName;
            if (is_dir($schedulerPath)) {
                $files = glob($schedulerPath . '/*/*.backup');
            }
        } else {
            // Get all backups from all schedulers and date folders
            $allFiles = [];
            
            // Get from scheduler folders: /storage/scheduler-name/date/*.backup
            $schedulerDirs = glob($backupPath . '/*/');
            foreach ($schedulerDirs as $schedulerDir) {
                if (basename($schedulerDir) === '@Recycle') continue; // Skip QNAP recycle
                $schedulerFiles = glob($schedulerDir . '*/*.backup');
                $allFiles = array_merge($allFiles, $schedulerFiles);
            }
            
            // Also include old format: /storage/date/*.backup (for backward compatibility)
            $oldFormatFiles = glob($backupPath . '/*.backup');
            $allFiles = array_merge($allFiles, $oldFormatFiles);
            
            $files = $allFiles;
        }
        
        $backups = collect($files)->map(function ($file) use ($backupPath) {
            $filename = basename($file);
            $relativePath = str_replace($backupPath . '/', '', $file);
            $pathParts = explode('/', $relativePath);
            
            // Determine scheduler name and date from path
            $schedulerName = null;
            $dateFolder = null;
            
            if (count($pathParts) === 3) {
                // New format: scheduler-name/date/filename
                [$schedulerName, $dateFolder, $filename] = $pathParts;
            } elseif (count($pathParts) === 2) {
                // Old format: date/filename
                [$dateFolder, $filename] = $pathParts;
                $schedulerName = 'legacy';
            } else {
                // Direct in storage root: filename
                $schedulerName = 'manual';
                $dateFolder = 'unknown';
            }
            
            $size = filesize($file);
            $timestamp = filemtime($file);
            
            return [
                'filename' => $filename,
                'scheduler_name' => $schedulerName,
                'date_folder' => $dateFolder,
                'relative_path' => $relativePath,
                'size' => $size,
                'size_human' => $this->formatBytes($size),
                'created_at' => Carbon::createFromTimestamp($timestamp),
                'path' => $file
            ];
        })->sortByDesc('created_at')->take($limit)->values()->toArray();

        return $backups;
    }

    /**
     * Format bytes to human readable format
     */
    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, 2) . ' ' . $units[$pow];
    }

    /**
     * Auto-cleanup orphaned router IDs from backup schedule
     * Removes router IDs that no longer exist in the routers table
     * Also optionally adds new routers that are not in the schedule yet
     */
    protected function cleanupOrphanedRouters(BackupSchedule $schedule): void
    {
        // Get current router IDs in schedule
        $scheduleRouterIds = $schedule->router_ids ?? [];
        
        // Get active router IDs from database
        $activeRouterIds = Router::pluck('id')->toArray();
        
        // Find orphaned router IDs (in schedule but not in database)
        $orphanedIds = array_diff($scheduleRouterIds, $activeRouterIds);
        
        // Find missing router IDs (in database but not in schedule)
        $missingIds = array_diff($activeRouterIds, $scheduleRouterIds);
        
        $hasChanges = false;
        $updatedRouterIds = $scheduleRouterIds;
        
        // Remove orphaned IDs
        if (!empty($orphanedIds)) {
            $updatedRouterIds = array_diff($updatedRouterIds, $orphanedIds);
            $hasChanges = true;
            
            Log::info("Auto-removed orphaned routers from backup schedule", [
                'schedule_id' => $schedule->id,
                'schedule_name' => $schedule->name,
                'removed_router_ids' => $orphanedIds,
                'before_count' => count($scheduleRouterIds),
                'after_count' => count($updatedRouterIds),
                'action' => 'cleanup_orphaned_routers'
            ]);
        }
        
        // Auto-add new routers (optional - can be controlled by schedule setting)
        if (!empty($missingIds) && ($schedule->auto_add_new_routers ?? false)) {
            $updatedRouterIds = array_merge($updatedRouterIds, $missingIds);
            $hasChanges = true;
            
            Log::info("Auto-added new routers to backup schedule", [
                'schedule_id' => $schedule->id,
                'schedule_name' => $schedule->name,
                'new_router_ids' => $missingIds
            ]);
        }
        
        // Update the schedule if there are changes
        if ($hasChanges) {
            $schedule->update([
                'router_ids' => array_values(array_unique($updatedRouterIds)) // Remove duplicates and re-index
            ]);
            
            Log::info("Updated backup schedule router list", [
                'schedule_id' => $schedule->id,
                'schedule_name' => $schedule->name,
                'final_router_ids' => array_values(array_unique($updatedRouterIds))
            ]);
        }
    }

    /**
     * Sanitize scheduler name for use as folder name
     */
    protected function sanitizeSchedulerName(string $name): string
    {
        // Remove special characters and replace spaces with dashes
        $sanitized = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $name);
        $sanitized = preg_replace('/\s+/', '-', trim($sanitized));
        $sanitized = trim($sanitized, '-');
        
        // Fallback to default if empty
        return !empty($sanitized) ? $sanitized : 'default-backup';
    }
}