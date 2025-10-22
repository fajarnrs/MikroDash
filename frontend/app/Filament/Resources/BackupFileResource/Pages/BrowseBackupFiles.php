<?php

namespace App\Filament\Resources\BackupFileResource\Pages;

use App\Filament\Resources\BackupFileResource;
use App\Models\StorageBackup;
use App\Services\BackupFileService;
use Filament\Resources\Pages\Page;

class BrowseBackupFiles extends Page
{
    protected static string $resource = BackupFileResource::class;
    protected static string $view = 'filament.resources.backup-file-resource.pages.browse-backup-files';
    
    protected static ?string $title = 'Browse Backup Files';
    
    public StorageBackup $storage;
    public ?string $currentPath = null;
    public array $breadcrumbs = [];
    public array $items = [];
    public array $stats = [];
    
    public function mount(StorageBackup $storage): void
    {
        $this->storage = $storage;
        $this->currentPath = request()->get('path', '');
        
        $service = app(BackupFileService::class);
        
        // Build breadcrumbs
        $this->breadcrumbs = $this->buildBreadcrumbs();
        
        // Get directory listing
        $this->items = $service->getDirectoryListing($this->storage, $this->currentPath)->map(function ($item) {
            return [
                'name' => $item->name,
                'type' => $item->type,
                'size' => $item->size,
                'modified_at' => $item->modified_at,
                'relative_path' => $item->relative_path
            ];
        })->toArray();
        
        // Get storage statistics
        $this->stats = $service->getStorageStatistics($this->storage);
    }
    
    private function buildBreadcrumbs(): array
    {
        $breadcrumbs = [
            [
                'label' => 'List Backup',
                'url' => route('filament.admin.resources.backup-files.index')
            ],
            [
                'label' => $this->storage->name,
                'url' => route('filament.admin.resources.backup-files.browse', [
                    'storage' => $this->storage->id
                ])
            ]
        ];
        
        if (!empty($this->currentPath)) {
            $pathParts = explode('/', trim($this->currentPath, '/'));
            $currentPath = '';
            
            foreach ($pathParts as $part) {
                $currentPath .= '/' . $part;
                $breadcrumbs[] = [
                    'label' => $part,
                    'url' => route('filament.admin.resources.backup-files.browse', [
                        'storage' => $this->storage->id,
                        'path' => trim($currentPath, '/')
                    ])
                ];
            }
        }
        
        return $breadcrumbs;
    }
    
    public function getTitle(): string 
    {
        return 'Browse: ' . $this->storage->name;
    }
    
    public function getHeading(): string
    {
        return 'Browse Backup Files: ' . $this->storage->name;
    }
    
    public function downloadFile(string $filePath): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $service = app(BackupFileService::class);
        return $service->downloadFile($this->storage, $filePath);
    }
    
    public function previewFile(string $filePath): array
    {
        $service = app(BackupFileService::class);
        $fullPath = $service->getStoragePath($this->storage) . '/' . ltrim($filePath, '/');
        
        if (!file_exists($fullPath)) {
            return ['error' => 'File not found'];
        }
        
        $mimeType = mime_content_type($fullPath);
        $isText = str_starts_with($mimeType, 'text/') || in_array($mimeType, [
            'application/json',
            'application/xml',
            'application/javascript'
        ]);
        
        if ($isText && filesize($fullPath) < 1024 * 1024) { // Max 1MB for preview
            return [
                'content' => file_get_contents($fullPath),
                'mime_type' => $mimeType,
                'size' => filesize($fullPath)
            ];
        }
        
        return [
            'error' => 'File cannot be previewed (too large or binary format)',
            'mime_type' => $mimeType,
            'size' => filesize($fullPath)
        ];
    }
    
    public function deleteFile(string $filePath): void
    {
        $service = app(BackupFileService::class);
        $fullPath = $service->getStoragePath($this->storage) . '/' . ltrim($filePath, '/');
        
        if (file_exists($fullPath)) {
            unlink($fullPath);
            
            // Refresh the page data
            $this->items = $service->getDirectoryListing($this->storage, $this->currentPath)->toArray();
            $this->stats = $service->getStorageStatistics($this->storage);
            
            $this->dispatch('file-deleted', [
                'message' => 'File deleted successfully'
            ]);
        }
    }
}