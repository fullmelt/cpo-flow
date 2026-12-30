<?php

namespace App\Aprovacao;

use App\Despesas\DespesaNaTela;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A fila de quem aprova: as despesas aguardando aprovação, primeiro as que a
 * pessoa pode decidir, das mais arriscadas (alertas "Conferir", depois
 * "Atenção") às sem alerta, e dentro disso pelo vencimento. As que ela
 * mesma lançou vão para o fim, sem ações.
 */
final class FilaDeAprovacoes
{
    /** No máximo isto por aprovação em lote. */
    public const LOTE_MAXIMO = 100;

    private const ORDEM_DO_RISCO = ['alto' => 0, 'atencao' => 1, 'ok' => 2];

    public function __construct(private readonly User $usuario) {}

    /**
     * @return array{despesas: list<array<string, mixed>>, resumo: array<string, int>}
     */
    public function paraTela(): array
    {
        $pendentes = Despesa::query()
            ->with(['fornecedor', 'categoria', 'centroCusto', 'recorrencia', 'pagamentoValido', 'criador'])
            ->where('aprovacao', SituacaoAprovacao::Pendente)
            ->whereNotIn('situacao', [SituacaoDespesa::Paga, SituacaoDespesa::Cancelada])
            ->get();

        $porId = $pendentes->keyBy('id');
        $despesas = collect(DespesaNaTela::lista($pendentes, $this->usuario))
            ->map(function (array $dados) use ($porId): array {
                $despesa = $porId[$dados['id']];

                return [
                    ...$dados,
                    'categoria' => $despesa->categoria?->nome,
                    'lancadaPor' => $despesa->criador?->name ?? 'Sistema',
                    'lancadaPorMim' => $despesa->criado_por !== null && $despesa->criado_por === $this->usuario->getKey(),
                    'aguardandoDesde' => ($despesa->aprovacao_pedida_em ?? $despesa->updated_at)?->toIso8601String(),
                ];
            })
            ->sort(fn (array $a, array $b): int => [! $a['pode']['aprovar'], self::ORDEM_DO_RISCO[$a['risco']], $a['vencimento'], $a['id']]
                <=> [! $b['pode']['aprovar'], self::ORDEM_DO_RISCO[$b['risco']], $b['vencimento'], $b['id']])
            ->values();

        $minhas = $despesas->where('pode.aprovar', true);

        return [
            'despesas' => $despesas->all(),
            'resumo' => [
                'total' => $despesas->count(),
                'valor' => (int) $despesas->sum('valor'),
                'paraMim' => $minhas->count(),
                'conferir' => $minhas->where('risco', 'alto')->count(),
                'atencao' => $minhas->where('risco', 'atencao')->count(),
                'semAlerta' => $minhas->where('risco', 'ok')->count(),
            ],
        ];
    }

    /**
     * Aprova as despesas escolhidas, uma a uma: a que não pode (já decidida,
     * lançada pela pessoa, sem permissão) fica de fora com o motivo, sem
     * desfazer as outras.
     *
     * @param  list<int>  $ids
     * @return array{aprovadas: int, puladas: list<array{id: int, descricao: string, motivo: string}>}
     */
    public function aprovarEmLote(array $ids): array
    {
        $aprovadas = 0;
        $puladas = [];

        foreach (Despesa::query()->whereKey(array_unique($ids))->orderBy('id')->get() as $despesa) {
            if (! $this->usuario->can('aprovar', $despesa)) {
                $puladas[] = $this->pulada($despesa, $despesa->podeSerDecididaPor($this->usuario)
                    ? 'Seu perfil não aprova despesas.'
                    : ($despesa->aprovacao === SituacaoAprovacao::Pendente && ! $despesa->situacao->encerrada()
                        ? 'Você lançou esta despesa: outra pessoa aprova.'
                        : 'Não está mais aguardando aprovação.'));

                continue;
            }

            try {
                DB::transaction(fn () => $despesa->aprovar());
                $aprovadas++;
            } catch (OperacaoInvalida $erro) {
                $puladas[] = $this->pulada($despesa, $erro->getMessage());
            }
        }

        return ['aprovadas' => $aprovadas, 'puladas' => $puladas];
    }

    /**
     * Quantas a pessoa tem para decidir (para o menu).
     */
    public static function quantasPara(User $usuario): int
    {
        if (! $usuario->can('despesas.aprovar')) {
            return 0;
        }

        return Despesa::query()
            ->where('aprovacao', SituacaoAprovacao::Pendente)
            ->whereNotIn('situacao', [SituacaoDespesa::Paga, SituacaoDespesa::Cancelada])
            ->where(fn ($q) => $q->whereNull('criado_por')->orWhere('criado_por', '!=', $usuario->getKey()))
            ->count();
    }

    /**
     * @return array{id: int, descricao: string, motivo: string}
     */
    private function pulada(Despesa $despesa, string $motivo): array
    {
        return ['id' => $despesa->id, 'descricao' => $despesa->descricao, 'motivo' => $motivo];
    }
}
