<?php

namespace App\Services;

use App\Models\StorageBackup;
use App\Models\BackupFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;

class BackupFileService
{
    protected ?NfsMountService $nfsService = null;

    public function __construct(?NfsMountService $nfsService = null)
    {
        $this->nfsService = $nfsService;
    }

    protected function getNfsService(): NfsMountService
    {
        if ($this->nfsService === null) {
            $this->nfsService = app(NfsMountService::class);
        }
        return $this->nfsService;
    }

    /**
     * Get list of available storages with backup counts
     */
    public function getStorageList(): Collection
    {
        return StorageBackup::all()->map(function ($storage) {
            $backupCount = 0;
            $totalSize = 0;
            $lastBackup = null;

            if ($storage->is_mounted && is_dir($storage->full_mount_path)) {
                $stats = $this->getStorageStats($storage);
                $backupCount = $stats['backup_count'];
                $totalSize = $stats['total_size'];
                $lastBackup = $stats['last_backup'];
            }

            return (object) [
                'id' => $storage->id,
                'name' => $storage->name,
                'qnap_ip' => $storage->qnap_ip,
                'folder_name' => $storage->folder_name,
                'is_mounted' => $storage->is_mounted,
                'mount_path' => $storage->full_mount_path,
                'backup_count' => $backupCount,
                'total_size' => $totalSize,
                'last_backup' => $lastBackup,
                'formatted_size' => $this->formatBytes($totalSize)
            ];
        });
    }

    /**
     * Get directory listing for a storage path
     */
    public function getDirectoryListing(StorageBackup $storage, string $path = ''): Collection
    {
        if (!$storage->is_mounted) {
            throw new \Exception('Storage is not mounted');
        }

        $fullPath = $storage->full_mount_path;
        if ($path) {
            $fullPath = rtrim($fullPath, '/') . '/' . trim($path, '/');
        }

        if (!is_dir($fullPath)) {
            throw new \Exception('Directory not found: ' . $path);
        }

        $items = collect();
        
        // Add parent directory link if not at root
        if ($path) {
            $parentPath = dirname($path);
            if ($parentPath === '.') $parentPath = '';
            
            $items->push(new BackupFile([
                'name' => '..',
                'path' => $fullPath,
                'size' => 0,
                'type' => 'directory',
                'modified_at' => null,
                'storage_id' => $storage->id,
                'relative_path' => $parentPath
            ]));
        }

        try {
            $files = File::files($fullPath);
            $directories = File::directories($fullPath);
        } catch (\Exception $e) {
            throw new \Exception('Cannot read directory: ' . $e->getMessage());
        }

        // Add directories first
        foreach ($directories as $dir) {
            $dirName = basename($dir);
            $relativePath = $path ? $path . '/' . $dirName : $dirName;
            
            $items->push(new BackupFile([
                'name' => $dirName,
                'path' => $dir,
                'size' => $this->getDirectorySize($dir),
                'type' => 'directory',
                'modified_at' => Carbon::createFromTimestamp(filemtime($dir)),
                'storage_id' => $storage->id,
                'relative_path' => $relativePath
            ]));
        }

        // Add files
        foreach ($files as $file) {
            $fileName = basename($file);
            $relativePath = $path ? $path . '/' . $fileName : $fileName;
            
            $items->push(new BackupFile([
                'name' => $fileName,
                'path' => $file,
                'size' => filesize($file),
                'type' => 'file',
                'modified_at' => Carbon::createFromTimestamp(filemtime($file)),
                'storage_id' => $storage->id,
                'relative_path' => $relativePath
            ]));
        }

        return $items->sortBy(function ($item) {
            // Sort directories first, then by name
            return ($item->type === 'file' ? '1' : '0') . $item->name;
        })->values();
    }

    /**
     * Get storage statistics
     */
    public function getStorageStats(StorageBackup $storage): array
    {
        $backupCount = 0;
        $totalSize = 0;
        $lastBackup = null;

        if (!is_dir($storage->full_mount_path)) {
            return [
                'backup_count' => 0,
                'total_size' => 0,
                'last_backup' => null
            ];
        }

        try {
            // Scan all subdirectories for backup files
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($storage->full_mount_path),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $this->isBackupFile($file->getFilename())) {
                    $backupCount++;
                    $totalSize += $file->getSize();
                    
                    $fileTime = Carbon::createFromTimestamp($file->getMTime());
                    if (!$lastBackup || $fileTime->gt($lastBackup)) {
                        $lastBackup = $fileTime;
                    }
                }
            }
        } catch (\Exception $e) {
            // If we can't scan the directory, return empty stats
            return [
                'backup_count' => 0,
                'total_size' => 0,
                'last_backup' => null
            ];
        }

        return [
            'backup_count' => $backupCount,
            'total_size' => $totalSize,
            'last_backup' => $lastBackup
        ];
    }

    /**
     * Get directory size recursively
     */
    protected function getDirectorySize(string $path): int
    {
        $size = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
        } catch (\Exception $e) {
            // If we can't read the directory, return 0
            return 0;
        }

        return $size;
    }

    /**
     * Check if file is a backup file
     */
    protected function isBackupFile(string $filename): bool
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($extension, ['backup', 'rsc', 'export']);
    }

    /**
     * Format bytes to human readable size
     */
    public function formatBytes(int $bytes): string
    {
        if ($bytes === 0) return '0 B';
        
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $factor = floor(log($bytes, 1024));
        
        return round($bytes / (1024 ** $factor), 2) . ' ' . $units[$factor];
    }

    /**
     * Download a backup file
     */
    public function downloadFile(StorageBackup $storage, string $relativePath): array
    {
        if (!$storage->is_mounted) {
            throw new \Exception('Storage is not mounted');
        }

        $fullPath = rtrim($storage->full_mount_path, '/') . '/' . trim($relativePath, '/');
        
        if (!file_exists($fullPath) || !is_file($fullPath)) {
            throw new \Exception('File not found');
        }

        if (!is_readable($fullPath)) {
            throw new \Exception('File is not readable');
        }

        return [
            'path' => $fullPath,
            'name' => basename($fullPath),
            'size' => filesize($fullPath),
            'mime_type' => mime_content_type($fullPath) ?: 'application/octet-stream'
        ];
    }

    /**
     * Delete a backup file or directory
     */
    public function deleteFile(StorageBackup $storage, string $relativePath): bool
    {
        if (!$storage->is_mounted) {
            throw new \Exception('Storage is not mounted');
        }

        $fullPath = rtrim($storage->full_mount_path, '/') . '/' . trim($relativePath, '/');
        
        if (!file_exists($fullPath)) {
            throw new \Exception('File or directory not found');
        }

        if (is_dir($fullPath)) {
            return File::deleteDirectory($fullPath);
        } else {
            return File::delete($fullPath);
        }
    }

    /**
     * Get storage mount path
     */
    public function getStoragePath(StorageBackup $storage): string
    {
        return $storage->full_mount_path;
    }

    /**
     * Check if storage is mounted
     */
    public function isStorageMounted(StorageBackup $storage): bool
    {
        return $storage->is_mounted && is_dir($storage->full_mount_path);
    }

    /**
     * Get storage statistics
     */
    public function getStorageStatistics(StorageBackup $storage): array
    {
        if (!$this->isStorageMounted($storage)) {
            return [
                'total_files' => 0,
                'total_size' => 0,
                'total_directories' => 0
            ];
        }

        return $this->getStorageStats($storage);
    }
}
