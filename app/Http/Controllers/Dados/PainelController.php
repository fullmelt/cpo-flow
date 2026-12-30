<?php

namespace App\Http\Controllers\Dados;

use App\Despesas\ContasDoMes;
use App\Http\Controllers\Controller;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Painel\Desempenho;
use App\Painel\Resumo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Os números do painel em JSON. As contas ficam em App\Painel\Resumo; aqui só se
 * escolhe o recorte (mês de competência e centro de custo) e se monta a resposta.
 */
class PainelController extends Controller
{
    /** Próximos vencimentos: até quantos dias à frente e quantos mostrar. */
    public const DIAS = 30;

    public const VENCIMENTOS_NA_TELA = 10;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $resumo = Resumo::dosFiltros([
            'mes' => $request->query('mes'),
            'centro_custo_id' => $request->query('centroCustoId'),
        ]);
        $mes = $resumo->mes;
        $gasto = $resumo->gastoNaCompetencia();
        $anterior = $resumo->gastoNaCompetencia($mes->subMonth())['total'];
        $vencendo = $resumo->vencendo();
        $atrasadas = $resumo->atrasadas();
        $podeVerFaturas = $request->user()->can('viewAny', FaturaRecebida::class);

        return response()->json([
            'mes' => $mes->format('Y-m'),
            'nomeDoMes' => Resumo::nomeDoMes($mes),
            'centroCustoId' => $resumo->centroCustoId,
            'meses' => collect(Resumo::opcoesDeMes())
                ->map(fn (string $rotulo, string $valor): array => ['valor' => $valor, 'rotulo' => $rotulo])
                ->values(),
            'centros' => CentroCusto::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (CentroCusto $centro): array => ['id' => $centro->id, 'nome' => $centro->nome]),
            'indicadores' => [
                'aPagar' => $resumo->aPagar(),
                'atrasadas' => $atrasadas,
                'vencendo' => $vencendo + ['ate' => today()->addDays(7)->format('d/m')],
                'gasto' => [
                    'total' => $gasto['total'],
                    'semValor' => $gasto['sem_valor'],
                    'comparacao' => Resumo::comparacao($gasto['total'], $anterior),
                ],
                'pago' => $resumo->pagoNoMes(),
                'aguardandoValor' => $resumo->aguardandoValor(),
                'faturasParaConferir' => $podeVerFaturas ? $resumo->faturasParaConferir() : null,
            ],
            'porMes' => collect($resumo->gastoPorMes())
                ->map(fn (int $total, string $chave): array => [
                    'mes' => $chave,
                    'rotulo' => CarbonImmutable::createFromFormat('!Y-m', $chave)->locale('pt_BR')->translatedFormat('M/y'),
                    'total' => $total,
                ])
                ->values(),
            'porCategoria' => self::barras($resumo->porCategoria()),
            'porCentroDeCusto' => self::barras($resumo->porCentroDeCusto()),
            'vencimentos' => $this->vencimentos($resumo),
            'desempenho' => $this->desempenho(Desempenho::do($resumo), $podeVerFaturas),
            'links' => [
                'atrasadas' => $atrasadas['quantidade'] > 0 ? route('despesas', ['aba' => 'atrasadas']) : null,
                'faturas' => $podeVerFaturas ? route('faturas') : null,
            ],
        ]);
    }

    /**
     * @param  array<string, int>  $totais
     * @return list<array{nome: string, total: int}>
     */
    private static function barras(array $totais): array
    {
        $barras = [];

        foreach ($totais as $nome => $total) {
            $barras[] = ['nome' => (string) $nome, 'total' => $total];
        }

        return $barras;
    }

    /**
     * @return array<string, mixed>
     */
    private function desempenho(Desempenho $desempenho, bool $podeVerFaturas): array
    {
        return [
            'aprovacao' => $desempenho->aprovacao() + ['horasParada' => Desempenho::HORAS_PARADA],
            'pagamentos' => $desempenho->pagamentos(),
            'acrescimosPorMes' => collect($desempenho->acrescimosPorMes())
                ->map(fn (int $total, string $chave): array => [
                    'mes' => $chave,
                    'rotulo' => CarbonImmutable::createFromFormat('!Y-m', $chave)->locale('pt_BR')->translatedFormat('M/y'),
                    'total' => $total,
                ])
                ->values(),
            'faturas' => $podeVerFaturas ? $desempenho->faturas() : null,
            'lancamentos' => $desempenho->lancamentos(),
            'links' => [
                'aprovacoes' => request()->user()->can('despesas.aprovar') ? route('aprovacoes') : null,
            ],
        ];
    }

    /**
     * Em aberto com vencimento nos próximos dias, as atrasadas primeiro (vencimento mais antigo no topo).
     *
     * @return array{dias: int, total: int, lista: list<array<string, mixed>>}
     */
    private function vencimentos(Resumo $resumo): array
    {
        $consulta = Despesa::query()
            ->emAberto()
            ->whereDate('vencimento', '<=', today()->addDays(self::DIAS))
            ->when($resumo->centroCustoId, fn (Builder $query, int $id) => $query->where('centro_custo_id', $id));

        $total = (clone $consulta)->count();
        $lista = $consulta->with('fornecedor')->orderBy('vencimento')->orderBy('id')->limit(self::VENCIMENTOS_NA_TELA)->get()
            ->map(function (Despesa $despesa): array {
                $situacao = ContasDoMes::situacao($despesa);

                return [
                    'id' => $despesa->id,
                    'descricao' => $despesa->descricao,
                    'fornecedor' => $despesa->fornecedor?->nome,
                    'valor' => $despesa->valor_centavos,
                    'vencimento' => $despesa->vencimento->toDateString(),
                    'situacao' => $situacao['chave'],
                    'situacaoRotulo' => $situacao['rotulo'],
                    'url' => route('inicio', ['mes' => $despesa->vencimento->format('Y-m')]),
                ];
            })
            ->all();

        return ['dias' => self::DIAS, 'total' => $total, 'lista' => $lista];
    }
}
