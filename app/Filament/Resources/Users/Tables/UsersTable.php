<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Perfil')
                    ->badge(),
                IconColumn::make('ativo')
                    ->label('Ativo')
                    ->boolean(),
                IconColumn::make('dois_fatores')
                    ->label('2FA')
                    ->state(fn (User $record): bool => filled($record->app_authentication_secret))
                    ->boolean()
                    ->tooltip(fn (bool $state): string => $state ? 'Configurado' : 'Pendente: será pedido no próximo acesso'),
                TextColumn::make('ultimo_acesso_em')
                    ->label('Último acesso')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Nunca acessou')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('perfil')
                    ->label('Perfil')
                    ->relationship('roles', 'name'),
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
