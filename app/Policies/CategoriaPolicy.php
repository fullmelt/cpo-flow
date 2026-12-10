<?php

namespace App\Policies;

use App\Models\Categoria;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Categorias seguem os outros cadastros e, diferente deles, podem ser excluídas por
 * quem edita cadastros: as despesas e recorrências passam para outra categoria
 * (Categoria::excluir()). Mover despesas é mexer nelas, então, se a categoria está
 * em uso, é preciso também poder editar despesas.
 */
class CategoriaPolicy extends CadastroPolicy
{
    public function delete(User $usuario, Model $cadastro): bool
    {
        return $usuario->can('cadastros.editar')
            && (! $cadastro instanceof Categoria || ! $cadastro->estaEmUso() || $usuario->can('despesas.editar'));
    }
}
