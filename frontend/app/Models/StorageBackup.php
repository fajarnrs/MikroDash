<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorageBackup extends Model
{
    protected $fillable = [
        'name',
        'qnap_ip',
        'folder_name',
        'mount_path',
        'nfs_path',
        'is_active',
        'is_mounted',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_mounted' => 'boolean',
    ];

    /**
     * Get the full mount path where this storage will be mounted
     */
    public function getFullMountPathAttribute(): string
    {
        return rtrim($this->mount_path, '/') . '/' . $this->folder_name;
    }

    /**
     * Get the NFS mount command
     */
    public function getNfsMountCommandAttribute(): string
    {
        $nfsPath = $this->nfs_path ?: '/share/backup';
        return "mount -t nfs {$this->qnap_ip}:{$nfsPath} {$this->full_mount_path}";
    }

    /**
     * Relationship with backup schedules
     */
    public function backupSchedules()
    {
        return $this->hasMany(BackupSchedule::class, 'storage_backup_id');
    }
}
