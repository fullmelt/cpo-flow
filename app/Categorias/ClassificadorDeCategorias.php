<?php

namespace App\Categorias;

/**
 * Escolhe a categoria de uma despesa nova quando o histórico não basta.
 * Nos testes, troque por Tests\Support\ClassificadorFalso.
 */
interface ClassificadorDeCategorias
{
    /**
     * @param  array<int, string>  $categorias  [id => "Pai › Filha"], só as ativas.
     * @param  list<array{descricao: string, categoria: string}>  $exemplos  Despesas já classificadas pela equipe.
     * @return ?int Uma das chaves de $categorias, ou null quando nenhuma serve com segurança ou o serviço falhou.
     */
    public function classificar(string $descricao, ?string $fornecedor, array $categorias, array $exemplos): ?int;
}
