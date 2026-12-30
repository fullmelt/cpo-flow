<?php

namespace App\Painel;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Pagamento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indicadores de desempenho do processo, para um mês e, se escolhido, um centro de custo: quanto a aprovação demora,
 * quanto se paga no prazo, quanto o atraso custou e quanto o sistema faz sozinho. Contam só os números; a tela
 * escreve as porcentagens.
 *
 * Mês de cada número: aprovação pela data da decisão, pagamento pela data do pagamento, fatura pela data em que foi
 * lançada e despesa pela competência.
 */
final class Desempenho
{
    /** Despesa esperando aprovação há mais que isto conta como parada. */
    public const HORAS_PARADA = 24;

    public readonly CarbonImmutable $mes;

    public function __construct(?CarbonImmutable $mes = null, public readonly ?int $centroCustoId = null)
    {
        $this->mes = ($mes ?? CarbonImmutable::today())->startOfMonth();
    }

    public static function do(Resumo $resumo): self
    {
        return new self($resumo->mes, $resumo->centroCustoId);
    }

    /**
     * Aprovadas no mês (manuais e automáticas), mediana em horas entre pedir e aprovar (só as manuais) e as que
     * estão paradas agora, esperando há mais de HORAS_PARADA.
     *
     * @return array{aprovadas: int, automaticas: int, medianaHoras: ?float, paradas: int}
     */
    public function aprovacao(): array
    {
        $aprovadas = $this->despesas()
            ->where('aprovacao', SituacaoAprovacao::Aprovada)
            ->whereBetween('aprovacao_em', [$this->mes, $this->mes->endOfMonth()])
            ->get(['id', 'aprovacao_automatica', 'aprovacao_pedida_em', 'aprovacao_em']);

        $horas = $aprovadas
            ->filter(fn (Despesa $d): bool => ! $d->aprovacao_automatica && $d->aprovacao_pedida_em !== null)
            ->map(fn (Despesa $d): float => max(0, $d->aprovacao_pedida_em->diffInMinutes($d->aprovacao_em)) / 60)
            ->sort()
            ->values()
            ->all();

        $limite = now()->subHours(self::HORAS_PARADA);
        $paradas = $this->despesas()
            ->paraAprovar()
            ->where(fn (Builder $q) => $q->where('aprovacao_pedida_em', '<=', $limite)
                ->orWhere(fn (Builder $q) => $q->whereNull('aprovacao_pedida_em')->where('updated_at', '<=', $limite)))
            ->count();

        return [
            'aprovadas' => $aprovadas->count(),
            'automaticas' => $aprovadas->where('aprovacao_automatica', true)->count(),
            'medianaHoras' => self::mediana($horas),
            'paradas' => $paradas,
        ];
    }

    /**
     * Pagamentos do mês (sem estornos): quantos, quantos até o vencimento e o que se pagou a mais nos atrasados
     * (pago menos o valor da despesa, quando positivo: juros, multa ou correção).
     *
     * @return array{pagos: int, noPrazo: int, atrasados: int, acrescimos: int}
     */
    public function pagamentos(): array
    {
        $linhas = $this->linhasDePagamento($this->mes, $this->mes->endOfMonth());
        $atrasados = array_filter($linhas, fn (array $l): bool => $l['atrasado']);

        return [
            'pagos' => count($linhas),
            'noPrazo' => count($linhas) - count($atrasados),
            'atrasados' => count($atrasados),
            'acrescimos' => array_sum(array_column($atrasados, 'acrescimo')),
        ];
    }

    /**
     * Acréscimos por atraso nos $meses meses até o escolhido, em ordem ("2026-12" => centavos).
     *
     * @return array<string, int>
     */
    public function acrescimosPorMes(int $meses = 12): array
    {
        $inicio = $this->mes->subMonths($meses - 1);
        $porMes = [];

        for ($mes = $inicio; $mes <= $this->mes; $mes = $mes->addMonth()) {
            $porMes[$mes->format('Y-m')] = 0;
        }

        foreach ($this->linhasDePagamento($inicio, $this->mes->endOfMonth()) as $linha) {
            $porMes[$linha['mes']] += $linha['acrescimo'];
        }

        return $porMes;
    }

    /**
     * Faturas lançadas no mês e quantas o sistema lançou sozinho, sem ninguém conferir.
     *
     * @return array{lancadas: int, semConferencia: int}
     */
    public function faturas(): array
    {
        $linha = FaturaRecebida::query()
            ->where('situacao', SituacaoFatura::Lancada)
            ->whereBetween('resolvida_em', [$this->mes, $this->mes->endOfMonth()])
            ->when($this->centroCustoId, fn (Builder $q, int $id) => $q->whereHas('despesa', fn (Builder $d) => $d->where('centro_custo_id', $id)))
            ->toBase()
            ->selectRaw('count(*) as lancadas, sum(case when resolvida_por is null then 1 else 0 end) as sem_conferencia')
            ->first();

        return ['lancadas' => (int) $linha->lancadas, 'semConferencia' => (int) $linha->sem_conferencia];
    }

    /**
     * Despesas da competência (sem as canceladas) e quantas o sistema criou sozinho (recorrência, fatura, integração).
     *
     * @return array{despesas: int, peloSistema: int}
     */
    public function lancamentos(): array
    {
        $linha = $this->despesas()
            ->whereDate('competencia', $this->mes->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->toBase()
            ->selectRaw('count(*) as despesas, sum(case when criado_por is null then 1 else 0 end) as pelo_sistema')
            ->first();

        return ['despesas' => (int) $linha->despesas, 'peloSistema' => (int) $linha->pelo_sistema];
    }

    /**
     * @param  list<float>  $ordenados
     */
    public static function mediana(array $ordenados): ?float
    {
        $n = count($ordenados);

        if ($n === 0) {
            return null;
        }

        $meio = intdiv($n, 2);

        return round($n % 2 ? $ordenados[$meio] : ($ordenados[$meio - 1] + $ordenados[$meio]) / 2, 1);
    }

    /**
     * @return Builder<Despesa>
     */
    private function despesas(): Builder
    {
        return Despesa::query()->when($this->centroCustoId, fn (Builder $q, int $id) => $q->where('centro_custo_id', $id));
    }

    /**
     * @return list<array{mes: string, atrasado: bool, acrescimo: int}>
     */
    private function linhasDePagamento(CarbonImmutable $de, CarbonImmutable $ate): array
    {
        return Pagamento::query()
            ->join('despesas', 'despesas.id', '=', 'pagamentos.despesa_id')
            ->whereNull('pagamentos.estornado_em')
            ->whereDate('pagamentos.pago_em', '>=', $de->toDateString())
            ->whereDate('pagamentos.pago_em', '<=', $ate->toDateString())
            ->when($this->centroCustoId, fn (Builder $q, int $id) => $q->where('despesas.centro_custo_id', $id))
            ->toBase()
            ->get(['pagamentos.pago_em', 'pagamentos.valor_centavos as pago', 'despesas.vencimento', 'despesas.valor_centavos as previsto'])
            ->map(function (object $l): array {
                $pagoEm = substr((string) $l->pago_em, 0, 10);
                $atrasado = $pagoEm > substr((string) $l->vencimento, 0, 10);

                return [
                    'mes' => substr($pagoEm, 0, 7),
                    'atrasado' => $atrasado,
                    'acrescimo' => $atrasado && $l->previsto !== null ? max(0, (int) $l->pago - (int) $l->previsto) : 0,
                ];
            })
            ->all();
    }
}
