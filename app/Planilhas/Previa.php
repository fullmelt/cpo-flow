<?php

namespace App\Planilhas;

/**
 * O que a importação vai fazer: as linhas interpretadas e os cadastros novos.
 */
final readonly class Previa
{
    /**
     * @param  list<LinhaDaPlanilha>  $linhas
     * @param  array<string, list<string>>  $novos  tipo (Cadastros::FORNECEDORES...) => nomes
     */
    public function __construct(
        public array $linhas,
        public array $novos,
    ) {}

    /**
     * @return list<LinhaDaPlanilha>
     */
    public function queEntram(): array
    {
        return array_values(array_filter($this->linhas, fn (LinhaDaPlanilha $linha): bool => $linha->entra()));
    }

    /**
     * @return list<LinhaDaPlanilha>
     */
    public function queFicamDeFora(): array
    {
        return array_values(array_filter($this->linhas, fn (LinhaDaPlanilha $linha): bool => ! $linha->entra()));
    }

    public function quantasEntram(): int
    {
        return count($this->queEntram());
    }

    public function quantasPagas(): int
    {
        return count(array_filter($this->queEntram(), fn (LinhaDaPlanilha $linha): bool => $linha->paga()));
    }

    public function quantasComErro(): int
    {
        return count(array_filter($this->linhas, fn (LinhaDaPlanilha $linha): bool => $linha->erros !== []));
    }

    public function quantasDuplicadas(): int
    {
        return count(array_filter($this->linhas, fn (LinhaDaPlanilha $linha): bool => $linha->erros === [] && $linha->duplicada));
    }

    public function totalCentavos(): int
    {
        return array_sum(array_map(fn (LinhaDaPlanilha $linha): int => $linha->valorCentavos ?? 0, $this->queEntram()));
    }
}
