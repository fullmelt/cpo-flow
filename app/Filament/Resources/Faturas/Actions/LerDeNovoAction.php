<?php

namespace App\Filament\Resources\Faturas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\FaturaRecebida;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class LerDeNovoAction
{
    public static function make(): Action
    {
        return Action::make('lerDeNovo')
            ->label('Ler de novo')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->authorize('conferir')
            ->requiresConfirmation()
            ->modalHeading('Ler a fatura de novo')
            ->modalDescription('Útil depois de uma falha ou de cadastrar o CNPJ no fornecedor: o sistema lê o PDF outra vez e tenta achar a despesa.')
            ->modalSubmitActionLabel('Ler de novo')
            ->action(function (FaturaRecebida $record, Action $action): void {
                try {
                    $record->lerDeNovo();
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                $record->refresh();

                Notification::make()
                    ->title('Leitura refeita: '.mb_strtolower($record->situacao->rotulo()))
                    ->body($record->motivo)
                    ->success()
                    ->send();
            });
    }
}
