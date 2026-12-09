<?php

namespace App\Filament\Resources\Despesas\RelationManagers;

use App\Models\Pagamento;
use App\Support\Arquivos;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

/**
 * Histórico de pagamentos da despesa, inclusive os estornados. Só leitura:
 * pagar e estornar ficam nas ações da despesa.
 */
class PagamentosRelationManager extends RelationManager
{
    protected static string $relationship = 'pagamentos';

    protected static ?string $title = 'Pagamentos';

    protected static ?string $modelLabel = 'pagamento';

    protected static ?string $pluralModelLabel = 'pagamentos';

    /**
     * Pagar e estornar acontecem nas ações da página; o evento faz a tabela se redesenhar.
     */
    #[On('pagamentos-alterados')]
    public function recarregar(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['conta', 'registrador', 'estornador']))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nenhum pagamento registrado')
            ->paginated(false)
            ->columns([
                TextColumn::make('pago_em')
                    ->label('Pago em')
                    ->date('d/m/Y')
                    ->fontFamily(FontFamily::Mono),
                TextColumn::make('valor_centavos')
                    ->label('Valor')
                    ->money('BRL', divideBy: 100, locale: 'pt_BR')
                    ->fontFamily(FontFamily::Mono),
                TextColumn::make('conta.nome')
                    ->label('Pago com')
                    ->placeholder('—'),
                TextColumn::make('nome_comprovante')
                    ->label('Comprovante')
                    ->state(fn (Pagamento $record): ?string => $record->comprovante ? ($record->nome_comprovante ?? basename($record->comprovante)) : null)
                    ->url(fn (Pagamento $record): ?string => $record->comprovante ? Arquivos::link($record->comprovante) : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->icon('heroicon-o-paper-clip')
                    ->placeholder('—'),
                TextColumn::make('registrador.name')
                    ->label('Registrado por')
                    ->description(fn (Pagamento $record): string => $record->created_at->format('d/m/Y H:i')),
                TextColumn::make('estornado_em')
                    ->label('Situação')
                    ->badge()
                    ->state(fn (Pagamento $record): string => $record->estaEstornado() ? 'Estornado' : 'Válido')
                    ->color(fn (Pagamento $record): string => $record->estaEstornado() ? 'danger' : 'success')
                    ->description(fn (Pagamento $record): ?string => $record->estaEstornado()
                        ? sprintf('%s por %s: %s', $record->estornado_em->format('d/m/Y H:i'), $record->estornador?->name ?? '—', $record->motivo_estorno)
                        : null)
                    ->wrap(),
            ]);
    }
}
