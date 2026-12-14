<?php

namespace App\Filament\Resources\Despesas\Pages;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoDespesa;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Despesa;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListDespesas extends ListRecords
{
    protected static string $resource = DespesaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importar')
                ->label('Importar planilha')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(fn (): string => route('importar-planilha'))
                ->visible(fn (): bool => (bool) auth()->user()?->can('importar', Despesa::class)),
            CreateAction::make()->label('Nova despesa'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'em_aberto' => Tab::make('Em aberto')
                ->modifyQueryUsing(fn (Builder $query) => $query->emAberto()),
            'para_aprovar' => Tab::make('Para aprovar')
                ->modifyQueryUsing(fn (Builder $query) => $query->paraAprovar())
                ->badge(fn (): ?int => Despesa::query()->paraAprovar()->count() ?: null)
                ->badgeColor('warning')
                // Só aparece se a aprovação estiver ligada ou ainda houver despesa esperando.
                ->visible(fn (): bool => RegrasDeAprovacao::atuais()->exigir || Despesa::query()->paraAprovar()->exists()),
            'atrasadas' => Tab::make('Atrasadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->atrasadas())
                ->badge(fn (): ?int => Despesa::query()->atrasadas()->count() ?: null)
                ->badgeColor('danger'),
            'aguardando_valor' => Tab::make('Aguardando valor')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('situacao', SituacaoDespesa::AguardandoValor))
                ->badge(fn (): ?int => Despesa::query()->where('situacao', SituacaoDespesa::AguardandoValor)->count() ?: null)
                ->badgeColor('warning'),
            'pagas' => Tab::make('Pagas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('situacao', SituacaoDespesa::Paga)),
            'canceladas' => Tab::make('Canceladas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('situacao', SituacaoDespesa::Cancelada)),
            'todas' => Tab::make('Todas'),
        ];
    }
}
