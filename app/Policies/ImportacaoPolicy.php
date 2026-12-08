<?php

namespace App\Policies;

use App\Models\Importacao;
use App\Models\User;

/**
 * Histórico de importações: leitura para quem vê despesas, e mais nada.
 */
class ImportacaoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, Importacao $importacao): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Importacao $importacao): bool
    {
        return false;
    }

    public function delete(User $usuario, Importacao $importacao): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
