<?php

namespace App\Filament\Widgets;

use App\Models\Router;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RouterStatsWidget extends BaseWidget
{
    protected function getStats(): array
    {
        // Get all routers
        $totalRouters = Router::count();
        
        // Calculate UP/DOWN status based on last_ping_at
        // Consider router DOWN if last ping was more than 10 minutes ago
        $cutoffTime = Carbon::now()->subMinutes(10);
        
        $upRouters = Router::where('last_ping_at', '>=', $cutoffTime)->count();
        $downRouters = $totalRouters - $upRouters;
        
        return [
            Stat::make('Total Routers', $totalRouters)
                ->description('Total routers configured')
                ->descriptionIcon('heroicon-m-server')
                ->color('primary'),
                
            Stat::make('UP', $upRouters)
                ->description('Routers online')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success')
                ->extraAttributes([
                    'class' => 'cursor-pointer',
                ]),
                
            Stat::make('DOWN', $downRouters)
                ->description('Routers offline')
                ->descriptionIcon('heroicon-m-x-circle')
                ->color($downRouters > 0 ? 'danger' : 'gray')
                ->extraAttributes([
                    'class' => 'cursor-pointer',
                ]),
        ];
    }
    
    protected function getColumns(): int
    {
        return 3;
    }
    
    protected static ?int $sort = 1;
    
    protected static bool $isLazy = false;
    
    // Auto-refresh every 30 seconds
    protected static ?string $pollingInterval = '30s';
}