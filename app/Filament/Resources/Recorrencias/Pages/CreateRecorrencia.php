<?php

namespace App\Filament\Resources\Recorrencias\Pages;

use App\Filament\Resources\Recorrencias\Pages\Concerns\GeraDespesasAoSalvar;
use App\Filament\Resources\Recorrencias\RecorrenciaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRecorrencia extends CreateRecord
{
    use GeraDespesasAoSalvar;

    protected static string $resource = RecorrenciaResource::class;

    protected function afterCreate(): void
    {
        $this->gerarDespesas();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
