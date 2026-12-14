<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * As telas novas (Blade + JavaScript, fora do Filament) usam o mesmo login das
 * telas antigas: mesma sessão, mesmo 2FA obrigatório e o mesmo encerramento da
 * sessão de quem foi desativado. Este middleware só monta a mesma sequência do
 * painel do Filament para as rotas de routes/web.php.
 */
class AreaLogada
{
    public function handle(Request $request, Closure $next): Response
    {
        Filament::setCurrentPanel(Filament::getPanel('app'));

        return app(Autenticar::class)->handle($request, fn (Request $request) => app(AuthenticateSession::class)->handle(
            $request,
            fn (Request $request) => app(EnsureMultiFactorAuthenticationIsEnabled::class)->handle($request, $next),
        ));
    }
}
