<?php

namespace App\Filament\Resources\AuditoriaAcessos\Pages;

use App\Filament\Resources\AuditoriaAcessos\AuditoriaAcessoResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditoriaAcessos extends ListRecords
{
    protected static string $resource = AuditoriaAcessoResource::class;

    protected static ?string $title = 'Trilha de acessos';
}
