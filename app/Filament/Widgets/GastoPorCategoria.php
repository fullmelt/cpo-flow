<?php

namespace App\Filament\Widgets;

use App\Filament\Graficos\GraficoEmReais;
use App\Painel\Resumo;

class GastoPorCategoria extends GraficoEmReais
{
    protected static ?int $sort = 3;

    protected ?string $description = 'Gasto do mês escolhido; subcategorias somam na categoria de cima.';

    public function getHeading(): string
    {
        return 'Por categoria em '.Resumo::nomeDoMes($this->resumo()->mes);
    }

    protected function valores(Resumo $resumo): array
    {
        return $resumo->porCategoria();
    }
}
