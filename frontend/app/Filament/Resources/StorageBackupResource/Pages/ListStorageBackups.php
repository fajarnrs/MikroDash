<?php

namespace App\Filament\Resources\StorageBackupResource\Pages;

use App\Filament\Resources\StorageBackupResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListStorageBackups extends ListRecords
{
    protected static string $resource = StorageBackupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
