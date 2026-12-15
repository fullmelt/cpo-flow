<?php

namespace App\Despesas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Categorias\Arvore;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * A lista de despesas (/despesas): abas, busca, filtros e ordem, montados a
 * partir dos parâmetros da tela. Fica fora do controller para ser testável e
 * para que contagem, total e página usem exatamente a mesma consulta.
 */
final class ListaDeDespesas
{
    public const ABAS = [
        'em_aberto' => 'Em aberto',
        'para_aprovar' => 'Para aprovar',
        'atrasadas' => 'Atrasadas',
        'aguardando_valor' => 'Aguardando valor',
        'pagas' => 'Pagas',
        'canceladas' => 'Canceladas',
        'todas' => 'Todas',
    ];

    public const ORDENS = ['vencimento', 'valor', 'descricao', 'competencia'];

    public const POR_PAGINA = 50;

    /** @var array<string, mixed> */
    private array $filtros;

    /**
     * @param  array<string, mixed>  $parametros  aba, busca, aprovacao, fornecedor, categoria, centro, recorrencia,
     *                                            planilha, vencimentoDe, vencimentoAte, competenciaDe, competenciaAte
     */
    public function __construct(array $parametros)
    {
        $texto = fn (string $chave): ?string => is_string($parametros[$chave] ?? null) && trim($parametros[$chave]) !== ''
            ? trim($parametros[$chave])
            : null;
        $numero = fn (string $chave): ?int => is_numeric($parametros[$chave] ?? null) ? (int) $parametros[$chave] : null;
        $data = fn (string $chave): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($parametros[$chave] ?? '')) ? $parametros[$chave] : null;
        $mes = fn (string $chave): ?string => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($parametros[$chave] ?? '')) ? $parametros[$chave] : null;

        $aba = $texto('aba');
        $ordem = $texto('ordem');

        $this->filtros = [
            'aba' => array_key_exists((string) $aba, self::ABAS) ? $aba : 'em_aberto',
            'busca' => $texto('busca') !== null ? mb_substr($texto('busca'), 0, 100) : null,
            'aprovacao' => SituacaoAprovacao::tryFrom((string) $texto('aprovacao'))?->value,
            'fornecedor' => $numero('fornecedor'),
            'categoria' => $numero('categoria'),
            'centro' => $numero('centro'),
            'recorrencia' => $numero('recorrencia'),
            'planilha' => $numero('planilha'),
            'vencimentoDe' => $data('vencimentoDe'),
            'vencimentoAte' => $data('vencimentoAte'),
            'competenciaDe' => $mes('competenciaDe'),
            'competenciaAte' => $mes('competenciaAte'),
            'ordem' => in_array($ordem, self::ORDENS, true) ? $ordem : 'vencimento',
            'direcao' => ($parametros['direcao'] ?? null) === 'desc' ? 'desc' : 'asc',
            'pagina' => max(1, $numero('pagina') ?? 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        return $this->filtros;
    }

    /**
     * A aba "Para aprovar" só aparece com a aprovação ligada ou se ainda houver despesa esperando.
     *
     * @return array<string, string>
     */
    public static function abasVisiveis(): array
    {
        $abas = self::ABAS;

        if (! RegrasDeAprovacao::atuais()->exigir && ! Despesa::query()->paraAprovar()->exists()) {
            unset($abas['para_aprovar']);
        }

        return $abas;
    }

    /**
     * Despesas com os filtros, sem a aba.
     *
     * @return Builder<Despesa>
     */
    public function filtradas(): Builder
    {
        $f = $this->filtros;

        return Despesa::query()
            ->when($f['busca'], function (Builder $q, string $busca): void {
                // "!" escapa % e _ digitados; ESCAPE explícito vale no SQLite e no MySQL.
                $termo = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca).'%';
                $q->where(fn (Builder $ou) => $ou
                    ->whereRaw("descricao like ? escape '!'", [$termo])
                    ->orWhereRaw("numero_documento like ? escape '!'", [$termo])
                    ->orWhereHas('fornecedor', fn (Builder $fornecedor) => $fornecedor->whereRaw("nome like ? escape '!'", [$termo])));
            })
            ->when($f['aprovacao'], fn (Builder $q, string $aprovacao) => $q->where('aprovacao', $aprovacao))
            ->when($f['fornecedor'], fn (Builder $q, int $id) => $q->where('fornecedor_id', $id))
            // Uma categoria traz também as que estão dentro dela, em qualquer nível.
            ->when($f['categoria'], fn (Builder $q, int $id) => $q->whereIn('categoria_id', Arvore::carregar()->comDescendentes($id)))
            ->when($f['centro'], fn (Builder $q, int $id) => $q->where('centro_custo_id', $id))
            ->when($f['recorrencia'], fn (Builder $q, int $id) => $q->where('recorrencia_id', $id))
            ->when($f['planilha'], fn (Builder $q, int $id) => $q->where('planilha_importada_id', $id))
            ->when($f['vencimentoDe'], fn (Builder $q, string $d) => $q->whereDate('vencimento', '>=', $d))
            ->when($f['vencimentoAte'], fn (Builder $q, string $d) => $q->whereDate('vencimento', '<=', $d))
            ->when($f['competenciaDe'], fn (Builder $q, string $m) => $q->whereDate('competencia', '>=', "{$m}-01"))
            ->when($f['competenciaAte'], fn (Builder $q, string $m) => $q->whereDate(
                'competencia',
                '<=',
                Carbon::createFromFormat('!Y-m', $m)->endOfMonth()->toDateString(),
            ));
    }

    /**
     * @param  Builder<Despesa>  $query
     * @return Builder<Despesa>
     */
    public static function naAba(Builder $query, string $aba): Builder
    {
        return match ($aba) {
            'em_aberto' => $query->emAberto(),
            'para_aprovar' => $query->paraAprovar(),
            'atrasadas' => $query->atrasadas(),
            'aguardando_valor' => $query->where('situacao', SituacaoDespesa::AguardandoValor),
            'pagas' => $query->where('situacao', SituacaoDespesa::Paga),
            'canceladas' => $query->where('situacao', SituacaoDespesa::Cancelada),
            default => $query,
        };
    }

    /**
     * Quantas despesas cada aba teria com os filtros atuais.
     *
     * @return array<string, int>
     */
    public function contagens(): array
    {
        return collect(self::abasVisiveis())
            ->map(fn (string $rotulo, string $aba): int => self::naAba($this->filtradas(), $aba)->count())
            ->all();
    }

    /**
     * @return Builder<Despesa>
     */
    public function daAba(): Builder
    {
        return self::naAba($this->filtradas(), $this->filtros['aba']);
    }

    /**
     * A aba inteira na ordem escolhida (empate pelo id, para a paginação ser estável).
     *
     * @return Builder<Despesa>
     */
    public function ordenadas(): Builder
    {
        $coluna = match ($this->filtros['ordem']) {
            'valor' => 'valor_centavos',
            default => $this->filtros['ordem'],
        };

        return $this->daAba()
            ->with(['fornecedor', 'centroCusto', 'recorrencia', 'pagamentoValido'])
            ->orderBy($coluna, $this->filtros['direcao'])
            ->orderBy('id', $this->filtros['direcao']);
    }

    /**
     * A página atual.
     *
     * @return Builder<Despesa>
     */
    public function pagina(): Builder
    {
        return $this->ordenadas()->forPage($this->filtros['pagina'], self::POR_PAGINA);
    }
}
