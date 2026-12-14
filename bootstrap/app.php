<?php

use App\Exceptions\OperacaoInvalida;
use App\Http\Middleware\AreaLogada;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // O Railway entrega as requisições por um proxy. Confiar nele faz o
        // Laravel enxergar o HTTPS e o IP real do usuário (usado na auditoria).
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // O login precisa ser conferido antes de buscar a {despesa} da URL.
        $middleware->prependToPriorityList(SubstituteBindings::class, AreaLogada::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'dados/*') || $request->expectsJson(),
        );

        // Regra de negócio recusada (pagar despesa não aprovada, cancelar paga...): a tela mostra a mensagem.
        $exceptions->render(fn (OperacaoInvalida $erro, Request $request) => $request->is('dados/*')
            ? response()->json(['message' => $erro->getMessage()], 422)
            : null);
    })->create();
