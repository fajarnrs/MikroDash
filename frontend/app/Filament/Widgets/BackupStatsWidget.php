<?php

namespace App\Filament\Widgets;

use App\Models\BackupSchedule;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BackupStatsWidget extends BaseWidget
{
    protected function getStats(): array
    {
        // Get backup schedule statistics
        $totalSchedules = BackupSchedule::where('is_active', true)->count();
        $totalAllSchedules = BackupSchedule::count();
        
        // Get last successful backup
        $lastBackup = BackupSchedule::where('last_status', 'success')
            ->whereNotNull('last_run_at')
            ->orderBy('last_run_at', 'desc')
            ->first();
            
        $lastBackupText = $lastBackup 
            ? $lastBackup->last_run_at->diffForHumans()
            : 'Never';
        
        // Get next backup due
        $nextBackup = BackupSchedule::where('is_active', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '>', now())
            ->orderBy('next_run_at', 'asc')
            ->first();
            
        $nextBackupText = $nextBackup 
            ? $nextBackup->next_run_at->diffForHumans()
            : 'No scheduled';

        return [
            Stat::make('Active Schedules', $totalSchedules)
                ->description("of {$totalAllSchedules} total schedules")
                ->descriptionIcon('heroicon-m-calendar')
                ->color('primary'),
                
            Stat::make('Last Backup', $lastBackupText)
                ->description('Most recent successful backup')
                ->descriptionIcon('heroicon-m-arrow-down-tray')
                ->color($lastBackup && $lastBackup->last_run_at->gt(Carbon::now()->subHours(24)) ? 'success' : 'warning'),
                
            Stat::make('Next Backup', $nextBackupText)
                ->description('Upcoming scheduled backup')
                ->descriptionIcon('heroicon-m-clock')
                ->color($nextBackup && $nextBackup->next_run_at->lt(Carbon::now()->addHours(6)) ? 'info' : 'gray'),
        ];
    }
    
    protected function getColumns(): int
    {
        return 3;
    }
    
    protected static ?int $sort = 3;
    
    protected static bool $isLazy = false;
    
    // Auto-refresh every 60 seconds for backup status
    protected static ?string $pollingInterval = '60s';
}