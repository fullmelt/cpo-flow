<?php

namespace App\Filament\Resources\Atividades\Tables;

use App\Filament\Filtros\Periodo;
use App\Models\User;
use App\Support\DescricaoAtividade;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;

class AtividadesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['causer', 'subject']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('causer.name')
                    ->label('Quem')
                    ->placeholder('Sistema'),
                TextColumn::make('event')
                    ->label('Ação')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => DescricaoAtividade::evento($state)),
                TextColumn::make('subject_type')
                    ->label('Registro')
                    ->formatStateUsing(fn (Activity $record): string => DescricaoAtividade::tipo($record->subject_type).' #'.$record->subject_id),
                TextColumn::make('campos')
                    ->label('Campos alterados')
                    ->state(fn (Activity $record): string => implode(', ', array_column(DescricaoAtividade::alteracoes($record), 'campo')))
                    ->placeholder('—')
                    ->limit(50),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Ação')
                    ->options(DescricaoAtividade::EVENTOS)
                    ->multiple(),
                SelectFilter::make('subject_type')
                    ->label('Tipo de registro')
                    ->options(DescricaoAtividade::TIPOS),
                SelectFilter::make('causer_id')
                    ->label('Quem')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                Periodo::make(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
