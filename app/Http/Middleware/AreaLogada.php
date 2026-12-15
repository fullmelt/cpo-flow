<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área logada das telas novas: sessão válida (que cai se a senha mudar em outro
 * aparelho), usuário ativo (o desativado perde a sessão na hora) e 2FA configurado.
 *
 * Com o parâmetro "sem-2fa" (AreaLogada::class.':sem-2fa'), só a tela de configurar
 * o aplicativo autenticador: ali a pessoa ainda não tem 2FA.
 */
class AreaLogada
{
    public const SEM_DOIS_FATORES = self::class.':sem-2fa';

    public function handle(Request $request, Closure $next, ?string $modo = null): Response
    {
        $depois = $modo === 'sem-2fa'
            ? $next
            : fn (Request $request) => app(ExigirDoisFatores::class)->handle($request, $next);

        return app(Autenticar::class)->handle(
            $request,
            fn (Request $request) => app(AuthenticateSession::class)->handle($request, $depois),
        );
    }
}
