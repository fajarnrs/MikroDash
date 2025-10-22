<?php

namespace App\Services;

use App\Models\StorageBackup;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Log;

class NfsMountService
{
    /**
     * Mount NFS storage
     */
    public function mount(StorageBackup $storage): bool
    {
        try {
            // Create mount directory if it doesn't exist
            $mountPath = $storage->full_mount_path;
            if (!is_dir($mountPath)) {
                $result = Process::run("sudo /bin/mkdir -p {$mountPath}");
                if (!$result->successful()) {
                    Log::error("Failed to create mount directory: {$mountPath}", [
                        'output' => $result->output(),
                        'error' => $result->errorOutput()
                    ]);
                    return false;
                }
            }

            // Check if already mounted
            if ($this->isMounted($storage)) {
                Log::info("Storage already mounted: {$mountPath}");
                $storage->update(['is_mounted' => true]);
                return true;
            }

            // Mount NFS
            $nfsPath = $storage->nfs_path ?: '/share/backup';
            $mountCommand = "sudo /bin/mount -t nfs {$storage->qnap_ip}:{$nfsPath} {$mountPath}";
            
            Log::info("Mounting NFS storage", [
                'command' => $mountCommand,
                'storage_id' => $storage->id
            ]);

            $result = Process::run($mountCommand);
            
            if ($result->successful()) {
                $storage->update(['is_mounted' => true]);
                Log::info("Successfully mounted NFS storage", [
                    'storage_id' => $storage->id,
                    'mount_path' => $mountPath
                ]);
                return true;
            } else {
                Log::error("Failed to mount NFS storage", [
                    'storage_id' => $storage->id,
                    'command' => $mountCommand,
                    'output' => $result->output(),
                    'error' => $result->errorOutput()
                ]);
                return false;
            }
        } catch (\Exception $e) {
            Log::error("Exception mounting NFS storage", [
                'storage_id' => $storage->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Unmount NFS storage
     */
    public function unmount(StorageBackup $storage): bool
    {
        try {
            $mountPath = $storage->full_mount_path;

            // Check if actually mounted
            if (!$this->isMounted($storage)) {
                Log::info("Storage not mounted: {$mountPath}");
                $storage->update(['is_mounted' => false]);
                return true;
            }

            $unmountCommand = "sudo /bin/umount {$mountPath}";
            
            Log::info("Unmounting NFS storage", [
                'command' => $unmountCommand,
                'storage_id' => $storage->id
            ]);

            $result = Process::run($unmountCommand);
            
            if ($result->successful()) {
                $storage->update(['is_mounted' => false]);
                Log::info("Successfully unmounted NFS storage", [
                    'storage_id' => $storage->id,
                    'mount_path' => $mountPath
                ]);
                return true;
            } else {
                Log::error("Failed to unmount NFS storage", [
                    'storage_id' => $storage->id,
                    'command' => $unmountCommand,
                    'output' => $result->output(),
                    'error' => $result->errorOutput()
                ]);
                return false;
            }
        } catch (\Exception $e) {
            Log::error("Exception unmounting NFS storage", [
                'storage_id' => $storage->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Check if storage is mounted
     */
    public function isMounted(StorageBackup $storage): bool
    {
        $mountPath = $storage->full_mount_path;
        $result = Process::run("mount | grep '{$mountPath}'");
        return $result->successful() && !empty($result->output());
    }

    /**
     * Get mount status for all storages
     */
    public function refreshMountStatuses(): void
    {
        StorageBackup::all()->each(function (StorageBackup $storage) {
            $isMounted = $this->isMounted($storage);
            if ($storage->is_mounted !== $isMounted) {
                $storage->update(['is_mounted' => $isMounted]);
                Log::info("Updated mount status for storage", [
                    'storage_id' => $storage->id,
                    'is_mounted' => $isMounted
                ]);
            }
        });
    }

    /**
     * Test connection to QNAP
     */
    public function testConnection(StorageBackup $storage): bool
    {
        $result = Process::run("ping -c 1 -W 3 {$storage->qnap_ip}");
        Log::info("Testing connection to QNAP", [
            'storage_id' => $storage->id,
            'qnap_ip' => $storage->qnap_ip,
            'ping_result' => $result->successful(),
            'ping_output' => $result->output(),
            'ping_error' => $result->errorOutput()
        ]);
        return $result->successful();
    }

    /**
     * Test NFS share availability
     */
    public function testNfsShare(StorageBackup $storage): array
    {
        $nfsPath = $storage->nfs_path ?: '/share/backup';
        $result = Process::run("showmount -e {$storage->qnap_ip}");
        
        Log::info("Testing NFS share availability", [
            'storage_id' => $storage->id,
            'qnap_ip' => $storage->qnap_ip,
            'nfs_path' => $nfsPath,
            'showmount_result' => $result->successful(),
            'showmount_output' => $result->output(),
            'showmount_error' => $result->errorOutput()
        ]);
        
        return [
            'success' => $result->successful(),
            'output' => $result->output(),
            'error' => $result->errorOutput(),
            'shares' => $result->successful() ? explode("\n", trim($result->output())) : []
        ];
    }

    /**
     * Get available space on mounted storage
     */
    public function getAvailableSpace(StorageBackup $storage): ?array
    {
        if (!$this->isMounted($storage)) {
            return null;
        }

        $result = Process::run("df -h {$storage->full_mount_path}");
        if (!$result->successful()) {
            return null;
        }

        $output = $result->output();
        $lines = explode("\n", $output);
        if (count($lines) < 2) {
            return null;
        }

        $data = preg_split('/\s+/', $lines[1]);
        if (count($data) < 4) {
            return null;
        }

        return [
            'total' => $data[1],
            'used' => $data[2],
            'available' => $data[3],
            'usage_percent' => rtrim($data[4], '%')
        ];
    }
}