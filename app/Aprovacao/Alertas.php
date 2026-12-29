<?php

namespace App\Aprovacao;

use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Relatorios\Relatorio;
use App\Support\Boleto;
use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * O que conferir numa despesa em aberto antes de aprovar ou pagar: despesa
 * repetida, valor que subiu em relação à anterior, fornecedor novo e, quando a
 * despesa veio de uma fatura, boleto que não confere (dígito, valor,
 * vencimento, CNPJ, boleto já usado em outra despesa).
 *
 * Tudo calculado na hora, com poucas consultas para uma lista inteira
 * (para()), sem gravar nada. Funciona também com despesa ainda não gravada
 * (da()), para a aprovação automática decidir antes de salvar.
 */
final class Alertas
{
    /** Diferença de vencimento, em dias, para duas despesas iguais parecerem a mesma. */
    public const DIAS_DE_DUPLICIDADE = 5;

    /** Aumento, em %, em relação à despesa anterior que pede atenção. */
    public const AUMENTO_DE_ATENCAO = 10;

    /** Aumento, em %, que já é provável erro. */
    public const AUMENTO_ALTO = 50;

    /** Meses para trás em que se procura a despesa anterior. */
    private const MESES_DE_HISTORICO = 13;

    private const COLUNAS = [
        'id', 'descricao', 'fornecedor_id', 'categoria_id', 'recorrencia_id', 'valor_centavos',
        'vencimento', 'competencia', 'numero_documento', 'situacao',
    ];

    /**
     * Os alertas de uma despesa (gravada ou não).
     *
     * @return list<Alerta>
     */
    public static function da(Despesa $despesa): array
    {
        return self::calcular(collect([$despesa]))[spl_object_id($despesa)] ?? [];
    }

    /**
     * Os alertas de várias despesas, pelo id. Despesa paga ou cancelada não tem alerta.
     *
     * @param  iterable<Despesa>  $despesas
     * @return array<int, list<Alerta>>
     */
    public static function para(iterable $despesas): array
    {
        $lista = collect($despesas);
        $porObjeto = self::calcular($lista);

        return $lista
            ->filter(fn (Despesa $d): bool => $d->getKey() !== null)
            ->mapWithKeys(fn (Despesa $d): array => [$d->getKey() => $porObjeto[spl_object_id($d)] ?? []])
            ->all();
    }

    /**
     * "alto" se algum alerta é alto, "atencao" se algum pede atenção, "ok" sem alertas.
     *
     * @param  list<Alerta>  $alertas
     */
    public static function risco(array $alertas): string
    {
        $niveis = array_map(fn (Alerta $a): string => $a->nivel, $alertas);

        return match (true) {
            in_array(Alerta::ALTO, $niveis, true) => Alerta::ALTO,
            $niveis !== [] => Alerta::ATENCAO,
            default => 'ok',
        };
    }

    /**
     * @param  Collection<int, Despesa>  $despesas
     * @return array<int, list<Alerta>> pelo spl_object_id
     */
    private static function calcular(Collection $despesas): array
    {
        $abertas = $despesas->filter(fn (Despesa $d): bool => ! ($d->situacao?->encerrada() ?? false))->values();

        if ($abertas->isEmpty()) {
            return [];
        }

        $vizinhas = self::vizinhas($abertas);
        $faturas = self::faturas($abertas, $vizinhas);
        $quantasPorFornecedor = self::quantasPorFornecedor($abertas);
        $fornecedores = Fornecedor::query()
            ->whereIn('id', $abertas->pluck('fornecedor_id')->filter()->unique())
            ->get(['id', 'documento'])
            ->keyBy('id');

        $resultado = [];

        foreach ($abertas as $despesa) {
            $alertas = [
                ...self::repetida($despesa, $vizinhas, $faturas),
                ...self::aumento($despesa, $vizinhas),
                ...self::fornecedorNovo($despesa, $quantasPorFornecedor),
                ...self::boleto($despesa, $faturas, $fornecedores),
            ];

            if ($alertas !== []) {
                $resultado[spl_object_id($despesa)] = $alertas;
            }
        }

        return $resultado;
    }

    /**
     * As outras despesas (não canceladas) dos mesmos fornecedores ou recorrências, no período que importa.
     *
     * @param  Collection<int, Despesa>  $abertas
     * @return Collection<int, Despesa>
     */
    private static function vizinhas(Collection $abertas): Collection
    {
        $fornecedores = $abertas->pluck('fornecedor_id')->filter()->unique()->values();
        $recorrencias = $abertas->pluck('recorrencia_id')->filter()->unique()->values();

        if ($fornecedores->isEmpty() && $recorrencias->isEmpty()) {
            return collect();
        }

        $desde = $abertas
            ->map(fn (Despesa $d): CarbonImmutable => CarbonImmutable::parse($d->competencia ?? $d->vencimento)->startOfMonth())
            ->min()
            ->subMonths(self::MESES_DE_HISTORICO);

        return Despesa::query()
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->where(fn (Builder $q) => $q
                ->whereIn('fornecedor_id', $fornecedores)
                ->orWhereIn('recorrencia_id', $recorrencias))
            ->whereDate('competencia', '>=', $desde->toDateString())
            ->get(self::COLUNAS);
    }

