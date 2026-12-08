<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class AprovarDespesaAction
{
    public static function make(): Action
    {
        return Action::make('aprovar')
            ->label('Aprovar')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('aprovar')
            ->requiresConfirmation()
            ->modalHeading(fn (Despesa $record): string => 'Aprovar: '.$record->descricao)
            ->modalDescription(fn (Despesa $record): string => sprintf(
                '%s, vencimento em %s. Depois de aprovada, a despesa pode ser paga.',
                Dinheiro::formatar($record->valor_centavos),
                $record->vencimento->format('d/m/Y'),
            ))
            ->modalSubmitActionLabel('Aprovar')
            ->action(function (Despesa $record, Action $action): void {
                try {
                    $record->aprovar();
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Despesa aprovada')->success()->send();
            });
    }
}
