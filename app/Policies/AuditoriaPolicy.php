<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Vale para as duas trilhas (acessos e ações): só leitura, para quem tem
 * "auditoria.ver". Criar, editar e apagar ficam negados para todos.
 */
class AuditoriaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('auditoria.ver');
    }

    public function view(User $usuario, Model $registro): bool
    {
        return $usuario->can('auditoria.ver');
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Model $registro): bool
    {
        return false;
    }

    public function delete(User $usuario, Model $registro): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