    /**
     * Faturas ligadas às despesas e às vizinhas, por despesa.
     *
     * @param  Collection<int, Despesa>  $abertas
     * @param  Collection<int, Despesa>  $vizinhas
     * @return Collection<int, Collection<int, FaturaRecebida>>
     */
    private static function faturas(Collection $abertas, Collection $vizinhas): Collection
    {
        $ids = $abertas->pluck('id')->filter()->merge($vizinhas->pluck('id'))->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return FaturaRecebida::query()
            ->whereIn('despesa_id', $ids)
            ->get(['id', 'despesa_id', 'linha_digitavel', 'fornecedor_documento'])
            ->groupBy('despesa_id');
    }

    /**
     * Quantas despesas não canceladas cada fornecedor tem, contando as em análise.
     *
     * @param  Collection<int, Despesa>  $abertas
     * @return array<int, int>
     */
    private static function quantasPorFornecedor(Collection $abertas): array
    {
        $ids = $abertas->pluck('fornecedor_id')->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return Despesa::query()
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->whereIn('fornecedor_id', $ids)
            ->groupBy('fornecedor_id')
            ->selectRaw('fornecedor_id, count(*) as total')
            ->pluck('total', 'fornecedor_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Outra despesa do mesmo fornecedor com o mesmo valor e vencimento próximo,
     * ou com o mesmo número de documento, ou com o mesmo boleto.
     *
     * @param  Collection<int, Despesa>  $vizinhas
     * @param  Collection<int, Collection<int, FaturaRecebida>>  $faturas
     * @return list<Alerta>
     */
    private static function repetida(Despesa $despesa, Collection $vizinhas, Collection $faturas): array
    {
        $outras = $vizinhas->filter(fn (Despesa $outra): bool => $outra->id !== $despesa->id);

        if ($despesa->fornecedor_id !== null) {
            $mesmoFornecedor = $outras->where('fornecedor_id', $despesa->fornecedor_id);
            $documento = self::normalizar($despesa->numero_documento);

            $porDocumento = $documento === ''
                ? null
                : $mesmoFornecedor->first(fn (Despesa $outra): bool => self::normalizar($outra->numero_documento) === $documento);

            if ($porDocumento !== null) {
                return [new Alerta(
                    'repetida',
                    Alerta::ALTO,
                    "Pode estar repetida: “{$porDocumento->descricao}” é do mesmo fornecedor e tem o mesmo nº de documento ({$despesa->numero_documento}).",
                    $porDocumento->id,
                )];
            }

            if ($despesa->valor_centavos !== null) {
                $vencimento = CarbonImmutable::parse($despesa->vencimento);
                $parecida = $mesmoFornecedor->first(fn (Despesa $outra): bool => $outra->valor_centavos === $despesa->valor_centavos
                    && abs(CarbonImmutable::parse($outra->vencimento)->diffInDays($vencimento)) <= self::DIAS_DE_DUPLICIDADE);

                if ($parecida !== null) {
                    return [new Alerta(
                        'repetida',
                        Alerta::ALTO,
                        "Pode estar repetida: “{$parecida->descricao}” é do mesmo fornecedor, tem o mesmo valor e vence em {$parecida->vencimento->format('d/m/Y')}.",
                        $parecida->id,
                    )];
                }
            }
        }

        $minhas = $despesa->id !== null ? $faturas->get($despesa->id, collect()) : collect();

        foreach ($minhas as $fatura) {
            $linha = preg_replace('/\D/', '', (string) $fatura->linha_digitavel);

            if ($linha === '') {
                continue;
            }

            foreach ($faturas as $despesaId => $daOutra) {
                if ($despesaId === $despesa->id) {
                    continue;
                }

                if ($daOutra->contains(fn (FaturaRecebida $f): bool => preg_replace('/\D/', '', (string) $f->linha_digitavel) === $linha)) {
                    $outra = $vizinhas->firstWhere('id', $despesaId);

                    return [new Alerta(
                        'repetida',
                        Alerta::ALTO,
                        'O mesmo boleto já está em outra despesa'.($outra ? " (“{$outra->descricao}”)" : '').'.',
                        (int) $despesaId,
                    )];
                }
            }
        }

        return [];
    }

    /**
     * Valor maior que o da despesa anterior da mesma recorrência ou, sem
     * recorrência, do mesmo fornecedor e categoria.
     *
     * @param  Collection<int, Despesa>  $vizinhas
     * @return list<Alerta>
     */
    private static function aumento(Despesa $despesa, Collection $vizinhas): array
    {
        $anterior = self::anterior($despesa, $vizinhas);

        if ($anterior === null || $despesa->valor_centavos === null || $anterior->valor_centavos <= 0
            || $despesa->valor_centavos <= $anterior->valor_centavos) {
            return [];
        }

        $percentual = (int) floor(($despesa->valor_centavos - $anterior->valor_centavos) * 100 / $anterior->valor_centavos);

        if ($percentual < self::AUMENTO_DE_ATENCAO) {
            return [];
        }

        $mes = Relatorio::rotuloDoMes(CarbonImmutable::parse($anterior->competencia));
        $valor = str_replace(' ', "\u{00A0}", Dinheiro::formatar($anterior->valor_centavos));

        return [new Alerta(
            'aumento',
            $percentual >= self::AUMENTO_ALTO ? Alerta::ALTO : Alerta::ATENCAO,
            "Valor {$percentual}% maior que o de {$mes} ({$valor}).",
            $anterior->id,
        )];
    }

    /**
     * A despesa anterior que serve de comparação: a mais recente, de competência
     * anterior, com valor, da mesma recorrência (ou, para despesa avulsa, outra
     * avulsa do mesmo fornecedor e categoria: uma compra não se compara com a
     * assinatura mensal do mesmo fornecedor).
     *
     * @param  Collection<int, Despesa>  $vizinhas
     */
    public static function anterior(Despesa $despesa, Collection $vizinhas): ?Despesa
    {
        $competencia = CarbonImmutable::parse($despesa->competencia ?? $despesa->vencimento)->startOfMonth();

        $candidatas = $vizinhas->filter(fn (Despesa $outra): bool => $outra->id !== $despesa->id
            && $outra->valor_centavos !== null
            && CarbonImmutable::parse($outra->competencia)->lt($competencia)
            && ($despesa->recorrencia_id !== null
                ? $outra->recorrencia_id === $despesa->recorrencia_id
                : $despesa->fornecedor_id !== null
                    && $outra->recorrencia_id === null
                    && $outra->fornecedor_id === $despesa->fornecedor_id
                    && $outra->categoria_id === $despesa->categoria_id));

        return $candidatas
            ->sortBy([
                fn (Despesa $a, Despesa $b): int => $b->competencia <=> $a->competencia,
                fn (Despesa $a, Despesa $b): int => $b->id <=> $a->id,
            ])
            ->first();
    }

    /**
     * @param  array<int, int>  $quantas
     * @return list<Alerta>
     */
    private static function fornecedorNovo(Despesa $despesa, array $quantas): array
    {
        if ($despesa->fornecedor_id === null) {
            return [];
        }

        $outras = ($quantas[$despesa->fornecedor_id] ?? 0) - ($despesa->id !== null ? 1 : 0);

        return $outras > 0 ? [] : [new Alerta(
            'fornecedor_novo',
            Alerta::ATENCAO,
            'Primeira despesa deste fornecedor: confira os dados de pagamento.',
        )];
    }

    /**
     * Boleto da fatura: dígitos que não conferem, valor ou vencimento diferentes
     * da despesa, CNPJ da cobrança diferente do cadastro do fornecedor.
     *
     * @param  Collection<int, Collection<int, FaturaRecebida>>  $faturas
     * @param  Collection<int, Fornecedor>  $fornecedores
     * @return list<Alerta>
     */
    private static function boleto(Despesa $despesa, Collection $faturas, Collection $fornecedores): array
    {
        if ($despesa->id === null) {
            return [];
        }

        $alertas = [];
        $cadastro = self::normalizar($fornecedores->get($despesa->fornecedor_id)?->documento);

        foreach ($faturas->get($despesa->id, collect()) as $fatura) {
            $daCobranca = self::normalizar($fatura->fornecedor_documento);

            if ($cadastro !== '' && $daCobranca !== '' && $cadastro !== $daCobranca) {
                $alertas[] = new Alerta(
                    'cnpj_diferente',
                    Alerta::ALTO,
                    'O CNPJ de quem emitiu a cobrança não é o do fornecedor cadastrado.',
                );
            }

            $boleto = Boleto::daLinha($fatura->linha_digitavel);

            if ($boleto === null) {
                continue;
            }

            if (! $boleto->valido) {
                $alertas[] = new Alerta(
                    'boleto_invalido',
                    Alerta::ALTO,
                    'A linha digitável do boleto não confere (dígito verificador). Confira o boleto antes de pagar.',
                );

                continue;
            }

            if ($boleto->valorCentavos !== null && $despesa->valor_centavos !== null && $boleto->valorCentavos !== $despesa->valor_centavos) {
                $alertas[] = new Alerta(
                    'boleto_valor',
                    Alerta::ALTO,
                    'O boleto é de '.Dinheiro::formatar($boleto->valorCentavos).', e a despesa, de '.Dinheiro::formatar($despesa->valor_centavos).'.',
                );
            }

            $vencimentoDoBoleto = $boleto->vencimento(CarbonImmutable::parse($despesa->vencimento));

            if ($vencimentoDoBoleto !== null && ! $vencimentoDoBoleto->isSameDay($despesa->vencimento)) {
                $alertas[] = new Alerta(
                    'boleto_vencimento',
                    Alerta::ATENCAO,
                    "O boleto vence em {$vencimentoDoBoleto->format('d/m/Y')}, e a despesa, em {$despesa->vencimento->format('d/m/Y')}.",
                );
            }
        }

        return $alertas;
    }

    private static function normalizar(?string $texto): string
    {
        return mb_strtolower(preg_replace('/[^0-9A-Za-z]/', '', (string) $texto));
    }
}
