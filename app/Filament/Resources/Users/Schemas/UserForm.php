<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Support\Perfis;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Dados de acesso')
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (string $state): string => mb_strtolower(trim($state))),
                        TextInput::make('password')
                            ->label(fn (string $operation): string => $operation === 'create' ? 'Senha inicial' : 'Nova senha')
                            ->helperText(fn (string $operation): string => $operation === 'create'
                                ? 'Mínimo de 12 caracteres, com letras e números. Passe à pessoa por um canal seguro; no primeiro acesso ela configura o 2FA.'
                                : 'Deixe em branco para manter a senha atual.')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->rule(Password::default())
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->columnSpanFull(),
                    ]),
                Section::make('Perfil e situação')
                    ->components([
                        Radio::make('perfil')
                            ->label('Perfil')
                            ->options(Perfis::opcoes())
                            ->required()
                            ->default(Perfis::CONSULTA)
                            // Evita que um administrador tire o próprio acesso por engano.
                            ->disabled(fn (?User $record): bool => $record?->is(auth()->user()) ?? false)
                            ->dehydrated(false),
                        Toggle::make('ativo')
                            ->label('Acesso ativo')
                            ->helperText('Desativar encerra a sessão da pessoa na próxima ação dela. O histórico é mantido.')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => $record?->is(auth()->user()) ?? false),
                    ]),
            ]);
    }
}
