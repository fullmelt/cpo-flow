<?php

namespace App\Filament\Resources\Faturas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\FaturaRecebida;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class DescartarFaturaAction
{
    public static function make(): Action
    {
        return Action::make('descartar')
            ->label('Descartar')
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('gray')
            ->authorize('conferir')
            ->modalHeading('Descartar fatura')
            ->modalDescription('A fatura sai da fila e não vira despesa. Ela continua no histórico, com o motivo.')
            ->modalSubmitActionLabel('Descartar')
            ->schema([
                Textarea::make('motivo')
                    ->label('Motivo')
                    ->placeholder('Ex.: arquivo errado, fatura já lançada à mão')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (FaturaRecebida $record, array $data, Action $action): void {
                try {
                    $record->descartar($data['motivo'], auth()->id());
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Fatura descartada')->success()->send();
            });
    }
}
