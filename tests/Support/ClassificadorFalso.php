<?php

namespace Tests\Support;

use App\Categorias\ClassificadorDeCategorias;

/**
 * Classificador de categorias para os testes: devolve a categoria combinada, sem chamar a API.
 */
final class ClassificadorFalso implements ClassificadorDeCategorias
{
    public int $chamadas = 0;

    /** @var array{descricao: string, fornecedor: ?string, categorias: array<int, string>, exemplos: list<array{descricao: string, categoria: string}>}|null */
    public ?array $ultimoPedido = null;

    public function __construct(private ?int $categoriaId = null) {}

    public function classificar(string $descricao, ?string $fornecedor, array $categorias, array $exemplos): ?int
    {
        $this->chamadas++;
        $this->ultimoPedido = compact('descricao', 'fornecedor', 'categorias', 'exemplos');

        return $this->categoriaId;
    }
}
