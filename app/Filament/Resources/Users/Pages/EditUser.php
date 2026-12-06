<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('redefinir2fa')
                ->label('Redefinir 2FA')
                ->icon(Heroicon::OutlinedKey)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Redefinir o 2FA deste usuário?')
                ->modalDescription('Use quando a pessoa perdeu o celular e os códigos de recuperação. No próximo acesso, ela entra com a senha e configura o aplicativo autenticador de novo.')
                ->modalSubmitActionLabel('Redefinir')
                ->visible(fn (): bool => filled($this->record->app_authentication_secret))
                ->action(function (): void {
                    $this->record->saveAppAuthenticationSecret(null);
                    $this->record->saveAppAuthenticationRecoveryCodes(null);

                    activity('usuarios')
                        ->performedOn($this->record)
                        ->event('2fa_redefinido')
                        ->log('2fa_redefinido');

                    Notification::make()
                        ->title('2FA redefinido')
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['perfil'] = $this->record->perfil();

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->record->is(auth()->user())) {
            return;
        }

        $this->record->definirPerfil($this->data['perfil']);
    }
}
