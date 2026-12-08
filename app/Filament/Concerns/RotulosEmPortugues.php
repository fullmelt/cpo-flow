<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * O Filament põe cada palavra do rótulo em maiúscula ("Centros De Custo", "Criar Despesa").
 * Em português o plural, que aparece sozinho como título, leva maiúscula só na primeira palavra
 * ("Centros de custo"); o singular aparece no meio da frase e fica em minúsculas ("Criar despesa").
 */
trait RotulosEmPortugues
{
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
