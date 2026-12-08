<?php

namespace App\Policies;

use App\Models\Recorrencia;
use App\Models\User;

/**
 * Quem lança despesas cadastra recorrências. Ninguém exclui: recorrência que
 * acabou ganha data de fim ou é desativada, e as despesas geradas continuam.
 */
class RecorrenciaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, Recorrencia $recorrencia): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('despesas.editar');
    }

    public function update(User $usuario, Recorrencia $recorrencia): bool
    {
        return $usuario->can('despesas.editar');
    }

    public function delete(User $usuario, Recorrencia $recorrencia): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
