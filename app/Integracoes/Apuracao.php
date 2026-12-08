<?php

namespace App\Integracoes;

/**
 * Resultado de um conector: o valor na moeda original, em centavos, e os números
 * que o compõem, para mostrar na tela e guardar na importação.
 */
final readonly class Apuracao
{
    /**
     * @param  array<string, int|string|null>  $detalhes
     */
    public function __construct(
        public string $moeda,
        public int $valorCentavos,
        public array $detalhes = [],
    ) {}
}
