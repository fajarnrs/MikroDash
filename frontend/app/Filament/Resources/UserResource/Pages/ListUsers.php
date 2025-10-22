<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('create')
                ->label('Create User')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->url(static::getResource()::getUrl('create'))
                ->visible(fn () => auth()->user()?->isAdmin()),
        ];
    }
}
