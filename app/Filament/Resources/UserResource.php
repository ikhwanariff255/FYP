<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnlyResource;
use App\Filament\Resources\UserResource\Pages;
use App\Models\PondDevice;
use App\Models\User;
use App\Services\TelegramService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Password;

/**
 * Pengurusan pengguna (pentadbir sahaja): cipta, ubah, tetapkan peranan dan kolam,
 * set semula kata laluan, putuskan Telegram.
 */
class UserResource extends Resource
{
    use AdminOnlyResource {
        canDelete as protected adminCanDelete;
    }

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel = 'Users';
    protected static ?string $navigationGroup = 'Farm Management';
    protected static ?int $navigationSort = 0;
    protected static ?string $recordTitleAttribute = 'username';

    public const ROLES = [
        'Customer'      => 'Farmer',
        'Admin'         => 'Admin',
        'Administrator' => 'Administrator',
    ];

    // Tidak boleh padam akaun sendiri (elak terkunci keluar), atau pengguna yang memiliki kolam:
    // pond_device.user_id ON DELETE CASCADE akan memadam kolam dan semua data sensornya
    public static function canDelete(Model $record): bool
    {
        return static::adminCanDelete($record) && static::deletable($record);
    }

    public static function deletable(User $user): bool
    {
        return $user->getKey() !== auth()->id() && ! $user->ponds()->exists();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Account')
                ->schema([
                    Forms\Components\TextInput::make('username')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),
                    Forms\Components\TextInput::make('email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),
                    Forms\Components\Select::make('role')
                        ->options(self::ROLES)
                        ->default('Customer')
                        ->required()
                        ->native(false)
                        // Elak pentadbir menurunkan peranan sendiri secara tidak sengaja
                        ->disabled(fn (?User $record) => $record?->getKey() === auth()->id())
                        ->helperText(fn (?User $record) => $record?->getKey() === auth()->id()
                            ? 'You cannot change your own role.'
                            : 'Farmers only see their own ponds. Admins see everything.'),
                ])
                ->columns(3),

            Forms\Components\Section::make(fn (string $operation) => $operation === 'create' ? 'Password' : 'Change password')
                ->description(fn (string $operation) => $operation === 'create' ? null : 'Leave blank to keep the current password.')
                ->schema([
                    Forms\Components\TextInput::make('password')
                        ->label(fn (string $operation) => $operation === 'create' ? 'Password' : 'New password')
                        ->password()
                        ->revealable()
                        ->rule(Password::default())
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(fn ($state) => filled($state))
                        ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                        ->same('password_confirmation')
                        ->autocomplete('new-password'),
                    Forms\Components\TextInput::make('password_confirmation')
                        ->label('Confirm password')
                        ->password()
                        ->revealable()
                        ->requiredWith('password')
                        ->dehydrated(false),
                ])
                ->columns(2),

            Forms\Components\Section::make('Ponds')
                ->schema([
                    Forms\Components\Select::make('device_id')
                        ->label('Linked pond device')
                        ->options(fn () => PondDevice::orderBy('pond_name')->pluck('pond_name', 'device_id'))
                        ->searchable()
                        ->nullable()
                        ->helperText('The device this user registered with. They can see this pond even if they do not own it.'),
                    Forms\Components\Placeholder::make('owned_ponds')
                        ->label('Ponds owned')
                        ->content(fn (?User $record) => $record && $record->ponds()->exists()
                            ? $record->ponds()->orderBy('pond_name')->pluck('pond_name')->implode(', ')
                            : 'None. Set the owner on the Pond Devices page.')
                        ->helperText('A user who owns ponds cannot be deleted. Move the ponds to another owner first.'),
                ])
                ->columns(2),

            Forms\Components\Section::make('Telegram alerts')
                ->schema([
                    Forms\Components\Placeholder::make('telegram_status')
                        ->hiddenLabel()
                        ->content(fn (?User $record) => new HtmlString(filled($record?->telegram_chat_id)
                            ? '✅ Connected. This user receives pond alerts on Telegram.'
                            : '— Not connected. The user can connect from their Profile page.')),
                    Forms\Components\Actions::make([
                        Forms\Components\Actions\Action::make('disconnectTelegram')
                            ->label('Disconnect Telegram')
                            ->color('danger')
                            ->icon('heroicon-m-link-slash')
                            ->requiresConfirmation()
                            ->visible(fn (?User $record) => filled($record?->telegram_chat_id))
                            ->action(function (User $record) {
                                app(TelegramService::class)->disconnect($record);
                                Notification::make()->title('Telegram disconnected')->success()->send();
                            }),
                    ]),
                ])
                ->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('username')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (User $record) => $record->getKey() === auth()->id() ? 'You' : null),
                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => self::ROLES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'Customer' ? 'success' : 'primary')
                    ->sortable(),
                Tables\Columns\TextColumn::make('ponds_count')
                    ->counts('ponds')
                    ->label('Ponds')
                    ->alignCenter()
                    ->sortable(),
                Tables\Columns\IconColumn::make('telegram_chat_id')
                    ->label('Telegram')
                    ->boolean()
                    ->getStateUsing(fn (User $record) => filled($record->telegram_chat_id))
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Joined')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('username')
            ->filters([
                Tables\Filters\SelectFilter::make('role')->options(self::ROLES),
                Tables\Filters\TernaryFilter::make('telegram')
                    ->label('Telegram')
                    ->trueLabel('Connected')
                    ->falseLabel('Not connected')
                    ->queries(
                        true: fn ($q) => $q->whereNotNull('telegram_chat_id'),
                        false: fn ($q) => $q->whereNull('telegram_chat_id'),
                    ),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('resetPassword')
                        ->label('Reset password')
                        ->icon('heroicon-m-key')
                        ->modalDescription(fn (User $record) => "Set a new password for {$record->username}. Tell them the new password yourself.")
                        ->form([
                            Forms\Components\TextInput::make('password')
                                ->label('New password')
                                ->password()
                                ->revealable()
                                ->required()
                                ->rule(Password::default()),
                        ])
                        ->action(function (User $record, array $data) {
                            $record->forceFill(['password' => Hash::make($data['password'])])->save();
                            Notification::make()->title("Password reset for {$record->username}")->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->action(function (Collection $records) {
                            [$ok, $skipped] = $records->partition(fn (User $u) => static::deletable($u));
                            $ok->each->delete();
                            Notification::make()
                                ->title("Deleted {$ok->count()} user(s)")
                                ->body($skipped->isNotEmpty() ? 'Skipped (your own account, or owns ponds): ' . $skipped->pluck('username')->implode(', ') : null)
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
