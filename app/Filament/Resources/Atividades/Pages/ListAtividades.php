<?php

namespace App\Filament\Resources\Atividades\Pages;

use App\Filament\Resources\Atividades\AtividadeResource;
use Filament\Resources\Pages\ListRecords;

class ListAtividades extends ListRecords
{
    protected static string $resource = AtividadeResource::class;

    protected static ?string $title = 'Trilha de ações';
}
