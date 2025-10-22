<?php

namespace App\Filament\Resources\BackupFileResource\Pages;

use App\Filament\Resources\BackupFileResource;
use Filament\Resources\Pages\ListRecords;

class ListBackupFiles extends ListRecords
{
    protected static string $resource = BackupFileResource::class;
    
    protected function getHeaderActions(): array
    {
        return [
            // No header actions needed
        ];
    }
    
    public function getTitle(): string 
    {
        return 'List Backup - Storage Overview';
    }
    
    public function getHeading(): string
    {
        return 'Backup Storage Overview';
    }
    
    protected function getHeaderWidgets(): array
    {
        return [
            // Could add widgets for storage summary
        ];
    }
}