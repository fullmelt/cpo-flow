<?php

namespace App\Filament\Resources\Faturas\Actions;

use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Campos\CampoValor;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

final class LancarEmDespesaAction
{
    public static function make(): Action
    {
        return Action::make('lancarEmDespesa')
            ->label('Lançar em despesa')
            ->icon(Heroicon::OutlinedLink)
            ->color('success')
            ->authorize('conferir')
            ->modalHeading('Lançar em uma despesa que já existe')
            ->modalDescription('O valor e o vencimento abaixo vão para a despesa escolhida, e o PDF vira anexo dela.')
            ->modalSubmitActionLabel('Lançar')
            ->fillForm(fn (FaturaRecebida $record): array => [
                'valor_centavos' => $record->valor_centavos,
                'vencimento' => $record->vencimento?->toDateString(),
            ])
            ->schema([
                Select::make('despesa_id')
                    ->label('Despesa')
                    ->options(fn (FaturaRecebida $record): array => self::despesasEmAberto($record))
                    ->searchable()
                    ->required()
                    ->helperText('Despesas em aberto. As do fornecedor da fatura e as que aguardam valor aparecem primeiro.'),
                CampoValor::make('valor_centavos')
                    ->label('Valor')
                    ->required(),
                DatePicker::make('vencimento')
                    ->label('Vencimento')
                    ->required(),
            ])
            ->action(function (FaturaRecebida $record, array $data, Action $action): void {
                try {
                    $record->lancarEm(
                        Despesa::findOrFail($data['despesa_id']),
                        $data['valor_centavos'],
                        Carbon::parse($data['vencimento']),
                        auth()->id(),
                    );
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Fatura lançada na despesa')->success()->send();
            });
    }

    /**
     * @return array<int, string>
     */
    private static function despesasEmAberto(FaturaRecebida $fatura): array
    {
        return Despesa::query()
            ->emAberto()
            ->with('fornecedor')
            ->orderBy('vencimento')
            ->limit(500)
            ->get()
            // As mais prováveis primeiro: mesmo fornecedor, depois as que aguardam valor.
            ->sortBy(fn (Despesa $despesa): array => [
                $despesa->fornecedor_id === $fatura->fornecedor_id && $fatura->fornecedor_id !== null ? 0 : 1,
                $despesa->situacao === SituacaoDespesa::AguardandoValor ? 0 : 1,
                $despesa->vencimento->toDateString(),
            ])
            ->mapWithKeys(fn (Despesa $despesa): array => [$despesa->id => implode(' · ', array_filter([
                $despesa->descricao,
                $despesa->fornecedor?->nome,
                'vence '.$despesa->vencimento->format('d/m/Y'),
                $despesa->valor_centavos === null ? 'aguardando valor' : Dinheiro::formatar($despesa->valor_centavos),
            ]))])
            ->all();
    }
}
