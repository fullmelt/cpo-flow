<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Dinheiro é guardado em centavos (inteiro). Aqui ficam as conversões entre
 * centavos e o texto digitado ou exibido no formato brasileiro (1.234,56).
 */
final class Dinheiro
{
    public static function formatar(?int $centavos, bool $comSimbolo = true): string
    {
        if ($centavos === null) {
            return '—';
        }

        $texto = number_format($centavos / 100, 2, ',', '.');

        return $comSimbolo ? 'R$ '.$texto : $texto;
    }

    /**
     * Converte "1.234,56", "1234,56", "1234.56" ou 1234.56 em centavos.
     * Vazio vira null. Texto que não é valor lança InvalidArgumentException.
     */
    public static function paraCentavos(string|int|float|null $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor) || is_float($valor)) {
            return (int) round($valor * 100);
        }

        $texto = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $valor));

        if ($texto === '') {
            return null;
        }

        if (str_contains($texto, ',')) {
            // Formato brasileiro: ponto separa milhar, vírgula separa centavos.
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        } elseif (substr_count($texto, '.') > 1) {
            $texto = str_replace('.', '', $texto);
        }

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $texto)) {
            throw new InvalidArgumentException("Valor inválido: {$valor}");
        }

        [$inteiros, $decimais] = array_pad(explode('.', ltrim($texto, '-')), 2, '0');
        $centavos = ((int) $inteiros) * 100 + (int) str_pad($decimais, 2, '0');

        return str_starts_with($texto, '-') ? -$centavos : $centavos;
    }
}
