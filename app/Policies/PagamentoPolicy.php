<?php

namespace App\Policies;

use App\Models\Pagamento;
use App\Models\User;

/**
 * Pagamento só nasce e é estornado pela despesa (DespesaPolicy). Aqui fica
 * apenas a leitura; nada se edita nem se exclui.
 */
class PagamentoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, Pagamento $pagamento): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Pagamento $pagamento): bool
    {
        return false;
    }

    public function delete(User $usuario, Pagamento $pagamento): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
