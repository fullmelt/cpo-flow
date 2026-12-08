<?php

namespace App\Filament\Pages;

use App\Models\CentroCusto;
use App\Painel\Resumo;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Página inicial: indicadores, gráficos e próximos vencimentos, filtrados por mês de
 * competência e centro de custo. Os widgets ficam em App\Filament\Widgets e as contas
 * em App\Painel\Resumo.
 */
class Painel extends Dashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Painel';

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Select::make('mes')
                        ->label('Mês de competência')
                        ->options(fn (): array => Resumo::opcoesDeMes())
                        ->default(now()->format('Y-m'))
                        ->selectablePlaceholder(false),
                    Select::make('centro_custo_id')
                        ->label('Centro de custo')
                        ->options(fn (): array => CentroCusto::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id')->all())
                        ->placeholder('Todos')
                        ->searchable(),
                ])
                ->columns(['sm' => 2, 'lg' => 4])
                ->columnSpanFull(),
        ]);
    }
}
