<?php

namespace App\Filament\Resources\ContasPagamento\Pages;

use App\Filament\Resources\ContasPagamento\ContaPagamentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContasPagamento extends ManageRecords
{
    protected static string $resource = ContaPagamentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
