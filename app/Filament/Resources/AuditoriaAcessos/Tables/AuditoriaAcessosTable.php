<?php

namespace App\Filament\Resources\AuditoriaAcessos\Tables;

use App\Enums\EventoAcesso;
use App\Filament\Filtros\Periodo;
use App\Models\AuditoriaAcesso;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditoriaAcessosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('evento')
                    ->label('Evento')
                    ->badge()
                    ->formatStateUsing(fn (EventoAcesso $state): string => $state->rotulo())
                    ->color(fn (EventoAcesso $state): string => $state->cor()),
                TextColumn::make('usuario.name')
                    ->label('Usuário')
                    ->placeholder('—')
                    ->description(fn (AuditoriaAcesso $record): ?string => $record->user_id ? null : $record->email_tentado)
                    ->searchable(),
                TextColumn::make('email_tentado')
                    ->label('E-mail digitado')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ip')
                    ->label('IP')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('user_agent')
                    ->label('Navegador')
                    ->limit(60)
                    ->tooltip(fn (AuditoriaAcesso $record): ?string => $record->user_agent)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('evento')
                    ->label('Evento')
                    ->options(EventoAcesso::opcoes())
                    ->multiple(),
                SelectFilter::make('user_id')
                    ->label('Usuário')
                    ->relationship('usuario', 'name')
                    ->searchable()
                    ->preload(),
                Periodo::make(),
            ]);
    }
}
