<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Despesa;
use App\Painel\Resumo;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Despesas em aberto que vencem nos próximos 30 dias, com as atrasadas no topo.
 */
class ProximosVencimentos extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public const DIAS = 30;

    public static function canView(): bool
    {
        return auth()->user()?->can('despesas.ver') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Próximos vencimentos')
            ->description('Em aberto, com vencimento até '.today()->addDays(self::DIAS)->format('d/m/Y').'; as atrasadas aparecem primeiro.')
            ->query(fn (): Builder => Despesa::query()
                ->emAberto()
                ->whereDate('vencimento', '<=', today()->addDays(self::DIAS))
                ->when(Resumo::dosFiltros($this->pageFilters)->centroCustoId, fn (Builder $query, int $id) => $query->where('centro_custo_id', $id))
                ->with('fornecedor'))
            ->defaultSort('vencimento')
            ->columns([
                TextColumn::make('vencimento')
                    ->label('Vencimento')
                    ->date('d/m/Y')
                    ->fontFamily(FontFamily::Mono)
                    ->color(fn (Despesa $record): ?string => $record->estaAtrasada() ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('descricao')
                    ->label('Descrição')
                    ->wrap(),
                TextColumn::make('fornecedor.nome')
                    ->label('Fornecedor')
                    ->placeholder('—'),
                TextColumn::make('valor_centavos')
                    ->label('Valor')
                    ->money('BRL', divideBy: 100, locale: 'pt_BR')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('Sem valor')
                    ->alignEnd(),
                TextColumn::make('situacao')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn (Despesa $record): string => $record->exibicaoSituacao()['rotulo'])
                    ->color(fn (Despesa $record): string => $record->exibicaoSituacao()['cor']),
            ])
            ->recordUrl(fn (Despesa $record): string => DespesaResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nada vencendo nos próximos '.self::DIAS.' dias')
            ->paginated([10])
            ->defaultPaginationPageOption(10);
    }
}
