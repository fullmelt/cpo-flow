<?php

namespace App\Relatorios;

use App\Categorias\Arvore;
use App\Enums\SituacaoDespesa;
use App\Exportacao\Coluna;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Pagamento;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Relatório mês a mês: uma linha por categoria, fornecedor, centro de custo ou
 * conta, uma coluna por mês e o total.
 *
 * Base "competencia" soma o gasto como o painel: despesas não canceladas, com
 * valor, pelo mês de competência (as que aguardam valor são contadas à parte).
 * Base "pagamento" soma os pagamentos válidos (sem os estornados) pela data em que
 * foram pagos. Conta de pagamento só existe no pago.
 */
final class Relatorio
{
    public const AGRUPAMENTOS = [
        'categoria' => 'Categoria',
        'subcategoria' => 'Categoria e subcategorias',
        'fornecedor' => 'Fornecedor',
        'centro' => 'Centro de custo',
        'conta' => 'Conta de pagamento',
    ];

    public const BASES = [
        'competencia' => 'Gasto por competência',
        'pagamento' => 'Pago, pela data do pagamento',
    ];

    public const MAXIMO_DE_MESES = 24;

    /** @var ?list<array{nome: string, valores: list<int>, total: int}> */
    private ?array $linhas = null;

    private function __construct(
        public readonly string $agrupar,
        public readonly string $base,
        public readonly CarbonImmutable $de,
        public readonly CarbonImmutable $ate,
    ) {}

    /**
     * A partir dos parâmetros da tela, que chegam sem validação. Sem período: os 12 meses até o atual.
     *
     * @param  array<string, mixed>  $parametros  agrupar, base, de, ate (AAAA-MM)
     */
    public static function dosParametros(array $parametros): self
    {
        $mes = fn (string $chave): ?CarbonImmutable => is_string($parametros[$chave] ?? null)
            && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $parametros[$chave])
                ? CarbonImmutable::createFromFormat('!Y-m', $parametros[$chave])
                : null;

        $agrupar = array_key_exists((string) ($parametros['agrupar'] ?? ''), self::AGRUPAMENTOS) ? $parametros['agrupar'] : 'categoria';
        $base = array_key_exists((string) ($parametros['base'] ?? ''), self::BASES) ? $parametros['base'] : 'competencia';

        if ($agrupar === 'conta') {
            $base = 'pagamento';
        }

        $ate = $mes('ate') ?? CarbonImmutable::today()->startOfMonth();
        $de = $mes('de') ?? $ate->subMonths(11);

        if ($de->gt($ate)) {
            [$de, $ate] = [$ate, $de];
        }

        // Período grande demais: fica com os últimos meses até o "até".
        if ($de->diffInMonths($ate) >= self::MAXIMO_DE_MESES) {
            $de = $ate->subMonths(self::MAXIMO_DE_MESES - 1);
        }

