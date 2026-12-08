<?php

namespace App\Filament\Widgets;

use App\Filament\Graficos\GraficoEmReais;
use App\Painel\Resumo;
use Carbon\CarbonImmutable;

class GastoPorMes extends GraficoEmReais
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Gasto por competência';

    protected ?string $description = '12 meses até o mês escolhido. Canceladas ficam de fora; as que aguardam valor ainda não somam.';

    protected bool $deitado = false;

    protected function valores(Resumo $resumo): array
    {
        $valores = [];

        foreach ($resumo->gastoPorMes() as $mes => $centavos) {
            $valores[CarbonImmutable::createFromFormat('!Y-m', $mes)->locale('pt_BR')->translatedFormat('M/y')] = $centavos;
        }

        return $valores;
    }
}
