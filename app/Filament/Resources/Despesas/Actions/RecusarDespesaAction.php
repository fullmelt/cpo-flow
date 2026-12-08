<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class RecusarDespesaAction
{
    public static function make(): Action
    {
        return Action::make('recusar')
            ->label('Recusar')
            ->icon(Heroicon::OutlinedHandThumbDown)
            ->color('danger')
            ->authorize('recusar')
            ->modalHeading(fn (Despesa $record): string => 'Recusar: '.$record->descricao)
            ->modalDescription('A despesa não pode ser paga enquanto estiver recusada. Quem lançou vê o motivo e pode corrigir (ela volta para aprovação) ou cancelar.')
            ->modalSubmitActionLabel('Recusar')
            ->schema([
                Textarea::make('motivo')
                    ->label('Motivo da recusa')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (Despesa $record, array $data, Action $action): void {
                try {
                    $record->recusar($data['motivo']);
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Despesa recusada')->success()->send();
            });
    }
}
