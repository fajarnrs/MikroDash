<?php
namespace App\Filament\Resources;
use App\Filament\Resources\RouterResource\Pages;
use App\Models\Router;
use App\Support\Crypto;
use Filament\Forms;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Resources\Resource;
use Illuminate\Validation\ValidationException;

class RouterResource extends Resource
{
    protected static ?string $model = Router::class;
    protected static ?string $navigationIcon = 'heroicon-o-computer-desktop';
    protected static ?string $navigationGroup = 'MikroTik Management';
    protected static ?int $navigationSort = 1;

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
        return $form->schema([
            Forms\Components\TextInput::make('hostname')->required(),
            Forms\Components\TextInput::make('host')->required(),
            Forms\Components\TextInput::make('username')->required(),
            Placeholder::make('password_current')
                ->label('Password saat ini')
                ->content(function (?Router $record) {
                    if (! $record) {
                        return '-';
                    }

                    // Only admin can see password, operator gets restricted message
                    if (!auth()->user()?->isAdmin()) {
                        return 'Akses terbatas (hanya admin yang bisa melihat password existing)';
                    }

                    try {
                        $decrypted = Crypto::decrypt($record->password_enc);
                        // Admin sees full password
                        return $decrypted;
                    } catch (\Throwable $e) {
                        return 'tidak dapat didekripsi';
                    }
                })
                ->visible(fn (?Router $record) => $record !== null),
            Forms\Components\TextInput::make('password_plain')
                ->label('Password (plain, hanya saat create/update)')
                ->password()
                ->revealable()
                ->helperText('Isi hanya saat membuat router atau ketika ingin mengganti password.')
                ->required(fn (?Router $record) => $record === null)
                ->dehydrated(fn ($state) => filled($state))
                ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Router $record) {
                    // Don't populate password field when editing
                    if ($record !== null) {
                        $component->state('');
                    }
                }), // Remove admin-only restriction - operator can edit password
            Forms\Components\TextInput::make('ros_api_port')->numeric()->default(8728),
            Forms\Components\Toggle::make('ros_use_tls')->label('API over TLS (8729)')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('id')->sortable(),
            Tables\Columns\TextColumn::make('hostname')->searchable(),
            Tables\Columns\TextColumn::make('host')->searchable(),
            Tables\Columns\BadgeColumn::make('status')->colors([
                'success' => 'UP',
                'danger'  => 'DOWN',
                'gray'    => 'UNKNOWN',
            ]),
            Tables\Columns\TextColumn::make('last_ping_at')->since(),
        ])->actions([
            Tables\Actions\EditAction::make()
                ->using(function (Router $record, array $data): Router {
                    // Handle password update
                    $data = self::preparePasswordData($data, false);
                    $record->update($data);
                    return $record;
                }), // Remove admin-only restriction - operator can edit
            Tables\Actions\Action::make('monitor')
                ->label('Monitor')
                ->url(fn($record)=>route('filament.admin.resources.routers.monitor-router', ['record'=>$record])),
                // Remove ->openUrlInNewTab() to open in same tab
            Tables\Actions\DeleteAction::make()
                ->visible(fn () => auth()->user()?->isAdmin() || auth()->user()?->isOperator()),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index'   => Pages\ManageRouters::route('/'),
            'monitor-router' => Pages\MonitorRouter::route('/{record}/monitor'),
        ];
    }

    protected static function mutateFormDataBeforeCreate(array $data): array
    {
        return self::preparePasswordData($data, true);
    }

    protected static function mutateFormDataBeforeSave(array $data): array
    {
        return self::preparePasswordData($data, false);
    }

    public static function preparePasswordData(array $data, bool $requirePassword): array
    {
        $hasPassword = array_key_exists('password_plain', $data) && filled($data['password_plain']);

        if ($hasPassword) {
            // Encrypt the new password
            $data['password_enc'] = Crypto::encrypt($data['password_plain']);
        } elseif ($requirePassword) {
            throw ValidationException::withMessages([
                'password_plain' => 'Password router wajib diisi.',
            ]);
        }
        // If no password provided and not required (edit mode), don't touch password_enc

        // Always remove password_plain from data to prevent it being saved to database
        unset($data['password_plain']);

        return $data;
    }
}
