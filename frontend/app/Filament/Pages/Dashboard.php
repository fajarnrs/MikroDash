<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BackupStatsWidget;
use App\Filament\Widgets\ClockWidget;
use App\Filament\Widgets\RouterStatsWidget;
use App\Filament\Widgets\TrafficMonitorWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';
    
    // Use default Filament dashboard view
    // protected static string $view = 'filament.pages.dashboard-new';
    
    public function getWidgets(): array
    {
        return [
            RouterStatsWidget::class,
            ClockWidget::class,
            BackupStatsWidget::class,
            TrafficMonitorWidget::class,
        ];
    }
    
    public function getColumns(): int | string | array
    {
        return [
            'md' => 3,
            'xl' => 3,
        ];
    }
    
    public function getTitle(): string
    {
        return 'Dashboard';
    }
    
    public function getHeading(): string
    {
        return 'MikroDash Dashboard';
    }
    
    public function getSubheading(): string
    {
        return 'Monitor your MikroTik routers and backup schedules';
    }
}