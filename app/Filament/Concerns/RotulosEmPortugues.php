<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * O Filament põe cada palavra do rótulo em maiúscula ("Centros De Custo").
 * Em português só a primeira: "Centros de custo", "Criar despesa".
 */
trait RotulosEmPortugues
{
    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
