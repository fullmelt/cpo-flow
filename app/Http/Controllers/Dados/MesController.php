<?php

namespace App\Http\Controllers\Dados;

use App\Despesas\ContasDoMes;
use App\Despesas\DespesaNaTela;
use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Despesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tudo o que a tela do mês precisa, numa requisição: as contas que vencem no
 * mês (sem as canceladas), as categorias para montar os cards em árvore e o
 * aviso de atrasadas de meses anteriores. Os totais e os cards saem no
 * navegador (public/js/contas.js), com as mesmas regras de App\Despesas\ContasDoMes.
 */
class MesController extends Controller
{
    public function show(Request $request, string $mes): JsonResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $contas = ContasDoMes::doTexto($mes);
        $usuario = $request->user();

        return response()->json([
            'mes' => $contas->mes->format('Y-m'),
            'despesas' => $contas->despesas()
                ->map(fn (Despesa $despesa): array => DespesaNaTela::dados($despesa, $usuario))
                ->values(),
            'categorias' => Categoria::query()
                ->orderBy('id')
                ->get(['id', 'nome', 'categoria_pai_id'])
                ->map(fn (Categoria $categoria): array => [
                    'id' => $categoria->id,
                    'nome' => $categoria->nome,
                    'paiId' => $categoria->categoria_pai_id,
                    'cor' => ContasDoMes::corDaCategoria($categoria->id),
                    'corAlternativa' => ContasDoMes::corDaCategoria($categoria->id + 1),
                ]),
            'atrasadasAnteriores' => $contas->atrasadasDeMesesAnteriores(),
        ]);
    }
}
