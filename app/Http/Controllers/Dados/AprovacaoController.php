<?php

namespace App\Http\Controllers\Dados;

use App\Aprovacao\FilaDeAprovacoes;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A fila de aprovações (/aprovacoes): o que espera, do mais arriscado ao sem
 * alerta, e a aprovação de várias de uma vez. Aprovar ou recusar uma só usa
 * as rotas da despesa (DespesaController), as mesmas das outras telas.
 */
class AprovacaoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('despesas.aprovar'), 403);

        return response()->json((new FilaDeAprovacoes($request->user()))->paraTela());
    }

    public function lote(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('despesas.aprovar'), 403);

        $dados = $request->validate([
            'despesas' => ['required', 'array', 'min:1', 'max:'.FilaDeAprovacoes::LOTE_MAXIMO],
            'despesas.*' => ['integer'],
        ], [
            'despesas.required' => 'Escolha ao menos uma despesa.',
            'despesas.min' => 'Escolha ao menos uma despesa.',
            'despesas.max' => 'Aprove no máximo '.FilaDeAprovacoes::LOTE_MAXIMO.' despesas de cada vez.',
        ]);

        return response()->json((new FilaDeAprovacoes($request->user()))->aprovarEmLote(array_map('intval', $dados['despesas'])));
    }
}
