<?php

namespace App\Http\Controllers\Dados;

use App\Categorias\SugestorDeCategoria;
use App\Enums\TipoContaPagamento;
use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Opções dos seletores da tela (só cadastros ativos), o cadastro rápido do "+"
 * e a categoria sugerida pela descrição e pelo fornecedor.
 */
class CadastrosController extends Controller
{
    /** Tipos do cadastro rápido: caminho na URL => model. */
    private const TIPOS = [
        'fornecedores' => Fornecedor::class,
        'centros-de-custo' => CentroCusto::class,
        'contas-de-pagamento' => ContaPagamento::class,
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Despesa::class);
        $usuario = $request->user();

        return response()->json([
            'categorias' => collect(Categoria::opcoesParaSelecao())
                ->map(fn (string $nome, int $id): array => ['id' => $id, 'nome' => $nome])
                ->values(),
            'fornecedores' => Fornecedor::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'centrosDeCusto' => CentroCusto::query()->where('ativo', true)->orderBy('nome')->get()
                ->map(fn (CentroCusto $centro): array => ['id' => $centro->id, 'nome' => $centro->rotulo()]),
            'contasDePagamento' => ContaPagamento::query()->ativas()->orderBy('nome')->get(['id', 'nome']),
            'tiposDeContaDePagamento' => collect(TipoContaPagamento::cases())
                ->map(fn (TipoContaPagamento $tipo): array => ['id' => $tipo->value, 'nome' => $tipo->rotulo()]),
            'pode' => [
                'lancar' => $usuario->can('create', Despesa::class),
                'mover' => $usuario->can('despesas.editar'),
                'cadastrar' => $usuario->can('create', Fornecedor::class),
            ],
        ]);
    }

    public function store(Request $request, string $tipo): JsonResponse
    {
        $model = self::TIPOS[$tipo] ?? abort(404);
        $this->authorize('create', $model);

        $v = $request->validate(match ($model) {
            Fornecedor::class => [
                'nome' => ['required', 'string', 'max:255'],
                'documento' => ['nullable', 'string', 'max:20'],
            ],
            CentroCusto::class => [
                'nome' => ['required', 'string', 'max:255'],
                'codigo' => ['nullable', 'string', 'max:30', Rule::unique(CentroCusto::class, 'codigo')],
            ],
            ContaPagamento::class => [
                'nome' => ['required', 'string', 'max:255'],
                'tipo' => ['required', Rule::enum(TipoContaPagamento::class)],
            ],
        }, [
            'nome.required' => 'Informe o nome.',
            'codigo.unique' => 'Já existe um centro de custo com esse código.',
            'tipo.*' => 'Escolha o tipo.',
        ]);

        $cadastro = $model::create(array_map(fn ($valor) => is_string($valor) ? trim($valor) : $valor, $v));

        return response()->json([
            'id' => $cadastro->getKey(),
            'nome' => $cadastro instanceof CentroCusto ? $cadastro->rotulo() : $cadastro->nome,
        ], 201);
    }

    /**
     * Categoria sugerida para a descrição e o fornecedor digitados. A tela só
     * usa a sugestão se a pessoa ainda não escolheu a categoria à mão.
     */
    public function sugestao(Request $request, SugestorDeCategoria $sugestor): JsonResponse
    {
        $this->authorize('create', Despesa::class);

        $v = $request->validate([
            'descricao' => ['nullable', 'string', 'max:255'],
            'fornecedorId' => ['nullable', 'integer'],
        ]);

        $sugestao = $sugestor->sugerir($v['descricao'] ?? null, isset($v['fornecedorId']) ? (int) $v['fornecedorId'] : null);

        return response()->json($sugestao === null ? null : [
            'categoriaId' => $sugestao->categoriaId,
            'explicacao' => $sugestao->explicacao(),
        ]);
    }
}
