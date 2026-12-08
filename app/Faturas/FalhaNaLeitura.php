<?php

namespace App\Faturas;

use RuntimeException;

/**
 * A leitura de uma fatura não pôde ser feita. A mensagem vai para a tela.
 */
final class FalhaNaLeitura extends RuntimeException
{
    /**
     * @param  bool  $definitiva  Tentar de novo não resolve (chave recusada, arquivo inválido).
     */
    public function __construct(string $mensagem, public readonly bool $definitiva = false)
    {
        parent::__construct($mensagem);
    }
}
