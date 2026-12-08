<?php

namespace App\Policies;

use App\Models\FaturaRecebida;
use App\Models\User;

/**
 * Faturas chegam sozinhas (do Drive): ninguém cria nem exclui. Quem vê
 * despesas vê as faturas; quem lança despesas confere (lançar, descartar, ler de novo).
 */
class FaturaRecebidaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, FaturaRecebida $fatura): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function conferir(User $usuario, FaturaRecebida $fatura): bool
    {
        return $usuario->can('despesas.editar') && $fatura->situacao->pendente();
    }

    /**
     * Buscar agora na pasta do Drive, sem esperar a rotina de hora em hora.
     */
    public function buscar(User $usuario): bool
    {
        return $usuario->can('integracoes.executar');
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, FaturaRecebida $fatura): bool
    {
        return false;
    }

    public function delete(User $usuario, FaturaRecebida $fatura): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
