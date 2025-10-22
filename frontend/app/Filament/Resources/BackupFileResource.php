<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BackupFileResource\Pages;
use App\Models\StorageBackup;
use App\Services\BackupFileService;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class BackupFileResource extends Resource
{
    protected static ?string $model = StorageBackup::class;
    protected static ?string $navigationIcon = 'heroicon-o-folder-open';
    protected static ?string $navigationGroup = 'Backup Management';
    protected static ?string $navigationLabel = 'List Backup';
    protected static ?string $modelLabel = 'List Backup';
    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            // No form needed for file browsing
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(StorageBackup::query())
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Storage Name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('qnap_ip')
                    ->label('QNAP IP')
                    ->searchable(),
                Tables\Columns\TextColumn::make('qnap_share_name')
                    ->label('Share Name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('is_mounted')
                    ->label('Status')
                    ->badge()
                    ->getStateUsing(function ($record) {
                        $service = app(BackupFileService::class);
                        return $service->isStorageMounted($record) ? 'Mounted' : 'Not Mounted';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Mounted' => 'success',
                        'Not Mounted' => 'danger',
                    }),
                Tables\Columns\TextColumn::make('file_count')
                    ->label('Files')
                    ->getStateUsing(function ($record) {
                        $service = app(BackupFileService::class);
                        $stats = $service->getStorageStatistics($record);
                        return $stats['backup_count'] ?? 0;
                    }),
                Tables\Columns\TextColumn::make('total_size')
                    ->label('Total Size')
                    ->getStateUsing(function ($record) {
                        $service = app(BackupFileService::class);
                        $stats = $service->getStorageStatistics($record);
                        return $service->formatBytes($stats['total_size'] ?? 0);
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Added')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\Action::make('browse')
                    ->label('Browse Files')
                    ->icon('heroicon-o-folder-open')
                    ->url(fn ($record) => route('filament.admin.resources.backup-files.browse', [
                        'storage' => $record->id
                    ])),
            ])
            ->bulkActions([
                //
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBackupFiles::route('/'),
            'browse' => Pages\BrowseBackupFiles::route('/browse/{storage}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false; // No create form needed
    }
}