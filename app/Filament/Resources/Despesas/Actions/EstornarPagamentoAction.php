<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

final class EstornarPagamentoAction
{
    public static function make(): Action
    {
        return Action::make('estornarPagamento')
            ->label('Estornar pagamento')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->authorize('estornarPagamento')
            ->modalHeading('Estornar pagamento')
            ->modalDescription('O pagamento fica registrado como estornado e a despesa volta para "a pagar".')
            ->modalSubmitActionLabel('Estornar')
            ->schema([
                Textarea::make('motivo')
                    ->label('Motivo')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (Despesa $record, array $data, Action $action): void {
                try {
                    $record->estornarPagamento($data['motivo']);
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Pagamento estornado')->success()->send();

            })
            // Atualiza o histórico de pagamentos, que é outro componente na mesma página.
            ->after(fn (Component $livewire) => $livewire->dispatch('pagamentos-alterados'));
    }
}
