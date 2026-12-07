<?php

namespace App\Filament\Resources\Despesas\Pages;

use App\Filament\Resources\Despesas\DespesaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDespesa extends CreateRecord
{
    protected static string $resource = DespesaResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