        return new self($agrupar, $base, $de, $ate);
    }

    /**
     * @return list<CarbonImmutable>
     */
    public function meses(): array
    {
        $meses = [];

        for ($mes = $this->de; $mes->lte($this->ate); $mes = $mes->addMonth()) {
            $meses[] = $mes;
        }

        return $meses;
    }

    /**
     * Do maior total para o menor (empate pelo nome).
     *
     * @return list<array{nome: string, valores: list<int>, total: int}>
     */
    public function linhas(): array
    {
        if ($this->linhas !== null) {
            return $this->linhas;
        }

        $posicao = array_flip(array_map(fn (CarbonImmutable $m) => $m->format('Y-m'), $this->meses()));
        $porChave = [];

        foreach ($this->somas() as [$chave, $data, $centavos]) {
            $indice = $posicao[substr((string) $data, 0, 7)] ?? null;

            if ($indice === null) {
                continue;
            }

            $porChave[$chave] ??= array_fill(0, count($posicao), 0);
            $porChave[$chave][$indice] += $centavos;
        }

        $nomes = $this->nomes(array_keys($porChave));
        $linhas = [];

        // Chaves diferentes podem ter o mesmo nome (subcategorias somam na de cima, por exemplo).
        foreach ($porChave as $chave => $valores) {
            $nome = $nomes[$chave];

            if (isset($linhas[$nome])) {
                $linhas[$nome] = array_map(fn (int $a, int $b) => $a + $b, $linhas[$nome], $valores);
            } else {
                $linhas[$nome] = $valores;
            }
        }

        $resultado = [];

        foreach ($linhas as $nome => $valores) {
            $resultado[] = ['nome' => (string) $nome, 'valores' => $valores, 'total' => array_sum($valores)];
        }

        usort($resultado, fn (array $a, array $b) => [$b['total'], $a['nome']] <=> [$a['total'], $b['nome']]);

        return $this->linhas = $resultado;
    }

    /**
     * @return list<int>
     */
    public function totaisPorMes(): array
    {
        $totais = array_fill(0, count($this->meses()), 0);

        foreach ($this->linhas() as $linha) {
            foreach ($linha['valores'] as $i => $valor) {
                $totais[$i] += $valor;
            }
        }

        return $totais;
    }

    public function total(): int
    {
        return array_sum($this->totaisPorMes());
    }

    /** Despesas do período (competência) que ainda aguardam valor e por isso não somam. */
    public function semValor(): int
    {
        if ($this->base !== 'competencia') {
            return 0;
        }

        return Despesa::query()
            ->whereDate('competencia', '>=', $this->de->toDateString())
            ->whereDate('competencia', '<=', $this->ate->endOfMonth()->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->whereNull('valor_centavos')
            ->count();
    }

    public function titulo(): string
    {
        return self::BASES[$this->base].' por '.mb_strtolower(self::AGRUPAMENTOS[$this->agrupar])
            .', '.self::rotuloDoMes($this->de).' a '.self::rotuloDoMes($this->ate);
    }

    /** "2026-12" => "dez/26" */
    public static function rotuloDoMes(CarbonImmutable $mes): string
    {
        $nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

        return $nomes[$mes->month - 1].'/'.$mes->format('y');
    }

    /**
     * Meses que a tela oferece: 36 para trás até o seguinte ao atual, do mais novo para o mais antigo.
     *
     * @return list<array{valor: string, rotulo: string}>
     */
    public static function opcoesDeMes(): array
    {
        $opcoes = [];
        $mes = CarbonImmutable::today()->startOfMonth()->addMonth();

        for ($i = 0; $i < 37; $i++, $mes = $mes->subMonth()) {
            $opcoes[] = ['valor' => $mes->format('Y-m'), 'rotulo' => self::rotuloDoMes($mes)];
        }

        return $opcoes;
    }

    /**
     * @return list<Coluna>
     */
    public function colunas(): array
    {
        return [
            Coluna::texto(self::AGRUPAMENTOS[$this->agrupar], 36),
            ...array_map(fn (CarbonImmutable $mes) => Coluna::dinheiro($mes->format('m/Y'), 13), $this->meses()),
            Coluna::dinheiro('Total', 15),
        ];
    }

    /**
     * Linhas da planilha: uma por grupo e a de total no fim.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function linhasDaPlanilha(): Generator
    {
        foreach ($this->linhas() as $linha) {
            yield [$linha['nome'], ...$linha['valores'], $linha['total']];
        }

        yield ['Total', ...$this->totaisPorMes(), $this->total()];
    }

    /**
     * O recorte com nomes de tela, para a trilha de ações.
     *
     * @return array<string, string>
     */
    public function recorte(): array
    {
        return [
            'base' => self::BASES[$this->base],
            'agrupado por' => self::AGRUPAMENTOS[$this->agrupar],
            'período' => $this->de->format('m/Y').' a '.$this->ate->format('m/Y'),
        ];
    }

    /**
     * [chave, data (AAAA-MM-DD), centavos] somados no banco por chave e dia/mês.
     *
     * @return iterable<array{0: string, 1: string, 2: int}>
     */
    private function somas(): iterable
    {
        $inicio = $this->de->toDateString();
        $fim = $this->ate->endOfMonth()->toDateString();

        if ($this->base === 'pagamento') {
            $coluna = match ($this->agrupar) {
                'conta' => 'pagamentos.conta_pagamento_id',
                'fornecedor' => 'despesas.fornecedor_id',
                'centro' => 'despesas.centro_custo_id',
                default => 'despesas.categoria_id',
            };

            $consulta = Pagamento::query()
                ->join('despesas', 'despesas.id', '=', 'pagamentos.despesa_id')
                ->whereNull('pagamentos.estornado_em')
                ->whereDate('pagamentos.pago_em', '>=', $inicio)
                ->whereDate('pagamentos.pago_em', '<=', $fim)
                ->toBase()
                ->selectRaw("{$coluna} as chave, pagamentos.pago_em as data, sum(pagamentos.valor_centavos) as total")
                ->groupBy($coluna, 'pagamentos.pago_em');
        } else {
            $coluna = match ($this->agrupar) {
                'fornecedor' => 'fornecedor_id',
                'centro' => 'centro_custo_id',
                default => 'categoria_id',
            };

            $consulta = Despesa::query()
                ->whereDate('competencia', '>=', $inicio)
                ->whereDate('competencia', '<=', $fim)
                ->where('situacao', '!=', SituacaoDespesa::Cancelada)
                ->whereNotNull('valor_centavos')
                ->toBase()
                ->selectRaw("{$coluna} as chave, competencia as data, sum(valor_centavos) as total")
                ->groupBy($coluna, 'competencia');
        }

        foreach ($consulta->get() as $linha) {
            yield [(string) $linha->chave, (string) $linha->data, (int) $linha->total];
        }
    }

    /**
     * Nome de tela de cada chave (id do cadastro; vazio = sem cadastro).
     *
     * @param  list<string|int>  $chaves
     * @return array<string, string>
     */
    private function nomes(array $chaves): array
    {
        $ids = array_values(array_filter(array_map('intval', $chaves)));
        $nomes = [];

        if (in_array($this->agrupar, ['categoria', 'subcategoria'], true)) {
            $arvore = Arvore::carregar();

            foreach ($chaves as $chave) {
                $id = (int) $chave;
                $nomes[(string) $chave] = match (true) {
                    ! $id || ! $arvore->existe($id) => 'Sem categoria',
                    $this->agrupar === 'categoria' => $arvore->nome($arvore->raiz($id)),
                    default => $arvore->nomeCompleto($id),
                };
            }

            return $nomes;
        }

        [$cadastro, $vazio] = match ($this->agrupar) {
            'fornecedor' => [Fornecedor::query()->whereKey($ids)->pluck('nome', 'id')->all(), 'Sem fornecedor'],
            'centro' => [CentroCusto::query()->whereKey($ids)->get()->mapWithKeys(fn (CentroCusto $c) => [$c->id => $c->rotulo()])->all(), 'Sem centro de custo'],
            default => [ContaPagamento::query()->whereKey($ids)->pluck('nome', 'id')->all(), 'Sem conta informada'],
        };

        foreach ($chaves as $chave) {
            $nomes[(string) $chave] = $cadastro[(int) $chave] ?? $vazio;
        }

        return $nomes;
    }
}
