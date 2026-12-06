<?php

namespace App\Filament\Resources\Atividades\Pages;

use App\Filament\Resources\Atividades\AtividadeResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAtividade extends ViewRecord
{
    protected static string $resource = AtividadeResource::class;

    protected ?string $heading = 'Detalhe da ação';

    protected static ?string $title = 'Detalhe da ação';
}
