<?php

namespace App\Filament\Resources\Perfis\Tables;

use App\Models\Perfil;
use App\Support\Perfis;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PerfisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('permissions')->withCount('users'))
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Perfil')
                    ->weight('bold')
                    ->description(fn (Perfil $record): ?string => $record->descricao)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('permissoes')
                    ->label('Permissões')
                    ->state(fn (Perfil $record): array => $record->ehAdministrador()
                        ? ['Todas, sempre']
                        : Perfis::rotulos($record->nomesDasPermissoes()))
                    ->badge()
                    ->color(fn (Perfil $record): string => $record->ehAdministrador() ? 'success' : 'gray')
                    // Frases longas: texto normal, sem caixa alta (public/css/cpo-visual.css).
                    ->extraAttributes(['class' => 'cpo-etiqueta-texto'])
                    ->placeholder('Nenhuma')
                    ->wrap(),
                TextColumn::make('users_count')
                    ->label('Usuários')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
