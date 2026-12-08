<?php

namespace App\Filament\Resources\Perfis\Pages;

use App\Filament\Resources\Perfis\PerfilResource;
use App\Models\Perfil;
use Filament\Resources\Pages\CreateRecord;

/**
 * @property Perfil $record
 */
class CreatePerfil extends CreateRecord
{
    protected static string $resource = PerfilResource::class;

    protected function afterCreate(): void
    {
        $this->record->definirPermissoes(array_values($this->data['permissoes'] ?? []));
    }
}
