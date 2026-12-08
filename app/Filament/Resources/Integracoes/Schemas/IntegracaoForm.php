<?php

namespace App\Filament\Resources\Integracoes\Schemas;

use App\Models\Integracao;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class IntegracaoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(fn (?Integracao $record): string => $record?->conector()->nome() ?? 'Integração')
                    ->description(fn (?Integracao $record): ?string => $record?->conector()->descricao())
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('ativa')
                            ->label('Ativa')
                            ->helperText('Ativa: depois que o mês termina, o valor das despesas desta integração é buscado toda madrugada até dar certo (ou pelo botão "Importar valor" na despesa).'),
                    ]),
                Section::make('Credenciais')
                    ->description(fn (?Integracao $record): string => $record?->estaConfigurada()
                        ? 'Salvas e criptografadas. Deixe em branco para manter; preencha só para trocar.'
                        : 'Ainda não informadas.')
                    ->statePath('credenciais_novas')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema(fn (?Integracao $record): array => $record?->conector()->camposDeCredenciais() ?? []),
                Section::make('Configuração')
                    ->statePath('configuracao')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema(fn (?Integracao $record): array => $record?->conector()->camposDeConfiguracao() ?? []),
            ]);
    }
}
