<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class ClockWidget extends Widget
{
    protected static string $view = 'filament.widgets.clock-widget';
    
    protected static ?int $sort = 2;
    
    protected int | string | array $columnSpan = 1;
    
    protected static bool $isLazy = false;
    
    // Auto-refresh every second for real-time clock
    protected static ?string $pollingInterval = '1s';
    
    public function getCurrentTime(): array
    {
        $now = now();
        
        return [
            'time' => $now->format('H:i:s'),
            'date' => $now->format('D, M d, Y'),
            'timezone' => 'WIB',
            'timestamp' => $now->timestamp,
        ];
    }
}