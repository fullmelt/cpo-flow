<?php

namespace App\Planilhas;

/**
 * O conteúdo de uma planilha lida: os cabeçalhos e as linhas com dados, cada
 * uma com o número que ela tem no Excel (para a pessoa achar a linha com erro).
 */
final readonly class Planilha
{
    /**
     * @param  list<string>  $cabecalhos
     * @param  list<array{numero: int, valores: list<mixed>}>  $linhas
     */
    public function __construct(
        public array $cabecalhos,
        public array $linhas,
    ) {}
}
