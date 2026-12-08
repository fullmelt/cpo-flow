<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Integracoes\ImportadorDeValor;
use App\Models\Despesa;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

final class ImportarValorAction
{
    public static function make(): Action
    {
        return Action::make('importarValor')
            ->label('Importar valor')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('info')
            ->authorize('importarValor')
            ->requiresConfirmation()
            ->modalHeading('Importar valor da integração')
            ->modalDescription('Busca o custo do mês no sistema de origem e converte para real pela cotação do Banco Central.')
            ->modalSubmitActionLabel('Importar')
            ->action(function (Despesa $record, Action $action): void {
                try {
                    $importacao = app(ImportadorDeValor::class)->importar($record, auth()->id());
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title('Não foi possível importar')->body($erro->getMessage())->danger()->persistent()->send();
                    $action->halt();
                }

                Notification::make()
                    ->title('Valor importado: '.Dinheiro::formatar($importacao->valor_centavos))
                    ->success()
                    ->send();
            })
            ->after(fn (Component $livewire) => $livewire->dispatch('importacoes-alteradas'));
    }
}
