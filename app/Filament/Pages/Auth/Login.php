<?php

namespace App\Filament\Pages\Auth;

use App\Enums\EventoAcesso;
use App\Models\AuditoriaAcesso;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Pages\Login as LoginBase;
use Filament\Notifications\Notification;

/**
 * Login do Filament com uma diferença: quando o limite de tentativas é
 * atingido (senha ou código do 2FA), o bloqueio entra na trilha de acesso.
 */
class Login extends LoginBase
{
    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $email = $this->data['email'] ?? null;

        AuditoriaAcesso::registrar(
            EventoAcesso::Bloqueio,
            emailTentado: is_string($email) ? mb_substr($email, 0, 255) : null,
        );

        return parent::getRateLimitedNotification($exception);
    }
}
