<?php

namespace App\Filament\Widgets;

use App\Filament\Graficos\GraficoEmReais;
use App\Painel\Resumo;

class GastoPorCentroDeCusto extends GraficoEmReais
{
    protected static ?int $sort = 4;

    protected ?string $description = 'Gasto do mês escolhido.';

    public function getHeading(): string
    {
        return 'Por centro de custo em '.Resumo::nomeDoMes($this->resumo()->mes);
    }

    protected function valores(Resumo $resumo): array
    {
        return $resumo->porCentroDeCusto();
    }
}
