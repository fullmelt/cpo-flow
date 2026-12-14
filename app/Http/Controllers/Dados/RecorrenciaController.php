<?php

namespace App\Http\Controllers\Dados;

use App\Categorias\Arvore;
use App\Enums\TipoValorRecorrencia;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecorrenciaRequest;
use App\Integracoes\Conectores;
use App\Models\Recorrencia;
use App\Recorrencias\RecorrenciaNaTela;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela de recorrências: lista, cria e edita. Ninguém exclui (RecorrenciaPolicy):
 * a que acabou ganha último mês ou é desativada. Ao salvar, as despesas que
 * faltam (mês corrente e seguinte) são geradas na hora, como na tela antiga.
 */
class RecorrenciaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Recorrencia::class);
        $usuario = $request->user();
        $arvore = Arvore::carregar();
        $integracoes = Conectores::opcoes();

        return response()->json([
            'recorrencias' => Recorrencia::query()
                ->with(['fornecedor', 'centroCusto'])
                ->withCount('despesas')
                ->orderBy('descricao')
                ->get()
                ->map(fn (Recorrencia $r): array => RecorrenciaNaTela::json($r, $usuario, $arvore, $integracoes))
                ->values(),
            'tiposDeValor' => collect(TipoValorRecorrencia::cases())
                ->map(fn (TipoValorRecorrencia $t): array => ['id' => $t->value, 'nome' => $t->rotulo()]),
            'integracoes' => collect($integracoes)
                ->map(fn (string $nome, string $chave): array => ['id' => $chave, 'nome' => $nome])
                ->values(),
            'pode' => ['criar' => $usuario->can('create', Recorrencia::class)],
        ]);
    }

    public function store(RecorrenciaRequest $request): JsonResponse
    {
        $recorrencia = Recorrencia::create($request->dados());

        return $this->resposta($request, $recorrencia, 201);
    }

    public function update(RecorrenciaRequest $request, Recorrencia $recorrencia): JsonResponse
    {
        $recorrencia->update($request->dados());

        return $this->resposta($request, $recorrencia);
    }

    private function resposta(Request $request, Recorrencia $recorrencia, int $status = 200): JsonResponse
    {
        $geradas = $recorrencia->gerarDespesas();
        $recorrencia->refresh()->load(['fornecedor', 'centroCusto'])->loadCount('despesas');

        return response()->json([
            'recorrencia' => RecorrenciaNaTela::json($recorrencia, $request->user()),
            'geradas' => $geradas,
        ], $status);
    }
}
