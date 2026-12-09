<?php

namespace App\Despesas;

use App\Categorias\Arvore;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Enums\TipoValorRecorrencia;
use App\Models\Despesa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * As contas que vencem num mês, para a tela de despesas: os totais, a
 * quantidade por aba e as despesas agrupadas pela categoria de cima, com uma
 * seção para cada subcategoria dentro do grupo.
 * Canceladas ficam de fora. "Pago" é o valor dos pagamentos (com juros ou
 * desconto); "pendente" é o valor das que ainda não foram pagas.
 */
final class ContasDoMes
{
    public const TODAS = 'todas';

    public const PENDENTES = 'pendentes';

    public const ATRASADAS = 'atrasadas';

    public const PAGAS = 'pagas';

    public const FILTROS = [self::TODAS, self::PENDENTES, self::ATRASADAS, self::PAGAS];

    /** Cores dos grupos, boas no tema claro e no escuro. */
    private const CORES = ['#10B981', '#0EA5E9', '#8B5CF6', '#EC4899', '#F59E0B', '#14B8A6', '#F97316', '#6366F1', '#84CC16', '#F43F5E'];

    public readonly CarbonImmutable $mes;

    /** @var Collection<int, Despesa> */
    private Collection $despesas;

    public function __construct(?CarbonImmutable $mes = null)
    {
        $this->mes = ($mes ?? CarbonImmutable::today())->startOfMonth();

        $this->despesas = Despesa::query()
            ->whereDate('vencimento', '>=', $this->mes->toDateString())
            ->whereDate('vencimento', '<=', $this->mes->endOfMonth()->toDateString())
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->with(['categoria', 'fornecedor', 'recorrencia', 'pagamentoValido'])
            ->orderBy('vencimento')
            ->orderBy('descricao')
            ->get();
    }

