<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupFile extends Model
{
    // This is a virtual model for representing backup files in the file system
    // Not stored in database, used only for Filament resource display
    
    protected $fillable = [
        'name',
        'path',
        'size',
        'type',
        'modified_at',
        'storage_id',
        'relative_path'
    ];

    protected $casts = [
        'modified_at' => 'datetime',
        'size' => 'integer'
    ];

    public $timestamps = false;
    
    /**
     * Get the storage backup this file belongs to
     */
    public function storageBackup()
    {
        return $this->belongsTo(StorageBackup::class, 'storage_id');
    }

    /**
     * Format file size for display
     */
    public function getFormattedSizeAttribute(): string
    {
        if (!$this->size) return '-';
        
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = $this->size;
        
        for ($i = 0; $bytes >= 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, 2) . ' ' . $units[$i];
    }

    /**
     * Get file extension
     */
    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }

    /**
     * Check if this is a directory
     */
    public function getIsDirectoryAttribute(): bool
    {
        return $this->type === 'directory';
    }

    /**
     * Check if this is a backup file
     */
    public function getIsBackupFileAttribute(): bool
    {
        if ($this->type !== 'file') return false;
        return in_array($this->extension, ['backup', 'rsc', 'export']);
    }

    /**
     * Get download URL for the file
     */
    public function getDownloadUrlAttribute(): string
    {
        if ($this->is_directory) return '';
        
        return route('backup.download', [
            'storage' => $this->storage_id,
            'path' => base64_encode($this->relative_path)
        ]);
    }
}
