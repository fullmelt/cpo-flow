<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Fornecedores, categorias, centros de custo e contas de pagamento.
 *
 * Quem vê despesas vê os cadastros; quem tem "cadastros.editar" cria e altera.
 * Ninguém exclui: um cadastro que não se usa mais é desativado, para as despesas
 * antigas continuarem apontando para ele. A exceção são as categorias (CategoriaPolicy).
 */
class CadastroPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, Model $cadastro): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('cadastros.editar');
    }

    public function update(User $usuario, Model $cadastro): bool
    {
        return $usuario->can('cadastros.editar');
    }

    public function delete(User $usuario, Model $cadastro): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
