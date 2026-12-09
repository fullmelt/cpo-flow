<?php

namespace App\Filament\Resources\Despesas\Tables;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Filament\Filtros\Periodo;
use App\Filament\Resources\Despesas\Actions\AprovarDespesaAction;
use App\Filament\Resources\Despesas\Actions\CancelarDespesaAction;
use App\Filament\Resources\Despesas\Actions\MoverDeMes;
use App\Filament\Resources\Despesas\Actions\RegistrarPagamentoAction;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\PlanilhaImportada;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DespesasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fornecedor', 'categoria.pai']))
            ->defaultSort('vencimento')
            ->striped()
            ->columns([
                TextColumn::make('vencimento')
                    ->label('Vencimento')
                    ->date('d/m/Y')
                    ->fontFamily(FontFamily::Mono)
                    ->sortable(),
                TextColumn::make('descricao')
                    ->label('Descrição')
                    ->description(fn (Despesa $record): ?string => $record->fornecedor?->nome)
                    ->searchable(['descricao', 'numero_documento'])
                    ->wrap(),
                TextColumn::make('fornecedor.nome')
                    ->label('Fornecedor')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('categoria.nome')
                    ->label('Categoria')
                    ->formatStateUsing(fn (Despesa $record): string => $record->categoria->nomeCompleto()),
                TextColumn::make('competencia')
                    ->label('Competência')
                    ->date('m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('numero_documento')
                    ->label('Nº do documento')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('valor_centavos')
                    ->label('Valor')
                    ->money('BRL', divideBy: 100, locale: 'pt_BR')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('A definir')
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Sum::make()->label('Total')->money('BRL', divideBy: 100, locale: 'pt_BR')),
                TextColumn::make('situacao')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn (Despesa $record): string => $record->exibicaoSituacao()['rotulo'])
                    ->color(fn (Despesa $record): string => $record->exibicaoSituacao()['cor']),
                TextColumn::make('aprovacao')
                    ->label('Aprovação')
                    ->badge()
                    ->formatStateUsing(fn (SituacaoAprovacao $state): string => $state->rotulo())
                    ->color(fn (SituacaoAprovacao $state): string => $state->cor())
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('situacao')
                    ->label('Situação')
                    ->options(SituacaoDespesa::opcoes())
                    ->multiple(),
                SelectFilter::make('aprovacao')
                    ->label('Aprovação')
                    ->options(SituacaoAprovacao::opcoes()),
                SelectFilter::make('fornecedor')
                    ->label('Fornecedor')
                    ->relationship('fornecedor', 'nome')
                    ->searchable()
                    ->preload()
                    ->multiple(),
                SelectFilter::make('categoria')
                    ->label('Categoria')
                    ->options(fn (): array => Categoria::opcoesParaSelecao())
                    // Escolher uma categoria principal traz também as subcategorias dela.
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $id) => $q->whereHas(
                            'categoria',
                            fn (Builder $c) => $c->where('id', $id)->orWhere('categoria_pai_id', $id),
                        ),
                    ))
                    ->searchable(),
                SelectFilter::make('recorrencia')
                    ->label('Recorrência')
                    ->relationship('recorrencia', 'descricao')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('centro_custo')
                    ->label('Centro de custo')
                    ->relationship('centroCusto', 'nome')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('planilha_importada_id')
                    ->label('Planilha importada')
                    ->options(fn (): array => PlanilhaImportada::query()->latest('id')->limit(50)->get()
                        ->mapWithKeys(fn (PlanilhaImportada $planilha): array => [$planilha->id => $planilha->rotulo()])
                        ->all())
                    ->visible(fn (): bool => PlanilhaImportada::query()->exists()),
                Periodo::make('vencimento', 'periodo_vencimento', 'Vencimento'),
                Periodo::make('competencia', 'periodo_competencia', 'Competência'),
            ])
            ->filtersFormColumns(2)
            ->recordUrl(fn (Despesa $record): string => DespesaResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                AprovarDespesaAction::make()->iconButton()->tooltip('Aprovar'),
                RegistrarPagamentoAction::make()->iconButton()->tooltip('Registrar pagamento'),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    CancelarDespesaAction::make(),
                ]),
            ])
            // Só dá para marcar o que ainda pode mudar (nem paga, nem cancelada).
            ->checkIfRecordIsSelectableUsing(fn (Despesa $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->toolbarActions([
                BulkAction::make('moverDeMes')
                    ->label('Mover para outro mês')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->modalHeading('Mover as contas marcadas para outro mês')
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Mover')
                    ->schema(MoverDeMes::campos(fn (): CarbonImmutable => CarbonImmutable::today()))
                    ->visible(fn (): bool => auth()->user()?->can('despesas.editar') ?? false)
                    ->action(fn (Collection $records, array $data) => MoverDeMes::executar($records, $data['mes']))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
