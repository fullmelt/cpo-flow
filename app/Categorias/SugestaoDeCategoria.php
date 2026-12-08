<?php

namespace App\Categorias;

/**
 * Categoria proposta para uma despesa e de onde veio a proposta, para a tela explicar.
 */
final readonly class SugestaoDeCategoria
{
    public const HISTORICO = 'historico';

    public const FORNECEDOR = 'fornecedor';

    public const CLAUDE = 'claude';

    public function __construct(
        public int $categoriaId,
        public string $origem,
    ) {}

    public function explicacao(): string
    {
        return match ($this->origem) {
            self::HISTORICO => 'Sugerida: despesas com esta descrição já foram lançadas nesta categoria.',
            self::FORNECEDOR => 'Sugerida: é a categoria das despesas anteriores deste fornecedor.',
            default => 'Sugerida pelo Claude a partir da descrição. Confira antes de salvar.',
        };
    }
}
