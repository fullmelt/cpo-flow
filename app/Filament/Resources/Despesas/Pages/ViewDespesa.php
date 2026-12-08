<?php

namespace App\Filament\Resources\Despesas\Pages;

use App\Filament\Resources\Despesas\Actions\AprovarDespesaAction;
use App\Filament\Resources\Despesas\Actions\CancelarDespesaAction;
use App\Filament\Resources\Despesas\Actions\EstornarPagamentoAction;
use App\Filament\Resources\Despesas\Actions\ImportarValorAction;
use App\Filament\Resources\Despesas\Actions\RecusarDespesaAction;
use App\Filament\Resources\Despesas\Actions\RegistrarPagamentoAction;
use App\Filament\Resources\Despesas\DespesaResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewDespesa extends ViewRecord
{
    protected static string $resource = DespesaResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->descricao;
    }

    protected function getHeaderActions(): array
    {
        return [
            AprovarDespesaAction::make(),
            RecusarDespesaAction::make(),
            ImportarValorAction::make(),
            RegistrarPagamentoAction::make(),
            EditAction::make(),
            ActionGroup::make([
                EstornarPagamentoAction::make(),
                CancelarDespesaAction::make(),
            ]),
        ];
    }
}
