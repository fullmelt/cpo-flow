<?php

namespace App\Faturas;

/**
 * Lê o PDF de uma fatura. A implementação de verdade é LeitorClaude; os testes usam uma falsa.
 */
interface LeitorDeFaturas
{
    /**
     * @param  string  $pdf  Conteúdo binário do arquivo.
     *
     * @throws FalhaNaLeitura
     */
    public function ler(string $pdf, string $nomeDoArquivo): LeituraDeFatura;
}
