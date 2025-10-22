<?php
namespace App\Filament\Resources\RouterResource\Pages;
use App\Filament\Resources\RouterResource;
use Filament\Resources\Pages\Page;
use App\Models\Router;
class MonitorRouter extends Page
{
    protected static string $resource = RouterResource::class;
    protected static string $view = 'filament.resources.routers.monitor';
    public Router $router;
    public function mount($record): void { $this->router = Router::findOrFail($record); }
}
