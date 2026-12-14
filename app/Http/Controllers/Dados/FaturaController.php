<?php

namespace App\Http\Controllers\Dados;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Exceptions\OperacaoInvalida;
use App\Faturas\ReceptorDeFaturas;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Http\Controllers\Controller;
use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\GoogleDrive\GoogleDrive;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Rules\CadastroAtivo;
use App\Support\Arquivos;
use App\Support\Dinheiro;
use App\Support\Documento;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Tela de faturas recebidas (PDFs do Drive lidos pelo Claude). A decisão de
 * lançar sozinho ou mandar para conferência é do FaturaRecebida; aqui a pessoa
 * confere: lança numa despesa que já existe, cria uma nova, lê de novo ou descarta.
 */
class FaturaController extends Controller
{
    /** Faturas já resolvidas que a tela carrega (as pendentes vêm todas). */
    public const RESOLVIDAS_NA_TELA = 300;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FaturaRecebida::class);
        $usuario = $request->user();

        $pendentes = FaturaRecebida::query()->pendentes()->pluck('id');
        $outras = FaturaRecebida::query()
            ->whereNotIn('id', $pendentes)
            ->latest('id')
            ->limit(self::RESOLVIDAS_NA_TELA)
            ->pluck('id');

        $faturas = FaturaRecebida::query()
            ->with(['despesa', 'fornecedor', 'resolvedor'])
            ->whereIn('id', $pendentes->merge($outras))
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'faturas' => $faturas->map(fn (FaturaRecebida $f): array => $this->json($f, $usuario))->values(),
            'limite' => self::RESOLVIDAS_NA_TELA,
            'pode' => ['buscar' => $usuario->can('buscar', FaturaRecebida::class)],
        ]);
    }

    /**
     * Despesas em aberto para "Lançar em despesa": as do fornecedor da fatura e as
     * que aguardam valor primeiro.
     */
    public function despesasEmAberto(FaturaRecebida $fatura): JsonResponse
    {
        $this->authorize('conferir', $fatura);

        $despesas = Despesa::query()
            ->emAberto()
            ->with('fornecedor')
            ->orderBy('vencimento')
            ->limit(500)
            ->get()
            ->sortBy(fn (Despesa $despesa): array => [
                $fatura->fornecedor_id !== null && $despesa->fornecedor_id === $fatura->fornecedor_id ? 0 : 1,
                $despesa->situacao === SituacaoDespesa::AguardandoValor ? 0 : 1,
                $despesa->vencimento->toDateString(),
            ])
            ->map(fn (Despesa $despesa): array => [
                'id' => $despesa->id,
                'nome' => implode(' · ', array_filter([
                    $despesa->descricao,
                    $despesa->fornecedor?->nome,
                    'vence '.$despesa->vencimento->format('d/m/Y'),
                    $despesa->valor_centavos === null ? 'aguardando valor' : Dinheiro::formatar($despesa->valor_centavos),
                ])),
            ])
            ->values();

        return response()->json(['despesas' => $despesas]);
    }

    public function lancar(Request $request, FaturaRecebida $fatura): JsonResponse
    {
        $this->authorize('conferir', $fatura);

        $dados = $request->validate([
            'despesaId' => ['required', 'integer', 'exists:despesas,id'],
            'valor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'vencimento' => ['required', 'date_format:Y-m-d'],
        ], [
            'despesaId.required' => 'Escolha a despesa.',
            'despesaId.exists' => 'Despesa não encontrada. Recarregue a página.',
            'valor.*' => 'Informe o valor da fatura.',
            'vencimento.*' => 'Informe o vencimento.',
        ]);

        $fatura->lancarEm(
            Despesa::findOrFail($dados['despesaId']),
            (int) $dados['valor'],
            Carbon::parse($dados['vencimento']),
            $request->user()->getKey(),
        );

        return $this->resposta($request, $fatura);
    }

    public function criarDespesa(Request $request, FaturaRecebida $fatura): JsonResponse
    {
        $this->authorize('conferir', $fatura);

        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:255'],
            'fornecedorId' => ['nullable', 'integer', new CadastroAtivo(Fornecedor::class, $fatura->fornecedor_id)],
            'categoriaId' => ['required', 'integer', new CadastroAtivo(Categoria::class, null, 'Categoria não encontrada ou desativada.')],
            'centroCustoId' => ['nullable', 'integer', new CadastroAtivo(CentroCusto::class)],
            'valor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'vencimento' => ['required', 'date_format:Y-m-d'],
            'competencia' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'descricao.required' => 'Informe a descrição.',
            'categoriaId.required' => 'Escolha a categoria.',
            'valor.*' => 'Informe o valor da fatura.',
            'vencimento.*' => 'Informe o vencimento.',
            'competencia.regex' => 'Mês de competência inválido.',
        ]);

        $despesa = $fatura->criarDespesa([
            'descricao' => $dados['descricao'],
            'fornecedor_id' => $dados['fornecedorId'] ?? null,
            'categoria_id' => $dados['categoriaId'],
            'centro_custo_id' => $dados['centroCustoId'] ?? null,
            'valor_centavos' => (int) $dados['valor'],
            'vencimento' => $dados['vencimento'],
            'competencia' => filled($dados['competencia'] ?? null) ? $dados['competencia'].'-01' : null,
        ], $request->user()->getKey());

        return $this->resposta($request, $fatura, ['despesaCriada' => [
            'id' => $despesa->id,
            'mes' => $despesa->vencimento->format('Y-m'),
        ]]);
    }

    public function descartar(Request $request, FaturaRecebida $fatura): JsonResponse
    {
        $this->authorize('conferir', $fatura);

        $motivo = $request->validate(
            ['motivo' => ['required', 'string', 'max:1000']],
            ['motivo.*' => 'Informe o motivo.'],
        )['motivo'];

        $fatura->descartar(trim($motivo), $request->user()->getKey());

        return $this->resposta($request, $fatura);
    }

    /**
     * Lê o PDF de novo (chama o Claude): depois de uma falha, de cadastrar o CNPJ
     * no fornecedor ou de criar a despesa aguardando valor.
     */
    public function lerDeNovo(Request $request, FaturaRecebida $fatura): JsonResponse
    {
        $this->authorize('conferir', $fatura);

        $fatura->lerDeNovo();

        return $this->resposta($request, $fatura);
    }

    /**
     * Confere a pasta do Drive agora, sem esperar a rotina de hora em hora.
     */
    public function buscar(ReceptorDeFaturas $receptor): JsonResponse
    {
        $this->authorize('buscar', FaturaRecebida::class);

        try {
            $resultado = $receptor->buscarNoDrive();
        } catch (OperacaoInvalida|FalhaNaIntegracao $erro) {
            return response()->json(['message' => $erro->getMessage()], 422);
        }

        $linhas = [
            $resultado['novas'] === 0 ? ReceptorDeFaturas::descrever($resultado) : GoogleDrive::descreverIgnorados($resultado),
            ...$resultado['erros'],
        ];

        return response()->json([
            'novas' => $resultado['novas'],
            'titulo' => $resultado['novas'] === 0 ? 'Nenhuma fatura nova' : "Faturas novas: {$resultado['novas']}",
            'texto' => implode("\n", array_filter($linhas)),
            'atencao' => $resultado['novas'] === 0 || $resultado['erros'] !== [],
        ]);
    }

    public function pdf(FaturaRecebida $fatura): RedirectResponse
    {
        $this->authorize('view', $fatura);
        abort_if($fatura->caminho === null, 404);

        return redirect()->away(Arquivos::link($fatura->caminho));
    }

    /**
     * @param  array<string, mixed>  $extras
     */
    private function resposta(Request $request, FaturaRecebida $fatura, array $extras = []): JsonResponse
    {
        $fatura->refresh()->load(['despesa', 'fornecedor', 'resolvedor']);

        return response()->json([...$this->json($fatura, $request->user()), ...$extras]);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(FaturaRecebida $f, $usuario): array
    {
        $fornecedor = $f->fornecedor?->nome ?? $f->fornecedor_nome;

        return [
            'id' => $f->id,
            'arquivo' => $f->nome_arquivo,
            'situacao' => $f->situacao->value,
            'situacaoRotulo' => $f->situacao->rotulo(),
            'pendente' => $f->situacao->pendente(),
            'motivo' => $f->motivo,
            'rotuloMotivo' => match ($f->situacao) {
                SituacaoFatura::Descartada => 'Motivo do descarte',
                SituacaoFatura::Falha => 'O que deu errado',
                default => 'Por que precisa de conferência',
            },
            'recebidaEm' => $f->created_at?->format('d/m/Y H:i'),
            'resolvidaEm' => $f->resolvida_em?->format('d/m/Y H:i'),
            'resolvidaPor' => $f->resolvida_em === null ? null
                : ($f->resolvida_por === null ? 'pelo sistema' : 'por '.($f->resolvedor?->name ?? 'usuário removido')),
            'lida' => $f->lida_em !== null,
            'resumo' => $f->resumoDaLeitura(),
            'fornecedorNome' => $f->fornecedor_nome,
            'fornecedorDocumento' => $f->fornecedor_documento ? Documento::formatar($f->fornecedor_documento) : null,
            'fornecedorId' => $f->fornecedor_id,
            'fornecedorCadastro' => $f->fornecedor?->nome,
            'valor' => $f->valor_centavos,
            'vencimento' => $f->vencimento?->toDateString(),
            'competencia' => $f->competencia?->format('Y-m'),
            'numeroDocumento' => $f->numero_documento,
            'linhaDigitavel' => $f->linha_digitavel,
            'observacao' => $f->observacao,
            'descricaoSugerida' => trim(($fornecedor ?? 'Fatura').($f->competencia ? ' ('.$f->competencia->format('m/Y').')' : '')),
            'despesa' => $f->despesa ? [
                'id' => $f->despesa->id,
                'descricao' => $f->despesa->descricao,
                'url' => DespesaResource::getUrl('view', ['record' => $f->despesa->id]),
            ] : null,
            'pdf' => $f->caminho ? route('dados.faturas.pdf', $f) : null,
            'pode' => ['conferir' => $usuario->can('conferir', $f)],
        ];
    }
}
