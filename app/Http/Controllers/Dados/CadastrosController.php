<?php

namespace App\Http\Controllers\Dados;

use App\Cadastros\CadastroNaTela;
use App\Cadastros\TipoDeCadastro;
use App\Categorias\SugestorDeCategoria;
use App\Enums\TipoContaPagamento;
use App\Http\Controllers\Controller;
use App\Http\Requests\CadastroRequest;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Opções dos seletores (só cadastros ativos), a tela de cadastros (listar, criar,
 * editar, excluir categoria), o "+" dos formulários e a categoria sugerida.
 */
class CadastrosController extends Controller
{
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

    /**
     * Tela de cadastros: todos do tipo, ativos e inativos, com quanto cada um é usado.
     */
    public function lista(Request $request, string $tipo): JsonResponse
    {
        $tipo = TipoDeCadastro::daUrl($tipo);
        $this->authorize('viewAny', $tipo->model());
        $usuario = $request->user();

        return response()->json([
            'itens' => CadastroNaTela::lista($tipo, $usuario),
            'tiposDeContaDePagamento' => collect(TipoContaPagamento::cases())
                ->map(fn (TipoContaPagamento $t): array => ['id' => $t->value, 'nome' => $t->rotulo()]),
            'pode' => [
                'criar' => $usuario->can('create', $tipo->model()),
                'editar' => $usuario->can('cadastros.editar'),
            ],
        ]);
    }

    /**
     * Cria pelo "+" dos formulários ou pela tela de cadastros.
     */
    public function store(CadastroRequest $request, string $tipo): JsonResponse
    {
        $cadastro = $request->tipo()->model()::create($request->dados());

        return response()->json(CadastroNaTela::item($request->tipo(), $cadastro->refresh(), $request->user()), 201);
    }

    public function update(CadastroRequest $request, string $tipo, int $id): JsonResponse
    {
        $cadastro = $request->cadastro();
        $cadastro->update($request->dados());

        return response()->json(CadastroNaTela::item($request->tipo(), $cadastro->refresh(), $request->user()));
    }

    /**
     * Exclui uma categoria (único cadastro que se exclui), passando despesas e
     * recorrências para o destino (Categoria::excluir()).
     */
    public function consequencias(Categoria $categoria): JsonResponse
    {
        $this->authorize('delete', $categoria);

        return response()->json([
            'texto' => $categoria->consequenciasDaExclusao(),
            'precisaDestino' => $categoria->estaEmUso(),
        ]);
    }

    public function excluirCategoria(Request $request, Categoria $categoria): JsonResponse
    {
        $this->authorize('delete', $categoria);

        $v = $request->validate([
            'destinoId' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
        ], ['destinoId.exists' => 'Categoria de destino não encontrada.']);

        $categoria->excluir(isset($v['destinoId']) ? Categoria::find($v['destinoId']) : null);

        return response()->json(null, 204);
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
