<?php

namespace App\Http\Middleware;

use App\Acesso\DoisFatores;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O 2FA é obrigatório para todos: quem entrou com a senha e ainda não configurou o
 * aplicativo autenticador só chega à tela de configuração. Vale para as telas novas
 * e para as do Filament (/antigo).
 */
class ExigirDoisFatores
{
    public function __construct(private DoisFatores $doisFatores) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User && ! $this->doisFatores->ativo($usuario)) {
            if ($request->expectsJson()) {
                abort(403, 'Configure a verificação em duas etapas para continuar.');
            }

            return redirect()->guest(route('dois-fatores'));
        }

        return $next($request);
    }
}
