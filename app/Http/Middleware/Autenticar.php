<?php

namespace App\Http\Middleware;

use App\Enums\EventoAcesso;
use App\Models\AuditoriaAcesso;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;

/**
 * O Authenticate do Filament responde 403 para quem não pode acessar o painel.
 * Aqui, quem foi desativado tem a sessão encerrada na hora, com registro na
 * trilha de acesso, e volta para o login (/entrar, a tela nova, também para o /antigo).
 */
class Autenticar extends Authenticate
{
    /**
     * @param  array<string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $guard = Filament::auth();
        $usuario = $guard->user();

        if ($usuario instanceof User && ! $usuario->ativo) {
            AuditoriaAcesso::registrar(EventoAcesso::SessaoEncerradaUsuarioInativo, $usuario, request: $request);

            // logoutCurrentDevice limpa sessão e cookie "lembrar de mim" sem disparar
            // o evento Logout: o registro acima já descreve o que houve.
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $this->unauthenticated($request, $guards);
        }

        parent::authenticate($request, $guards);
    }

    protected function redirectTo($request): ?string
    {
        return route('login');
    }
}
