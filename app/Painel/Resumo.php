<?php

namespace App\Painel;

use App\Categorias\Arvore;
use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Pagamento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Os números do painel, para um mês de competência e, se escolhido, um centro de custo.
 *
 * "Gasto" é o valor das despesas da competência que não foram canceladas; as que ainda
 * aguardam valor não somam (são contadas à parte). "Pago" é o que saiu no mês pela data
 * do pagamento, sem os estornados. A situação do dia (a pagar, atrasadas, vencendo) não
 * depende do mês escolhido.
 */
final class Resumo
{
    /** Categorias e centros de custo além deste número se juntam em "Outros". */
    public const MAXIMO_DE_BARRAS = 8;

    public readonly CarbonImmutable $mes;

    public function __construct(?CarbonImmutable $mes = null, public readonly ?int $centroCustoId = null)
    {
        $this->mes = ($mes ?? CarbonImmutable::today())->startOfMonth();
    }

    /**
     * A partir dos filtros da tela, que chegam sem validação.
     *
     * @param  array<string, mixed>|null  $filtros
     */
    public static function dosFiltros(?array $filtros): self
    {
        $mes = $filtros['mes'] ?? null;
        $centro = $filtros['centro_custo_id'] ?? null;

        return new self(
            is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) ? CarbonImmutable::createFromFormat('!Y-m', $mes) : null,
            is_numeric($centro) ? (int) $centro : null,
        );
    }

    /**
     * Os 24 meses até o seguinte ao atual, do mais novo para o mais antigo ("2026-12" => "dezembro de 2026").
     *
     * @return array<string, string>
     */
    public static function opcoesDeMes(): array
    {
        $opcoes = [];
        $mes = CarbonImmutable::today()->startOfMonth()->addMonth();

        for ($i = 0; $i < 24; $i++, $mes = $mes->subMonth()) {
            $opcoes[$mes->format('Y-m')] = self::nomeDoMes($mes);
        }

        return $opcoes;
    }

    public static function nomeDoMes(CarbonImmutable $mes): string
    {
        return $mes->locale('pt_BR')->translatedFormat('F \d\e Y');
    }

    /**
     * "12% a mais que o mês anterior", sem juízo: gastar mais não é bom nem ruim por si.
     */
    public static function comparacao(int $atual, int $anterior): string
    {
        if ($anterior === 0) {
            return 'Sem gasto no mês anterior para comparar';
        }

        $variacao = (int) round(($atual - $anterior) / $anterior * 100);

        return match (true) {
            $variacao > 0 => "{$variacao}% a mais que o mês anterior",
            $variacao < 0 => abs($variacao).'% a menos que o mês anterior',
            default => 'Igual ao mês anterior',
        };
    }

    /**
     * @return Builder<Despesa>
     */
    private function despesas(): Builder
    {
        return Despesa::query()->when($this->centroCustoId, fn (Builder $query, int $id) => $query->where('centro_custo_id', $id));
    }

    /**
     * @param  Builder<Despesa>  $query
     * @return array{quantidade: int, total: int}
     */
    private static function contar(Builder $query): array
    {
        $linha = $query->toBase()->selectRaw('count(*) as quantidade, coalesce(sum(valor_centavos), 0) as total')->first();

        return ['quantidade' => (int) $linha->quantidade, 'total' => (int) $linha->total];
    }

    /**
     * Despesas a pagar (com valor), vencidas ou não.
     *
     * @return array{quantidade: int, total: int}
     */
    public function aPagar(): array
    {
        return self::contar($this->despesas()->where('situacao', SituacaoDespesa::APagar));
    }

    /**
     * @return array{quantidade: int, total: int}
     */
    public function atrasadas(): array
    {
        return self::contar($this->despesas()->atrasadas());
    }

    /**
     * A pagar com vencimento de hoje até daqui a $dias dias.
     *
     * @return array{quantidade: int, total: int}
     */
    public function vencendo(int $dias = 7): array
    {
        return self::contar($this->despesas()
            ->where('situacao', SituacaoDespesa::APagar)
            ->whereDate('vencimento', '>=', today())
            ->whereDate('vencimento', '<=', today()->addDays($dias)));
    }

    public function aguardandoValor(): int
    {
        return $this->despesas()->where('situacao', SituacaoDespesa::AguardandoValor)->count();
    }

    public function faturasParaConferir(): int
    {
        return FaturaRecebida::query()->whereIn('situacao', [SituacaoFatura::ParaConferir, SituacaoFatura::Falha])->count();
    }

    /**
     * Gasto e despesas ainda sem valor na competência (por padrão, o mês escolhido).
     *
     * @return array{total: int, sem_valor: int}
     */
    public function gastoNaCompetencia(?CarbonImmutable $mes = null): array
    {
        $mes ??= $this->mes;
        $linha = $this->despesas()
            ->whereDate('competencia', $mes->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->toBase()
            ->selectRaw('coalesce(sum(valor_centavos), 0) as total, sum(case when valor_centavos is null then 1 else 0 end) as sem_valor')
            ->first();

        return ['total' => (int) $linha->total, 'sem_valor' => (int) $linha->sem_valor];
    }

    /**
     * Pagamentos válidos com data no mês escolhido.
     */
    public function pagoNoMes(): int
    {
        return (int) Pagamento::query()
            ->whereNull('estornado_em')
            ->whereDate('pago_em', '>=', $this->mes->toDateString())
            ->whereDate('pago_em', '<=', $this->mes->endOfMonth()->toDateString())
            ->when($this->centroCustoId, fn (Builder $query, int $id) => $query->whereHas('despesa', fn (Builder $q) => $q->where('centro_custo_id', $id)))
            ->sum('valor_centavos');
    }

    /**
     * Gasto por competência nos $meses meses até o escolhido, em ordem ("2026-12" => centavos).
     *
     * @return array<string, int>
     */
    public function gastoPorMes(int $meses = 12): array
    {
        $inicio = $this->mes->subMonths($meses - 1);
        $totais = $this->despesas()
            ->whereDate('competencia', '>=', $inicio->toDateString())
            ->whereDate('competencia', '<=', $this->mes->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->toBase()
            ->selectRaw('competencia, coalesce(sum(valor_centavos), 0) as total')
            ->groupBy('competencia')
            ->get()
            ->mapWithKeys(fn (object $linha) => [substr((string) $linha->competencia, 0, 7) => (int) $linha->total]);

        $serie = [];

        for ($mes = $inicio; $mes->lte($this->mes); $mes = $mes->addMonth()) {
            $serie[$mes->format('Y-m')] = $totais[$mes->format('Y-m')] ?? 0;
        }

        return $serie;
    }

    /**
     * Gasto da competência por categoria de cima (subcategorias, em qualquer nível, somam nela), do maior para o menor.
     *
     * @return array<string, int>
     */
    public function porCategoria(): array
    {
        $porCategoria = $this->somaDaCompetenciaPor('categoria_id');
        $arvore = Arvore::carregar();
        $totais = [];

        foreach ($porCategoria as $id => $total) {
            $nome = $id && $arvore->existe((int) $id) ? $arvore->nome($arvore->raiz((int) $id)) : 'Sem categoria';
            $totais[$nome] = ($totais[$nome] ?? 0) + $total;
        }

        return self::ordenar($totais, 'Outras categorias');
    }

    /**
     * Gasto da competência por centro de custo, do maior para o menor.
     *
     * @return array<string, int>
     */
    public function porCentroDeCusto(): array
    {
        $porCentro = $this->somaDaCompetenciaPor('centro_custo_id');
        $nomes = CentroCusto::query()->whereIn('id', array_keys($porCentro))->pluck('nome', 'id');
        $totais = [];

        foreach ($porCentro as $id => $total) {
            $nome = $nomes[$id] ?? 'Sem centro de custo';
            $totais[$nome] = ($totais[$nome] ?? 0) + $total;
        }

        return self::ordenar($totais, 'Outros centros');
    }

    /**
     * @return array<int|string, int>
     */
    private function somaDaCompetenciaPor(string $coluna): array
    {
        return $this->despesas()
            ->whereDate('competencia', $this->mes->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->whereNotNull('valor_centavos')
            ->toBase()
            ->selectRaw("{$coluna} as chave, sum(valor_centavos) as total")
            ->groupBy($coluna)
            ->get()
            ->mapWithKeys(fn (object $linha) => [(string) $linha->chave => (int) $linha->total])
            ->all();
    }

    /**
     * Do maior para o menor; o que passar do limite de barras vira uma barra só, no fim.
     *
     * @param  array<string, int>  $totais
     * @return array<string, int>
     */
    private static function ordenar(array $totais, string $restante): array
    {
        $totais = array_filter($totais, fn (int $total) => $total > 0);
        arsort($totais);

        if (count($totais) <= self::MAXIMO_DE_BARRAS) {
            return $totais;
        }

        $principais = array_slice($totais, 0, self::MAXIMO_DE_BARRAS - 1, true);
        $principais[$restante] = array_sum(array_slice($totais, self::MAXIMO_DE_BARRAS - 1));

        return $principais;
    }
}
