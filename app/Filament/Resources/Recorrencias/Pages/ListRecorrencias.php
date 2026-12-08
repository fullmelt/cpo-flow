<?php

namespace App\Filament\Resources\Recorrencias\Pages;

use App\Filament\Resources\Recorrencias\RecorrenciaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRecorrencias extends ListRecords
{
    protected static string $resource = RecorrenciaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nova recorrência'),
        ];
    }
}
