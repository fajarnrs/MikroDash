<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class BackupSchedule extends Model
{
    protected $fillable = [
        'name',
        'router_ids',
        'storage_backup_id',
        'schedule_type',
        'schedule_time',
        'schedule_day',
        'is_active',
        'last_run_at',
        'next_run_at',
        'last_status',
        'last_error',
        'description',
    ];

    protected $casts = [
        'router_ids' => 'array',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
    ];

    /**
     * Relationship with storage backup
     */
    public function storageBackup()
    {
        return $this->belongsTo(StorageBackup::class);
    }

    /**
     * Get the routers for this schedule
     */
    public function routers()
    {
        return \App\Models\Router::whereIn('id', $this->router_ids ?? []);
    }

    /**
     * Calculate the next run time based on schedule settings
     */
    public function calculateNextRun(): Carbon
    {
        $now = Carbon::now();
        
        // Handle different time formats: H:i or H:i:s
        if (str_contains($this->schedule_time, ':')) {
            $parts = explode(':', $this->schedule_time);
            $hour = (int) $parts[0];
            $minute = (int) ($parts[1] ?? 0);
        } else {
            $hour = 0;
            $minute = 0;
        }
        
        switch ($this->schedule_type) {
            case 'daily':
                $next = $now->copy()->setTime($hour, $minute, 0);
                if ($next->lte($now)) {
                    $next->addDay();
                }
                break;
                
            case 'weekly':
                $next = $now->copy()->setTime($hour, $minute, 0);
                $next = $next->next($this->schedule_day ?: 'monday');
                if ($next->lte($now)) {
                    $next->addWeek();
                }
                break;
                
            case 'monthly':
                $next = $now->copy()->setTime($hour, $minute, 0);
                $next = $next->day($this->schedule_day ?: 1);
                if ($next->lte($now)) {
                    $next->addMonth();
                }
                break;
                
            default:
                $next = $now->copy()->addDay();
        }
        
        return $next;
    }

    /**
     * Update the next run time
     */
    public function updateNextRun(): void
    {
        $this->update(['next_run_at' => $this->calculateNextRun()]);
    }
}
