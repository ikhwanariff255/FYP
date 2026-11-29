<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Resources\UserResource;
use App\Services\TelegramService;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\EditProfile as BaseEditProfile;

/**
 * Profil pengguna: nama pengguna, e-mel, tukar kata laluan (perlu kata laluan semasa),
 * dan sambung/putus Telegram.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Account')
                ->description('Your login details.')
                ->schema([
                    TextInput::make('username')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->autofocus(),
                    $this->getEmailFormComponent(),
                    Placeholder::make('role_display')
                        ->label('Role')
                        ->content(fn () => UserResource::ROLES[$this->getUser()->role] ?? $this->getUser()->role),
                    Placeholder::make('ponds_display')
                        ->label('My ponds')
                        ->content(function () {
                            $user = $this->getUser();
                            if ($user->isAdmin()) {
                                return 'All ponds (admin)';
                            }
                            $names = $user->visiblePonds()->orderBy('pond_name')->pluck('pond_name');

                            return $names->isNotEmpty() ? $names->implode(', ') : 'No pond linked yet. Ask the admin.';
                        }),
                ]),

            Section::make('Change password')
                ->description('Leave blank to keep your current password.')
                ->schema([
                    $this->getPasswordFormComponent()->label('New password'),
                    $this->getPasswordConfirmationFormComponent()->label('Confirm new password'),
                    TextInput::make('current_password')
                        ->label('Current password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->currentPassword()
                        ->visible(fn (Get $get) => filled($get('password')))
                        ->dehydrated(false),
                ]),

            Section::make('Telegram alerts')
                ->description('Get pond alerts (bad water, sensor faults, device offline) on your phone.')
                ->schema([
                    Placeholder::make('telegram_status')
                        ->label('Status')
                        ->content(fn () => match (true) {
                            ! app(TelegramService::class)->ready() => 'Telegram alerts are not set up on this server yet.',
                            filled($this->getUser()->telegram_chat_id) => '✅ Connected',
                            default => 'Not connected',
                        }),
                    Actions::make([
                        Action::make('connectTelegram')
                            ->label('Connect Telegram')
                            ->icon('heroicon-m-paper-airplane')
                            ->color('info')
                            ->url(fn () => app(TelegramService::class)->linkUrl($this->getUser()))
                            ->openUrlInNewTab()
                            ->visible(fn () => app(TelegramService::class)->ready() && blank($this->getUser()->telegram_chat_id)),
                        Action::make('disconnectTelegram')
                            ->label('Disconnect')
                            ->icon('heroicon-m-link-slash')
                            ->color('danger')
                            ->requiresConfirmation()
                            ->modalDescription('You will stop receiving pond alerts on Telegram.')
                            ->visible(fn () => filled($this->getUser()->telegram_chat_id))
                            ->action(function () {
                                app(TelegramService::class)->disconnect($this->getUser());
                                Notification::make()->title('Telegram disconnected')->success()->send();
                            }),
                    ]),
                ]),
        ]);
    }
}
