<?php

namespace App\Filament\Resources\StorageBackupResource\Pages;

use App\Filament\Resources\StorageBackupResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditStorageBackup extends EditRecord
{
    protected static string $resource = StorageBackupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
