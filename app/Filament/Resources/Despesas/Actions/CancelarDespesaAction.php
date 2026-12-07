<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class CancelarDespesaAction
{
    public static function make(): Action
    {
        return Action::make('cancelar')
            ->label('Cancelar despesa')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('gray')
            ->authorize('cancelar')
            ->modalHeading('Cancelar despesa')
            ->modalDescription('A despesa sai das contas em aberto, mas continua no histórico.')
            ->modalSubmitActionLabel('Cancelar despesa')
            ->modalCancelActionLabel('Voltar')
            ->schema([
                Textarea::make('motivo')
                    ->label('Motivo')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (Despesa $record, array $data, Action $action): void {
                try {
                    $record->cancelar($data['motivo']);
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Despesa cancelada')->success()->send();
            });
    }
}
