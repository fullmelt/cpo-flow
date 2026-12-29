<?php

namespace App\Http\Controllers\Dados;

use App\Categorias\Arvore;
use App\Despesas\DespesaNaTela;
use App\Despesas\ExportacaoDeDespesas;
use App\Despesas\ListaDeDespesas;
use App\Enums\SituacaoAprovacao;
use App\Exportacao\Exportacao;
use App\Exportacao\Planilha;
use App\Http\Controllers\Controller;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Pagamento;
use App\Models\PlanilhaImportada;
use App\Models\Recorrencia;
use App\Support\Arquivos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lista de despesas (/despesas) e detalhe de uma despesa (/despesas/{id}).
 * As ações (pagar, aprovar...) são as mesmas da tela do mês, no DespesaController.
 */
class ListaDeDespesasController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $lista = new ListaDeDespesas($request->query());
        $filtros = $lista->filtros();
        $usuario = $request->user();
        $arvore = Arvore::carregar();
        $quantidade = $lista->daAba()->count();
        $contagens = $lista->contagens();

        $pagina = $lista->pagina()->get();

        return response()->json([
            'filtros' => $filtros,
            'abas' => collect(ListaDeDespesas::abasVisiveis())
                ->map(fn (string $rotulo, string $aba): array => [
                    'chave' => $aba,
                    'rotulo' => $rotulo,
                    'quantidade' => $contagens[$aba],
                ])
                ->values(),
            'quantidade' => $quantidade,
            'total' => (int) $lista->daAba()->sum('valor_centavos'),
            'pagina' => $filtros['pagina'],
            'paginas' => max(1, (int) ceil($quantidade / ListaDeDespesas::POR_PAGINA)),
            'despesas' => collect(DespesaNaTela::lista($pagina, $usuario))
                ->map(fn (array $dados): array => [
                    ...$dados,
                    'categoria' => $arvore->existe($dados['categoriaId']) ? $arvore->nomeCompleto($dados['categoriaId']) : null,
                    'url' => route('despesas.detalhe', $dados['id']),
                ])
                ->values(),
            'opcoes' => $request->boolean('opcoes') ? self::opcoes() : null,
        ]);
    }

    /**
     * A lista como planilha: a aba, os filtros e a ordem da tela, todas as páginas.
     */
    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $exportacao = new ExportacaoDeDespesas(new ListaDeDespesas($request->query()));
        $formato = $request->query('formato') === 'csv' ? 'csv' : 'xlsx';

        Exportacao::registrar($request->user(), 'Lista de despesas', $formato, $exportacao->quantidade(), $exportacao->recorte());

        return Planilha::baixar('despesas-'.today()->format('Y-m-d'), $formato, ExportacaoDeDespesas::colunas(), $exportacao->linhas());
    }

    /**
     * Tudo o que a página de uma despesa mostra.
     */
    public function show(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('view', $despesa);

        $usuario = $request->user();
        $despesa->load([
            'fornecedor', 'centroCusto', 'recorrencia', 'pagamentoValido', 'criador', 'responsavelAprovacao',
            'pagamentos' => fn ($q) => $q->with(['conta', 'registrador', 'estornador'])->latest('id'),
        ]);
        $arvore = Arvore::carregar();
        $recorrencia = $despesa->recorrencia;

        return response()->json([
            'despesa' => [
                ...DespesaNaTela::dados($despesa, $usuario),
                'categoria' => $arvore->existe($despesa->categoria_id) ? $arvore->nomeCompleto($despesa->categoria_id) : null,
                'recorrencia' => $recorrencia ? [
                    'descricao' => $recorrencia->descricao,
                    // A recorrência não tem página própria: o link abre a edição, para quem pode editá-la.
                    'url' => $usuario->can('update', $recorrencia) ? route('recorrencias', ['editar' => $recorrencia->id]) : null,
                ] : null,
                'criadaPor' => $despesa->criador?->name,
                'criadaEm' => $despesa->created_at?->format('d/m/Y H:i'),
                'motivoCancelamento' => $despesa->motivo_cancelamento,
                'aprovacaoDetalhe' => $despesa->aprovacao ? [
                    'chave' => $despesa->aprovacao->value,
                    'rotulo' => $despesa->aprovacao->rotulo(),
                    'por' => match (true) {
                        $despesa->aprovacao === SituacaoAprovacao::Pendente => null,
                        $despesa->aprovacao === SituacaoAprovacao::Aprovada && $despesa->aprovacao_automatica => 'Sistema (valor perto do mês anterior)',
                        default => $despesa->responsavelAprovacao?->name,
                    },
                    'em' => $despesa->aprovacao === SituacaoAprovacao::Pendente ? null : $despesa->aprovacao_em?->format('d/m/Y H:i'),
                    'motivoRecusa' => $despesa->motivo_recusa,
                ] : null,
                'pagamentos' => $despesa->pagamentos->map(fn (Pagamento $p): array => [
                    'id' => $p->id,
                    'pagoEm' => $p->pago_em?->toDateString(),
                    'valor' => $p->valor_centavos,
                    'conta' => $p->conta?->nome,
                    'comprovante' => $p->comprovante ? [
                        'nome' => $p->nome_comprovante ?? basename($p->comprovante),
                        'url' => route('dados.despesas.comprovante', [$despesa, $p]),
                    ] : null,
                    'registradoPor' => $p->registrador?->name,
                    'observacoes' => $p->observacoes,
                    'estorno' => $p->estaEstornado() ? [
                        'em' => $p->estornado_em->format('d/m/Y H:i'),
                        'por' => $p->estornador?->name,
                        'motivo' => $p->motivo_estorno,
                    ] : null,
                ])->values(),
            ],
        ]);
    }

    /**
     * Abre o comprovante de um pagamento: link temporário para o arquivo privado.
     */
    public function comprovante(Despesa $despesa, Pagamento $pagamento): RedirectResponse
    {
        $this->authorize('view', $despesa);
        abort_unless($pagamento->despesa_id === $despesa->id && $pagamento->comprovante, 404);

        return redirect()->away(Arquivos::link($pagamento->comprovante));
    }

    /**
     * Opções dos filtros (inclui cadastros desativados: a lista mostra despesas antigas também).
     *
     * @return array<string, mixed>
     */
    private static function opcoes(): array
    {
        $arvore = Arvore::carregar();
        $nome = fn (string $nome, bool $ativo): string => $ativo ? $nome : "{$nome} (desativado)";

        return [
            'fornecedores' => Fornecedor::query()->orderBy('nome')->get(['id', 'nome', 'ativo'])
                ->map(fn (Fornecedor $f): array => ['id' => $f->id, 'nome' => $nome($f->nome, (bool) $f->ativo)]),
            'categorias' => collect($arvore->emOrdem())
                ->map(fn (int $id): array => ['id' => $id, 'nome' => $arvore->nomeCompleto($id)])
                ->values(),
            'centros' => CentroCusto::query()->orderBy('nome')->get()
                ->map(fn (CentroCusto $c): array => ['id' => $c->id, 'nome' => $nome($c->rotulo(), (bool) $c->ativo)]),
            'recorrencias' => Recorrencia::query()->orderBy('descricao')->get(['id', 'descricao'])
                ->map(fn (Recorrencia $r): array => ['id' => $r->id, 'nome' => $r->descricao]),
            'planilhas' => PlanilhaImportada::query()->latest('id')->limit(50)->get()
                ->map(fn (PlanilhaImportada $p): array => ['id' => $p->id, 'nome' => $p->rotulo()]),
            'aprovacao' => collect(SituacaoAprovacao::cases())
                ->map(fn (SituacaoAprovacao $s): array => ['id' => $s->value, 'nome' => $s->rotulo()]),
        ];
    }
}
