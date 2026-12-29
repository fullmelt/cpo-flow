<?php

namespace App\Aprovacao;

/**
 * Uma coisa a conferir numa despesa antes de aprovar ou pagar.
 *
 * Nível "alto": provável erro (despesa repetida, boleto que não confere).
 * Nível "atencao": pode estar certo, mas merece um olhar (valor subiu, fornecedor novo).
 */
final readonly class Alerta
{
    public const ALTO = 'alto';

    public const ATENCAO = 'atencao';

    public function __construct(
        public string $tipo,
        public string $nivel,
        public string $texto,
        public ?int $outraDespesaId = null,
    ) {}

    /**
     * @return array{tipo: string, nivel: string, texto: string, outraDespesaId: ?int}
     */
    public function paraTela(): array
    {
        return [
            'tipo' => $this->tipo,
            'nivel' => $this->nivel,
            'texto' => $this->texto,
            'outraDespesaId' => $this->outraDespesaId,
        ];
    }
}