    /**
     * "2026-12" da tela; qualquer outra coisa vira o mês atual.
     */
    public static function doTexto(?string $mes): self
    {
        return new self(is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)
            ? CarbonImmutable::createFromFormat('!Y-m', $mes)
            : null);
    }

    public function nomeDoMes(): string
    {
        return ucfirst($this->mes->locale('pt_BR')->translatedFormat('F Y'));
    }

    // Totais

    public function quantidade(): int
    {
        return $this->despesas->count();
    }

    public function quantidadePagas(): int
    {
        return $this->pagas()->count();
    }

    public function totalCentavos(): int
    {
        return $this->pagoCentavos() + $this->pendenteCentavos();
    }

    public function pagoCentavos(): int
    {
        return self::somaPaga($this->pagas());
    }

    public function pendenteCentavos(): int
    {
        return (int) $this->pendentes()->sum('valor_centavos');
    }

    public function atrasadoCentavos(): int
    {
        return (int) $this->atrasadas()->sum('valor_centavos');
    }

    public function quantidadeAtrasadas(): int
    {
        return $this->atrasadas()->count();
    }

    public function quantidadeAguardandoValor(): int
    {
        return $this->despesas->where('situacao', SituacaoDespesa::AguardandoValor)->count();
    }

    public function quantidadeAguardandoAprovacao(): int
    {
        return $this->pendentes()->filter(fn (Despesa $despesa): bool => $despesa->aprovacao === SituacaoAprovacao::Pendente)->count();
    }

    /**
     * Quanto das contas do mês já foi quitado (0 a 100), pela quantidade.
     */
    public function percentualQuitado(): int
    {
        return $this->quantidade() === 0 ? 0 : (int) floor($this->quantidadePagas() * 100 / $this->quantidade());
    }

    /**
     * @return array<string, int> filtro => quantidade
     */
    public function quantidadesPorFiltro(): array
    {
        return [
            self::TODAS => $this->quantidade(),
            self::PENDENTES => $this->pendentes()->count(),
            self::ATRASADAS => $this->quantidadeAtrasadas(),
            self::PAGAS => $this->quantidadePagas(),
        ];
    }

    /**
     * Contas de meses anteriores que continuam atrasadas: não entram nos totais
     * do mês, mas a tela avisa.
     *
     * @return array{quantidade: int, centavos: int}
     */
    public function atrasadasDeMesesAnteriores(): array
    {
        $atrasadas = Despesa::query()->atrasadas()->whereDate('vencimento', '<', $this->mes->toDateString());

        return [
            'quantidade' => (clone $atrasadas)->count(),
            'centavos' => (int) $atrasadas->sum('valor_centavos'),
        ];
    }

    // Grupos

    /**
     * As despesas do filtro, agrupadas pela categoria de cima (as subcategorias, em
     * qualquer nível, entram na dela), em ordem alfabética. Dentro do grupo, as
     * despesas ficam em seções: primeiro as da própria categoria de cima (seção sem
     * nome), depois uma por subcategoria, com o caminho abaixo da de cima
     * ("Software", "Software › Nuvem").
     *
     * @return list<array{nome: string, cor: string, despesas: list<Despesa>, secoes: list<array{nome: ?string, despesas: list<Despesa>, total: int}>, total: int, pago: int, pendente: int, atrasado: int, percentualPago: int}>
     */
    public function grupos(string $filtro = self::TODAS): array
    {
        $despesas = match ($filtro) {
            self::PENDENTES => $this->pendentes(),
            self::ATRASADAS => $this->atrasadas(),
            self::PAGAS => $this->pagas(),
            default => $this->despesas,
        };
        $arvore = $despesas->isEmpty() ? null : Arvore::carregar();
        $raiz = fn (Despesa $despesa): int => $despesa->categoria_id === null ? 0 : $arvore->raiz($despesa->categoria_id);

        return $despesas
            ->groupBy($raiz)
            ->map(function (Collection $doGrupo, int $raizId) use ($arvore): array {
                $pago = self::somaPaga($doGrupo->filter(fn (Despesa $despesa): bool => $despesa->situacao === SituacaoDespesa::Paga));
                $pendente = (int) $doGrupo->filter(fn (Despesa $despesa): bool => $despesa->situacao !== SituacaoDespesa::Paga)->sum('valor_centavos');
                $total = $pago + $pendente;
                $secoes = $this->secoes($doGrupo, $arvore);

                return [
                    'nome' => $raizId === 0 ? 'Sem categoria' : $arvore->nome($raizId),
                    'cor' => self::CORES[$raizId % count(self::CORES)],
                    'despesas' => collect($secoes)->flatMap(fn (array $secao): array => $secao['despesas'])->all(),
                    'secoes' => $secoes,
                    'total' => $total,
                    'pago' => $pago,
                    'pendente' => $pendente,
                    'atrasado' => (int) $doGrupo->filter(fn (Despesa $despesa): bool => $despesa->estaAtrasada())->sum('valor_centavos'),
                    'percentualPago' => $total === 0 ? 0 : (int) round($pago * 100 / $total),
                ];
            })
            ->sortBy(fn (array $grupo): string => mb_strtolower($grupo['nome']))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Despesa>  $doGrupo
     * @return list<array{nome: ?string, despesas: list<Despesa>, total: int}>
     */
    private function secoes(Collection $doGrupo, ?Arvore $arvore): array
    {
        $porCategoria = $doGrupo->groupBy(fn (Despesa $despesa): int => $despesa->categoria_id ?? 0);
        $ordem = $arvore?->emOrdem($porCategoria->keys()->all()) ?? [0];

        return collect($ordem)
            ->map(fn (int $categoriaId): array => [
                'nome' => $categoriaId === 0 ? null : $arvore->abaixoDaRaiz($categoriaId),
                'despesas' => $porCategoria[$categoriaId]->values()->all(),
                'total' => $porCategoria[$categoriaId]->sum(fn (Despesa $despesa): int => self::valorExibido($despesa) ?? 0),
            ])
            ->values()
            ->all();
    }

    // Uma despesa na tela

    /**
     * Situação para a etiqueta da linha.
     *
     * @return array{chave: string, rotulo: string}
     */
    public static function situacao(Despesa $despesa): array
    {
        return match (true) {
            $despesa->situacao === SituacaoDespesa::Paga => ['chave' => 'paga', 'rotulo' => 'Paga'],
            $despesa->aprovacao === SituacaoAprovacao::Recusada => ['chave' => 'recusada', 'rotulo' => 'Recusada'],
            $despesa->aprovacao === SituacaoAprovacao::Pendente => ['chave' => 'aprovacao', 'rotulo' => 'Em aprovação'],
            $despesa->situacao === SituacaoDespesa::AguardandoValor => ['chave' => 'sem-valor', 'rotulo' => 'Sem valor'],
            $despesa->estaAtrasada() => ['chave' => 'atrasada', 'rotulo' => 'Atrasada'],
            default => ['chave' => 'pendente', 'rotulo' => 'Pendente'],
        };
    }

    /**
     * "Fixa", "Variável", "Integração" (recorrências) ou "Avulsa".
     */
    public static function tipo(Despesa $despesa): string
    {
        return match ($despesa->recorrencia?->tipo_valor) {
            TipoValorRecorrencia::Fixo => 'Fixa',
            TipoValorRecorrencia::Variavel => 'Variável',
            TipoValorRecorrencia::Integracao => 'Integração',
            default => 'Avulsa',
        };
    }

    /**
     * O que foi pago, se paga; senão, o valor da despesa.
     */
    public static function valorExibido(Despesa $despesa): ?int
    {
        return $despesa->situacao === SituacaoDespesa::Paga
            ? ($despesa->pagamentoValido?->valor_centavos ?? $despesa->valor_centavos)
            : $despesa->valor_centavos;
    }

    // Recortes

    /**
     * @return Collection<int, Despesa>
     */
    private function pagas(): Collection
    {
        return $this->despesas->where('situacao', SituacaoDespesa::Paga);
    }

    /**
     * @return Collection<int, Despesa>
     */
    private function pendentes(): Collection
    {
        return $this->despesas->filter(fn (Despesa $despesa): bool => $despesa->situacao !== SituacaoDespesa::Paga);
    }

    /**
     * @return Collection<int, Despesa>
     */
    private function atrasadas(): Collection
    {
        return $this->despesas->filter(fn (Despesa $despesa): bool => $despesa->estaAtrasada());
    }

    /**
     * @param  Collection<int, Despesa>  $pagas
     */
    private static function somaPaga(Collection $pagas): int
    {
        return (int) $pagas->sum(fn (Despesa $despesa): int => $despesa->pagamentoValido?->valor_centavos ?? (int) $despesa->valor_centavos);
    }
}
