<?php

namespace App\Filament\Resources\Recorrencias\Pages\Concerns;

use App\Models\Recorrencia;
use Filament\Notifications\Notification;

/**
 * Ao salvar, gera na hora as despesas que faltam (mês corrente e seguinte), em vez
 * de esperar o agendador da madrugada.
 */
trait GeraDespesasAoSalvar
{
    protected function gerarDespesas(): void
    {
        /** @var Recorrencia $recorrencia */
        $recorrencia = $this->getRecord();
        $criadas = $recorrencia->gerarDespesas();

        if ($criadas > 0) {
            Notification::make()
                ->title($criadas === 1 ? '1 despesa gerada' : "{$criadas} despesas geradas")
                ->body('Estão em Financeiro › Despesas.')
                ->success()
                ->send();
        }
    }
}
