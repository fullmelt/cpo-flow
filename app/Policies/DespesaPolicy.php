<?php

namespace App\Policies;

use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\User;

/**
 * Despesa paga ou cancelada não se edita: para mexer numa despesa paga,
 * estorne o pagamento antes. Ninguém exclui despesa; cancela, com motivo.
 * Despesa aguardando aprovação ou recusada não se paga.
 */
class DespesaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function view(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('despesas.ver');
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('despesas.editar');
    }

    /**
     * Importar planilha. Linhas já pagas pedem também pagamentos.registrar
     * (conferido linha a linha pelo ImportadorDePlanilha).
     */
    public function importar(User $usuario): bool
    {
        return $usuario->can('despesas.importar');
    }

    public function update(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('despesas.editar') && ! $despesa->situacao->encerrada();
    }

    public function cancelar(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('despesas.editar') && ! $despesa->situacao->encerrada();
    }

    public function registrarPagamento(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('pagamentos.registrar')
            && $despesa->situacao === SituacaoDespesa::APagar
            && ! $despesa->aprovacao?->impedePagamento();
    }

    /**
     * Quem lançou a despesa não decide sobre ela.
     */
    public function aprovar(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('despesas.aprovar') && $despesa->podeSerDecididaPor($usuario);
    }

    public function recusar(User $usuario, Despesa $despesa): bool
    {
        return $this->aprovar($usuario, $despesa);
    }

    public function estornarPagamento(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('pagamentos.registrar') && $despesa->situacao === SituacaoDespesa::Paga;
    }

    public function importarValor(User $usuario, Despesa $despesa): bool
    {
        return $usuario->can('integracoes.executar')
            && $despesa->situacao === SituacaoDespesa::AguardandoValor
            && $despesa->integracaoDeOrigem() !== null;
    }

    public function delete(User $usuario, Despesa $despesa): bool
    {
        return false;
    }

    public function deleteAny(User $usuario): bool
    {
        return false;
    }
}
