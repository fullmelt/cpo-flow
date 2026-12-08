<?php

namespace App\Filament\Resources\Integracoes\Pages;

use App\Filament\Resources\Integracoes\IntegracaoResource;
use App\Integracoes\Conectores;
use App\Models\Integracao;
use Filament\Resources\Pages\ListRecords;

class ListIntegracoes extends ListRecords
{
    protected static string $resource = IntegracaoResource::class;

    public function mount(): void
    {
        parent::mount();

        // Uma linha por conector existente no código.
        foreach (array_keys(Conectores::LISTA) as $chave) {
            Integracao::para($chave);
        }
    }
}
