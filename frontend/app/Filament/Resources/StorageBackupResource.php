<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StorageBackupResource\Pages;
use App\Filament\Resources\StorageBackupResource\RelationManagers;
use App\Models\StorageBackup;
use App\Services\NfsMountService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class StorageBackupResource extends Resource
{
    protected static ?string $model = StorageBackup::class;

    protected static ?string $navigationIcon = 'heroicon-o-server-stack';
    
    protected static ?string $navigationLabel = 'Storage Backup';
    
    protected static ?string $slug = 'storage-backups';
    
    protected static ?string $navigationGroup = 'Backup Management';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin();
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isAdmin();
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->isAdmin();
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->isAdmin();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Storage Configuration')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->label('Storage Name')
                            ->placeholder('e.g., QNAP Main Storage'),
                            
                        Forms\Components\TextInput::make('qnap_ip')
                            ->required()
                            ->maxLength(255)
                            ->label('QNAP IP Address')
                            ->placeholder('e.g., 192.168.1.100')
                            ->rule('ip'),
                            
                        Forms\Components\TextInput::make('folder_name')
                            ->required()
                            ->maxLength(255)
                            ->label('Mount Folder Name')
                            ->placeholder('e.g., mikrotik-backups')
                            ->helperText('This folder will be created at /mnt/{folder_name}'),
                            
                        Forms\Components\TextInput::make('mount_path')
                            ->required()
                            ->default('/mnt')
                            ->maxLength(255)
                            ->label('Base Mount Path')
                            ->helperText('Default: /mnt'),
                            
                        Forms\Components\TextInput::make('nfs_path')
                            ->maxLength(255)
                            ->label('NFS Share Path')
                            ->placeholder('e.g., /share/backup')
                            ->helperText('Path on QNAP server (optional, defaults to /share/backup)'),
                    ])->columns(2),
                    
                Forms\Components\Section::make('Settings')
                    ->schema([
                        Forms\Components\Toggle::make('is_active')
                            ->default(true)
                            ->label('Active'),
                            
                        Forms\Components\Textarea::make('description')
                            ->maxLength(1000)
                            ->label('Description')
                            ->placeholder('Optional description for this storage configuration'),
                    ])->columns(1),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->label('Storage Name'),
                    
                Tables\Columns\TextColumn::make('qnap_ip')
                    ->searchable()
                    ->label('QNAP IP'),
                    
                Tables\Columns\TextColumn::make('folder_name')
                    ->searchable()
                    ->label('Mount Folder'),
                    
                Tables\Columns\TextColumn::make('full_mount_path')
                    ->label('Full Mount Path')
                    ->getStateUsing(fn($record) => $record->full_mount_path),
                    
                Tables\Columns\IconColumn::make('is_mounted')
                    ->boolean()
                    ->label('Mounted')
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger'),
                    
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active')
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('warning'),
                    
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active Status'),
                Tables\Filters\TernaryFilter::make('is_mounted')
                    ->label('Mount Status'),
            ])
            ->actions([
                Tables\Actions\Action::make('mount')
                    ->icon('heroicon-o-arrow-up-on-square')
                    ->color('success')
                    ->action(function (StorageBackup $record) {
                        $nfsService = app(NfsMountService::class);
                        
                        if ($nfsService->mount($record)) {
                            Notification::make()
                                ->title('Storage mounted successfully')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Failed to mount storage')
                                ->body('Check logs for more details')
                                ->danger()
                                ->send();
                        }
                    })
                    ->visible(fn($record) => !$record->is_mounted && $record->is_active),
                    
                Tables\Actions\Action::make('unmount')
                    ->icon('heroicon-o-arrow-down-on-square')
                    ->color('danger')
                    ->action(function (StorageBackup $record) {
                        $nfsService = app(NfsMountService::class);
                        
                        if ($nfsService->unmount($record)) {
                            Notification::make()
                                ->title('Storage unmounted successfully')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Failed to unmount storage')
                                ->body('Check logs for more details')
                                ->danger()
                                ->send();
                        }
                    })
                    ->visible(fn($record) => $record->is_mounted),
                    
                Tables\Actions\Action::make('test_connection')
                    ->icon('heroicon-o-signal')
                    ->color('info')
                    ->action(function (StorageBackup $record) {
                        $nfsService = app(NfsMountService::class);
                        
                        if ($nfsService->testConnection($record)) {
                            Notification::make()
                                ->title('Connection successful')
                                ->body("QNAP server {$record->qnap_ip} is reachable")
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Connection failed')
                                ->body("Cannot reach QNAP server {$record->qnap_ip}")
                                ->danger()
                                ->send();
                        }
                    }),
                    
                Tables\Actions\Action::make('test_nfs_share')
                    ->icon('heroicon-o-folder')
                    ->color('warning')
                    ->label('Test NFS Share')
                    ->action(function (StorageBackup $record) {
                        $nfsService = app(NfsMountService::class);
                        $result = $nfsService->testNfsShare($record);
                        
                        if ($result['success']) {
                            $shares = implode("\n", $result['shares']);
                            Notification::make()
                                ->title('NFS shares found')
                                ->body("Available shares:\n{$shares}")
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('NFS test failed')
                                ->body($result['error'])
                                ->danger()
                                ->send();
                        }
                    }),
                    
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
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
            'index' => Pages\ListStorageBackups::route('/'),
            'create' => Pages\CreateStorageBackup::route('/create'),
            'edit' => Pages\EditStorageBackup::route('/{record}/edit'),
        ];
    }
}
