<?php

namespace App\Filament\Resources\Perfis\Schemas;

use App\Models\Perfil;
use App\Support\Perfis;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PerfilForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Perfil')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(60)
                            ->unique(table: 'roles', column: 'name', ignoreRecord: true)
                            // O deploy procura os perfis prontos pelo nome: renomear criaria outro igual.
                            ->disabled(fn (?Perfil $record): bool => $record?->ehPadrao() ?? false)
                            ->helperText(fn (?Perfil $record): ?string => $record?->ehPadrao() ? 'Perfil pronto do sistema: o nome não muda.' : null),
                        TextInput::make('descricao')
                            ->label('Descrição')
                            ->helperText('Aparece ao escolher o perfil no cadastro de usuário.')
                            ->maxLength(255),
                    ]),
                Section::make('Permissões')
                    ->description('O que quem tem este perfil pode fazer. Ver despesas também dá acesso ao painel e aos cadastros, só para consulta.')
                    ->columnSpanFull()
                    ->components([
                        CheckboxList::make('permissoes')
                            ->hiddenLabel()
                            ->options(Perfis::PERMISSOES)
                            ->columns(2)
                            ->bulkToggleable()
                            ->dehydrated(false),
                    ]),
            ]);
    }
}
