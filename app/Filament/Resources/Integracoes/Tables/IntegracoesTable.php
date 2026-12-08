<?php

namespace App\Filament\Resources\Integracoes\Tables;

use App\Models\Importacao;
use App\Models\Integracao;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class IntegracoesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->columns([
                TextColumn::make('chave')
                    ->label('Integração')
                    ->formatStateUsing(fn (Integracao $record): string => $record->conector()->nome())
                    ->description(fn (Integracao $record): string => $record->conector()->descricao())
                    ->wrap(),
                IconColumn::make('ativa')
                    ->label('Ativa')
                    ->boolean(),
                TextColumn::make('credenciais_status')
                    ->label('Credenciais')
                    ->state(fn (Integracao $record): string => $record->estaConfigurada() ? 'Informadas' : 'Faltam')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Informadas' ? 'success' : 'warning'),
                TextColumn::make('ultima_importacao')
                    ->label('Última importação')
                    ->state(function (Integracao $record): ?string {
                        $ultima = Importacao::query()->where('integracao', $record->chave)->latest('id')->first();

                        return $ultima ? $ultima->created_at->format('d/m/Y H:i').' · '.$ultima->situacao->rotulo() : null;
                    })
                    ->placeholder('Nenhuma'),
            ])
            ->recordActions([
                EditAction::make()->label('Configurar'),
            ]);
    }
}
