<?php

namespace App\Policies;

use App\Models\Perfil;
use App\Models\User;

/**
 * Perfis são de quem gerencia usuários. O Administrador não se edita (tem
 * sempre tudo); os perfis prontos não se excluem; os criados na tela, só
 * quando ninguém os usa.
 */
class PerfilPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function view(User $usuario, Perfil $perfil): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('usuarios.gerenciar');
    }

    public function update(User $usuario, Perfil $perfil): bool
    {
        return $usuario->can('usuarios.gerenciar') && ! $perfil->ehAdministrador();
    }

    public function delete(User $usuario, Perfil $perfil): bool
    {
        return $usuario->can('usuarios.gerenciar') && $perfil->podeSerExcluido();
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
