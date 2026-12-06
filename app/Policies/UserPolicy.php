<?php

namespace App\Policies;

use App\Models\User;

/**
 * Usuários são gerenciados só por quem tem "usuarios.gerenciar".
 * Ninguém apaga usuário: quem sai é desativado, e a trilha continua apontando para ele.
 */
class UserPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function view(User $usuario, User $alvo): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function update(User $usuario, User $alvo): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function delete(User $usuario, User $alvo): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
