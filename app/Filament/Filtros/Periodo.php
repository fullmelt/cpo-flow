<?php

namespace App\Filament\Filtros;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro "de / até" sobre created_at, usado nas trilhas de auditoria.
 */
final class Periodo
{
    public static function make(string $coluna = 'created_at'): Filter
    {
        return Filter::make('periodo')
            ->schema([
                DatePicker::make('de')->label('De'),
                DatePicker::make('ate')->label('Até'),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['de'] ?? null, fn (Builder $q, string $data) => $q->whereDate($coluna, '>=', $data))
                ->when($data['ate'] ?? null, fn (Builder $q, string $data) => $q->whereDate($coluna, '<=', $data)))
            ->indicateUsing(function (array $data): array {
                $indicadores = [];

                if ($data['de'] ?? null) {
                    $indicadores[] = 'De '.date('d/m/Y', strtotime($data['de']));
                }

                if ($data['ate'] ?? null) {
                    $indicadores[] = 'Até '.date('d/m/Y', strtotime($data['ate']));
                }

                return $indicadores;
            });
    }
}
