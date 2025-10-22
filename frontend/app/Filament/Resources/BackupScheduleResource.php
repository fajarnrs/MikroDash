<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BackupScheduleResource\Pages;
use App\Filament\Resources\BackupScheduleResource\RelationManagers;
use App\Models\BackupSchedule;
use App\Models\Router;
use App\Models\StorageBackup;
use App\Services\BackupExecutionService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class BackupScheduleResource extends Resource
{
    protected static ?string $model = BackupSchedule::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';
    
    protected static ?string $navigationLabel = 'Backup Scheduler';
    
    protected static ?string $slug = 'backup-schedules';
    
    protected static ?string $navigationGroup = 'Backup Management';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() || auth()->user()?->isOperator();
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isAdmin() || auth()->user()?->isOperator();
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->isAdmin() || auth()->user()?->isOperator();
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->isAdmin() || auth()->user()?->isOperator();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Basic Information')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->label('Schedule Name')
                            ->placeholder('e.g., Daily Router Backup'),
                            
                        Forms\Components\Textarea::make('description')
                            ->maxLength(1000)
                            ->label('Description')
                            ->placeholder('Optional description for this backup schedule'),
                    ])->columns(1),
                    
                Forms\Components\Section::make('Router Selection')
                    ->schema([
                        Forms\Components\CheckboxList::make('router_ids')
                            ->label('Routers to Backup')
                            ->options(Router::pluck('hostname', 'id'))
                            ->required()
                            ->helperText('Select which routers to include in this backup schedule'),
                    ])->columns(1),
                    
                Forms\Components\Section::make('Storage Configuration')
                    ->schema([
                        Forms\Components\Select::make('storage_backup_id')
                            ->label('Storage Location')
                            ->options(StorageBackup::where('is_active', true)->pluck('name', 'id'))
                            ->required()
                            ->helperText('Select where to store the backup files'),
                    ])->columns(1),
                    
                Forms\Components\Section::make('Schedule Settings')
                    ->schema([
                        Forms\Components\Select::make('schedule_type')
                            ->label('Schedule Type')
                            ->options([
                                'daily' => 'Daily',
                                'weekly' => 'Weekly',
                                'monthly' => 'Monthly',
                            ])
                            ->required()
                            ->default('daily')
                            ->reactive(),
                            
                        Forms\Components\TimePicker::make('schedule_time')
                            ->label('Schedule Time')
                            ->required()
                            ->default('02:00')
                            ->helperText('Time when the backup should run'),
                            
                        Forms\Components\Select::make('schedule_day')
                            ->label('Day')
                            ->options(function (callable $get) {
                                $type = $get('schedule_type');
                                if ($type === 'weekly') {
                                    return [
                                        0 => 'Sunday',
                                        1 => 'Monday',
                                        2 => 'Tuesday',
                                        3 => 'Wednesday',
                                        4 => 'Thursday',
                                        5 => 'Friday',
                                        6 => 'Saturday',
                                    ];
                                } elseif ($type === 'monthly') {
                                    return collect(range(1, 31))->mapWithKeys(fn($day) => [$day => $day]);
                                }
                                return [];
                            })
                            ->visible(fn(callable $get) => in_array($get('schedule_type'), ['weekly', 'monthly']))
                            ->required(fn(callable $get) => in_array($get('schedule_type'), ['weekly', 'monthly']))
                            ->helperText(function (callable $get) {
                                $type = $get('schedule_type');
                                if ($type === 'weekly') return 'Day of the week to run the backup';
                                if ($type === 'monthly') return 'Day of the month to run the backup';
                                return '';
                            }),
                            
                        Forms\Components\Toggle::make('is_active')
                            ->default(true)
                            ->label('Active')
                            ->helperText('Enable or disable this backup schedule'),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->label('Schedule Name'),
                    
                Tables\Columns\TextColumn::make('router_ids')
                    ->label('Routers')
                    ->getStateUsing(function ($record) {
                        $routers = Router::whereIn('id', $record->router_ids ?? [])->pluck('hostname');
                        return $routers->take(3)->join(', ') . ($routers->count() > 3 ? ' +' . ($routers->count() - 3) . ' more' : '');
                    }),
                    
                Tables\Columns\TextColumn::make('storageBackup.name')
                    ->label('Storage')
                    ->sortable(),
                    
                Tables\Columns\BadgeColumn::make('schedule_type')
                    ->label('Type')
                    ->colors([
                        'primary' => 'daily',
                        'success' => 'weekly',
                        'warning' => 'monthly',
                    ]),
                    
                Tables\Columns\TextColumn::make('schedule_time')
                    ->label('Time'),
                    
                Tables\Columns\BadgeColumn::make('last_status')
                    ->label('Last Status')
                    ->colors([
                        'secondary' => 'pending',
                        'warning' => 'running',
                        'success' => 'success',
                        'danger' => 'failed',
                    ]),
                    
                Tables\Columns\TextColumn::make('last_run_at')
                    ->label('Last Run')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('Never'),
                    
                Tables\Columns\TextColumn::make('next_run_at')
                    ->label('Next Run')
                    ->dateTime()
                    ->sortable(),
                    
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active')
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('warning'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('schedule_type')
                    ->options([
                        'daily' => 'Daily',
                        'weekly' => 'Weekly',
                        'monthly' => 'Monthly',
                    ]),
                Tables\Filters\SelectFilter::make('last_status')
                    ->options([
                        'pending' => 'Pending',
                        'running' => 'Running',
                        'success' => 'Success',
                        'failed' => 'Failed',
                    ]),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active Status'),
            ])
            ->actions([
                Tables\Actions\Action::make('run_now')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->action(function (BackupSchedule $record) {
                        $backupService = app(BackupExecutionService::class);
                        
                        // Run backup in background (in real implementation, you might use a job queue)
                        try {
                            $success = $backupService->executeSchedule($record);
                            
                            if ($success) {
                                Notification::make()
                                    ->title('Backup executed successfully')
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Backup completed with errors')
                                    ->body($record->fresh()->last_error)
                                    ->warning()
                                    ->send();
                            }
                        } catch (\Exception $e) {
                            Notification::make()
                                ->title('Failed to execute backup')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    })
                    ->visible(fn($record) => $record->is_active),
                    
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
            'index' => Pages\ListBackupSchedules::route('/'),
            'create' => Pages\CreateBackupSchedule::route('/create'),
            'edit' => Pages\EditBackupSchedule::route('/{record}/edit'),
        ];
    }
}
