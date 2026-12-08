<?php

namespace App\Policies;

use App\Models\Integracao;
use App\Models\User;

/**
 * Integrações guardam credenciais de terceiros: só quem tem "integracoes.configurar"
 * (Administrador) vê e altera. As linhas nascem do código (uma por conector).
 */
class IntegracaoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('integracoes.configurar');
    }

    public function view(User $usuario, Integracao $integracao): bool
    {
        return $usuario->can('integracoes.configurar');
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Integracao $integracao): bool
    {
        return $usuario->can('integracoes.configurar');
    }

    public function delete(User $usuario, Integracao $integracao): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
