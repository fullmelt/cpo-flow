<?php

namespace App\Filament\Resources\Faturas\Tables;

use App\Enums\SituacaoFatura;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\FaturaRecebida;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FaturasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['despesa', 'fornecedor']))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nenhuma fatura aqui')
            ->emptyStateDescription('Os PDFs deixados na pasta do Drive aparecem nesta lista em até uma hora.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Recebida em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('nome_arquivo')
                    ->label('Arquivo')
                    ->description(fn (FaturaRecebida $record): ?string => $record->resumoDaLeitura() ?: null)
                    ->searchable(['nome_arquivo', 'fornecedor_nome', 'numero_documento'])
                    ->wrap(),
                TextColumn::make('situacao')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn (SituacaoFatura $state): string => $state->rotulo())
                    ->color(fn (SituacaoFatura $state): string => $state->cor()),
                TextColumn::make('motivo')
                    ->label('Por quê')
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('despesa.descricao')
                    ->label('Despesa')
                    ->url(fn (FaturaRecebida $record): ?string => $record->despesa_id
                        ? DespesaResource::getUrl('view', ['record' => $record->despesa_id])
                        : null)
                    ->color('primary')
                    ->description(fn (FaturaRecebida $record): ?string => match (true) {
                        $record->situacao !== SituacaoFatura::Lancada => null,
                        $record->resolvida_por === null => 'Lançada pelo sistema',
                        default => 'Conferida por '.($record->resolvedor?->name ?? 'usuário removido'),
                    })
                    ->placeholder('—'),
            ])
            ->recordActions([
                ViewAction::make()->label(fn (FaturaRecebida $record): string => $record->situacao->pendente() ? 'Conferir' : 'Ver'),
            ]);
    }
}
