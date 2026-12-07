<?php

namespace App\Filament\Resources\CentrosCusto\Pages;

use App\Filament\Resources\CentrosCusto\CentroCustoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCentrosCusto extends ManageRecords
{
    protected static string $resource = CentroCustoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
