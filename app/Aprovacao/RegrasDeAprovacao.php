<?php

namespace App\Aprovacao;

use App\Enums\SituacaoAprovacao;
use App\Models\Configuracao;
use App\Models\Despesa;

/**
 * Quando uma despesa precisa de aprovação antes de ser paga.
 *
 * Configurado em Administração › Aprovação de despesas. Desligado por padrão.
 */
final readonly class RegrasDeAprovacao
{
    public const CHAVE = 'aprovacao';

    public function __construct(
        public bool $exigir = false,
        public int $aPartirDeCentavos = 0,
        public bool $incluirRecorrencias = false,
    ) {}

    public static function atuais(): self
    {
        $valor = Configuracao::ler(self::CHAVE);

        return new self(
            exigir: (bool) ($valor['exigir'] ?? false),
            aPartirDeCentavos: max(0, (int) ($valor['a_partir_de_centavos'] ?? 0)),
            incluirRecorrencias: (bool) ($valor['incluir_recorrencias'] ?? false),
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
     * Grava as regras e libera as despesas que esperavam aprovação e deixaram
     * de precisar dela (regra desligada, valor mínimo maior, recorrências fora).
     * Despesas abertas que passam a precisar só entram na fila quando forem
     * editadas; as lançadas daqui em diante já entram.
     *
     * @return int quantas despesas foram liberadas
     */
    public function salvar(): int
    {
        Configuracao::gravar(self::CHAVE, [
            'exigir' => $this->exigir,
            'a_partir_de_centavos' => $this->aPartirDeCentavos,
            'incluir_recorrencias' => $this->incluirRecorrencias,
        ]);

        $liberadas = 0;

        Despesa::query()
            ->where('aprovacao', SituacaoAprovacao::Pendente)
            ->each(function (Despesa $despesa) use (&$liberadas) {
                if ($this->exige($despesa)) {
                    return;
                }

                $despesa->dispensarAprovacao();
                $liberadas++;
            });

        return $liberadas;
    }
}
