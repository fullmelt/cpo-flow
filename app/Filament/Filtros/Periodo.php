<?php

namespace App\Filament\Filtros;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro "de / até" sobre uma coluna de data (created_at nas trilhas de auditoria,
 * vencimento nas despesas). $rotulo nomeia a data nos campos e nos indicadores.
 */
final class Periodo
{
    public static function make(string $coluna = 'created_at', string $nome = 'periodo', ?string $rotulo = null): Filter
    {
        $de = $rotulo ? "{$rotulo} de" : 'De';
        $ate = $rotulo ? "{$rotulo} até" : 'Até';

        return Filter::make($nome)
            // Os dois campos lado a lado, numa linha inteira do painel de filtros.
            ->columns(2)
            ->columnSpanFull()
            ->schema([
                DatePicker::make('de')->label($de),
                DatePicker::make('ate')->label($ate),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['de'] ?? null, fn (Builder $q, string $data) => $q->whereDate($coluna, '>=', $data))
                ->when($data['ate'] ?? null, fn (Builder $q, string $data) => $q->whereDate($coluna, '<=', $data)))
            ->indicateUsing(function (array $data) use ($de, $ate): array {
                $indicadores = [];

                if ($data['de'] ?? null) {
                    $indicadores[] = $de.' '.date('d/m/Y', strtotime($data['de']));
                }

                if ($data['ate'] ?? null) {
                    $indicadores[] = $ate.' '.date('d/m/Y', strtotime($data['ate']));
                }

                return $indicadores;
            });
    }
}
