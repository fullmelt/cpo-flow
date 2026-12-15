<?php

namespace App\Http\Middleware;

use App\Enums\EventoAcesso;
use App\Models\AuditoriaAcesso;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;

/**
 * Exige login. Quem foi desativado tem a sessão encerrada na hora, com registro
 * na trilha de acesso, e volta para o login (/entrar).
 */
class Autenticar extends Authenticate
{
    /**
     * @param  array<string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $guard = $this->auth->guard('web');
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
