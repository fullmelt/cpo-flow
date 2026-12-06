<?php

namespace App\Listeners;

use App\Enums\EventoAcesso;
use App\Models\AuditoriaAcesso;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Grava a trilha de acesso a partir dos eventos de autenticação do Laravel.
 * Os métodos handle* são descobertos automaticamente pelo tipo do evento.
 */
class RegistrarAuditoriaAcesso
{
    public function handleLogin(Login $evento): void
    {
        if (! $evento->user instanceof User) {
            return;
        }

        AuditoriaAcesso::registrar(EventoAcesso::Login, $evento->user);

        $evento->user->forceFill(['ultimo_acesso_em' => now()])->saveQuietly();
    }

    public function handleFailed(Failed $evento): void
    {
        AuditoriaAcesso::registrar(
            EventoAcesso::LoginFalhou,
            $evento->user instanceof User ? $evento->user : null,
            $evento->credentials['email'] ?? null,
        );
    }

    public function handleLogout(Logout $evento): void
    {
        if (! $evento->user instanceof User) {
            return;
        }

        AuditoriaAcesso::registrar(EventoAcesso::Logout, $evento->user);
    }

    public function handlePasswordReset(PasswordReset $evento): void
    {
        if (! $evento->user instanceof User) {
            return;
        }

        AuditoriaAcesso::registrar(EventoAcesso::SenhaRedefinida, $evento->user);
    }

    public function handleLockout(Lockout $evento): void
    {
        AuditoriaAcesso::registrar(
            EventoAcesso::Bloqueio,
            null,
            $evento->request->input('email') ?? $evento->request->input('data.email'),
            $evento->request,
        );
    }
}
