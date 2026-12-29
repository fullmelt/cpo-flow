<?php

namespace App\Despesas;

use App\Aprovacao\Alerta;
use App\Aprovacao\Alertas;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Integracoes\Conectores;
use App\Models\Despesa;
use App\Models\User;

/**
 * Uma despesa como a tela do mês (public/js) recebe: nomes em camelCase,
 * valores em centavos, datas AAAA-MM-DD e o que a pessoa pode fazer com ela
 * (as policies decidem; o servidor confere de novo em cada ação).
 */
final class DespesaNaTela
{
    /**
     * Para uma lista: os alertas saem de uma vez (Alertas::para()) e cada linha recebe os seus.
     *
     * @param  iterable<Despesa>  $despesas
     * @return list<array<string, mixed>>
     */
    public static function lista(iterable $despesas, User $usuario): array
    {
        $lista = collect($despesas)->values();
        $alertas = Alertas::para($lista);

        return $lista
            ->map(fn (Despesa $despesa): array => self::dados($despesa, $usuario, $alertas[$despesa->id] ?? []))
            ->all();
    }

    /**
     * @param  list<Alerta>|null  $alertas  null calcula aqui (uma despesa só)
     * @return array<string, mixed>
     */
    public static function dados(Despesa $despesa, User $usuario, ?array $alertas = null): array
    {
        $alertas ??= Alertas::da($despesa);

        $situacao = ContasDoMes::situacao($despesa);
        $pagamento = $despesa->situacao === SituacaoDespesa::Paga ? $despesa->pagamentoValido : null;

        return [
            'id' => $despesa->id,
            'descricao' => $despesa->descricao,
            'fornecedorId' => $despesa->fornecedor_id,
            'fornecedor' => $despesa->fornecedor?->nome,
            'categoriaId' => $despesa->categoria_id,
            'centroCustoId' => $despesa->centro_custo_id,
            'centroCusto' => $despesa->centroCusto?->rotulo(),
            'numeroDocumento' => $despesa->numero_documento,
            'valor' => $despesa->valor_centavos,
            'valorExibido' => ContasDoMes::valorExibido($despesa),
            'vencimento' => $despesa->vencimento->toDateString(),
            'competencia' => $despesa->competencia?->format('Y-m'),
            'observacoes' => $despesa->observacoes,
            'situacao' => $situacao['chave'],
            'situacaoRotulo' => $situacao['rotulo'],
            'tipo' => ContasDoMes::tipo($despesa),
            'pagoEm' => $pagamento?->pago_em?->toDateString(),
            'aprovacao' => $despesa->aprovacao?->value,
            'motivoRecusa' => $despesa->aprovacao === SituacaoAprovacao::Recusada ? $despesa->motivo_recusa : null,
            'aprovacaoAutomatica' => $despesa->aprovacao === SituacaoAprovacao::Aprovada && (bool) $despesa->aprovacao_automatica,
            'alertas' => array_map(fn (Alerta $alerta): array => $alerta->paraTela(), $alertas),
            'risco' => Alertas::risco($alertas),
            'anexos' => collect($despesa->anexos ?? [])
                ->values()
                ->map(fn (string $caminho, int $indice): array => [
                    'indice' => $indice,
                    'nome' => $despesa->nomes_anexos[$caminho] ?? basename($caminho),
                ])
                ->all(),
            'integracao' => self::integracao($despesa),
            'pode' => [
                'editar' => $usuario->can('update', $despesa),
                'pagar' => $usuario->can('registrarPagamento', $despesa),
                'estornar' => $usuario->can('estornarPagamento', $despesa),
                'cancelar' => $usuario->can('cancelar', $despesa),
                'aprovar' => $usuario->can('aprovar', $despesa),
                'importarValor' => $usuario->can('importarValor', $despesa),
            ],
            'motivoSemPagar' => self::motivoSemPagar($despesa),
        ];
    }

    /**
     * Nome da integração que informa o valor (CloudTalk...), para despesa de recorrência ligada a uma.
     */
    private static function integracao(Despesa $despesa): ?string
    {
        static $nomes = null;
        $chave = $despesa->integracaoDeOrigem();

        if ($chave === null) {
            return null;
        }

        $nomes ??= Conectores::opcoes();

        return $nomes[$chave] ?? $chave;
    }

    /**
     * Por que o círculo de pagar está travado (para o título do botão).
     */
    private static function motivoSemPagar(Despesa $despesa): ?string
    {
        return match (true) {
            $despesa->situacao === SituacaoDespesa::Paga => null,
            $despesa->situacao === SituacaoDespesa::AguardandoValor => 'Falta o valor para pagar',
            $despesa->aprovacao === SituacaoAprovacao::Pendente => 'Esperando aprovação',
            $despesa->aprovacao === SituacaoAprovacao::Recusada => 'Recusada: corrija antes de pagar',
            default => 'Seu perfil não registra pagamentos',
        };
    }
}
