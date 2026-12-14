<?php

namespace App\Http\Controllers\Dados;

use App\Despesas\MudancaDeMes;
use App\Http\Controllers\Controller;
use App\Models\Despesa;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /dados/mover { mes: "2026-12", despesas: [ids] }: leva o vencimento das
 * contas marcadas para outro mês (App\Despesas\MudancaDeMes). Responde quantas
 * foram e, das que ficaram, o motivo.
 */
class MoverController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('despesas.editar'), 403);

        $v = $request->validate([
            'mes' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'despesas' => ['required', 'array', 'min:1', 'max:500'],
            'despesas.*' => ['integer'],
        ], [
            'mes.*' => 'Mês de destino inválido.',
            'despesas.required' => 'Marque as contas que vão mudar de mês.',
            'despesas.max' => 'Marque no máximo 500 contas por vez.',
        ]);

        $resultado = MudancaDeMes::mover(
            Despesa::query()->whereKey($v['despesas'])->orderBy('vencimento')->get(),
            CarbonImmutable::createFromFormat('!Y-m', $v['mes']),
            $request->user(),
        );

        return response()->json(['movidas' => $resultado->movidas, 'ignoradas' => $resultado->ignoradas]);
    }
}
