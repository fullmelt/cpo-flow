<?php

namespace App\Filament\Resources\Recorrencias\Tables;

use App\Enums\TipoValorRecorrencia;
use App\Integracoes\Conectores;
use App\Models\Recorrencia;
use App\Support\Dinheiro;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RecorrenciasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fornecedor', 'categoria.pai.pai']))
            ->defaultSort('descricao')
            ->columns([
                TextColumn::make('descricao')
                    ->label('Descrição')
                    ->description(fn (Recorrencia $record): ?string => $record->fornecedor?->nome)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('categoria.nome')
                    ->label('Categoria')
                    ->formatStateUsing(fn (Recorrencia $record): string => $record->categoria->nomeCompleto()),
                TextColumn::make('tipo_valor')
                    ->label('Valor')
                    ->badge()
                    ->formatStateUsing(fn (Recorrencia $record): string => match ($record->tipo_valor) {
                        TipoValorRecorrencia::Fixo => Dinheiro::formatar($record->valor_centavos),
                        TipoValorRecorrencia::Integracao => Conectores::opcoes()[$record->integracao] ?? 'Integração',
                        default => $record->tipo_valor->rotulo(),
                    })
                    ->color(fn (Recorrencia $record): string => $record->tipo_valor->cor())
                    // Valor ou nome da integração: texto normal, sem caixa alta.
                    ->extraAttributes(['class' => 'cpo-etiqueta-texto']),
                TextColumn::make('dia_vencimento')
                    ->label('Vencimento')
                    ->formatStateUsing(fn (Recorrencia $record): string => $record->descricaoVencimento()),
                TextColumn::make('inicio')
                    ->label('Período')
                    ->formatStateUsing(fn (Recorrencia $record): string => $record->inicio->format('m/Y').' a '.($record->fim?->format('m/Y') ?? 'sem fim')),
                IconColumn::make('ativa')
                    ->label('Ativa')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('tipo_valor')
                    ->label('Valor')
                    ->options(TipoValorRecorrencia::opcoes()),
                TernaryFilter::make('ativa')
                    ->label('Ativa'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
