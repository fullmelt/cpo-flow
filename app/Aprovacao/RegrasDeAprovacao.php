<?php

namespace App\Aprovacao;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Configuracao;
use App\Models\Despesa;
use Carbon\CarbonImmutable;

/**
 * Quando uma despesa precisa de aprovação antes de ser paga, e quando o
 * sistema aprova sozinho.
 *
 * Configurado em Administração › Perfis › Aprovação de despesas. Desligado por padrão.
 *
 * Aprovação automática: só para despesa de recorrência (quando as recorrências
 * entram na aprovação), até um teto, com valor dentro da tolerância em relação
 * à despesa anterior da mesma recorrência que já foi aprovada ou paga, e sem
 * nenhum alerta (App\Aprovacao\Alertas). Qualquer dúvida, vai para a fila.
 */
final readonly class RegrasDeAprovacao
{
    public const CHAVE = 'aprovacao';

    public const TOLERANCIA_MAXIMA = 50;

    public function __construct(
        public bool $exigir = false,
        public int $aPartirDeCentavos = 0,
        public bool $incluirRecorrencias = false,
        public bool $aprovarAutomaticamente = false,
        public int $toleranciaPercentual = 5,
        public int $tetoAutomaticoCentavos = 0,
    ) {}

    public static function atuais(): self
    {
        $valor = Configuracao::ler(self::CHAVE);

        return new self(
            exigir: (bool) ($valor['exigir'] ?? false),
            aPartirDeCentavos: max(0, (int) ($valor['a_partir_de_centavos'] ?? 0)),
            incluirRecorrencias: (bool) ($valor['incluir_recorrencias'] ?? false),
            aprovarAutomaticamente: (bool) ($valor['aprovar_automaticamente'] ?? false),
            toleranciaPercentual: min(self::TOLERANCIA_MAXIMA, max(0, (int) ($valor['tolerancia_percentual'] ?? 5))),
            tetoAutomaticoCentavos: max(0, (int) ($valor['teto_automatico_centavos'] ?? 0)),
        );
    }

    public function exige(Despesa $despesa): bool
    {
        return $this->exigir
            && $despesa->valor_centavos !== null
            && $despesa->valor_centavos >= $this->aPartirDeCentavos
            && ($this->incluirRecorrencias || $despesa->recorrencia_id === null);
    }

    /**
     * A aprovação automática está valendo (ligada, com recorrências na aprovação e teto definido)?
     */
    public function aprovacaoAutomaticaValendo(): bool
    {
        return $this->exigir && $this->incluirRecorrencias && $this->aprovarAutomaticamente && $this->tetoAutomaticoCentavos > 0;
    }

    /**
     * Esta despesa, que precisa de aprovação, pode ser aprovada pelo sistema?
     * Funciona com a despesa ainda não gravada (chamado no saving).
     */
    public function aprovaAutomaticamente(Despesa $despesa): bool
    {
        if (! $this->aprovacaoAutomaticaValendo()
            || $despesa->recorrencia_id === null
            || $despesa->valor_centavos === null
            || $despesa->valor_centavos > $this->tetoAutomaticoCentavos) {
            return false;
        }

        $anterior = $this->anteriorDecidida($despesa);

        if ($anterior === null || $anterior->valor_centavos <= 0) {
            return false;
        }

        $diferenca = abs($despesa->valor_centavos - $anterior->valor_centavos);

        return $diferenca * 100 <= $anterior->valor_centavos * $this->toleranciaPercentual
            && Alertas::da($despesa) === [];
    }

    /**
     * A despesa anterior da mesma recorrência que alguém já aprovou ou pagou: a referência do valor.
     */
    private function anteriorDecidida(Despesa $despesa): ?Despesa
    {
        return Despesa::query()
            ->where('recorrencia_id', $despesa->recorrencia_id)
            ->when($despesa->getKey() !== null, fn ($q) => $q->whereKeyNot($despesa->getKey()))
            ->whereDate('competencia', '<', CarbonImmutable::parse($despesa->competencia ?? $despesa->vencimento)->startOfMonth()->toDateString())
            ->whereNotNull('valor_centavos')
            ->where(fn ($q) => $q
                ->where('situacao', SituacaoDespesa::Paga)
                ->orWhere(fn ($ou) => $ou
                    ->where('situacao', '!=', SituacaoDespesa::Cancelada)
                    ->where('aprovacao', SituacaoAprovacao::Aprovada)))
            ->orderByDesc('competencia')
            ->orderByDesc('id')
            ->first(['id', 'valor_centavos']);
    }

    /**
     * Grava as regras, libera as despesas que esperavam aprovação e deixaram de
     * precisar dela (regra desligada, valor mínimo maior, recorrências fora) e
     * aprova as que passaram a se encaixar na aprovação automática. Despesas
     * abertas que passam a precisar de aprovação só entram na fila quando forem
     * editadas; as lançadas daqui em diante já entram.
     *
     * @return array{liberadas: int, aprovadas: int}
     */
    public function salvar(): array
    {
        Configuracao::gravar(self::CHAVE, [
            'exigir' => $this->exigir,
            'a_partir_de_centavos' => $this->aPartirDeCentavos,
            'incluir_recorrencias' => $this->incluirRecorrencias,
            'aprovar_automaticamente' => $this->aprovarAutomaticamente,
            'tolerancia_percentual' => $this->toleranciaPercentual,
            'teto_automatico_centavos' => $this->tetoAutomaticoCentavos,
        ]);

        $liberadas = 0;
        $aprovadas = 0;

        Despesa::query()
            ->where('aprovacao', SituacaoAprovacao::Pendente)
            ->orderBy('competencia')
            ->orderBy('id')
            ->each(function (Despesa $despesa) use (&$liberadas, &$aprovadas) {
                if (! $this->exige($despesa)) {
                    $despesa->dispensarAprovacao();
                    $liberadas++;

                    return;
                }

                if ($despesa->aprovarAutomaticamenteSePuder($this)) {
                    $aprovadas++;
                }
            });

        return ['liberadas' => $liberadas, 'aprovadas' => $aprovadas];
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'exigir' => $this->exigir,
            'aPartirDeCentavos' => $this->aPartirDeCentavos,
            'incluirRecorrencias' => $this->incluirRecorrencias,
            'aprovarAutomaticamente' => $this->aprovarAutomaticamente,
            'toleranciaPercentual' => $this->toleranciaPercentual,
            'tetoAutomaticoCentavos' => $this->tetoAutomaticoCentavos,
        ];
    }
}
