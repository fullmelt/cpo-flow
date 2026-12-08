<?php

namespace App\Support;

/**
 * CPF e CNPJ (só os números): conferência dos dígitos verificadores e formatação.
 */
final class Documento
{
    public static function valido(?string $documento): bool
    {
        $digitos = preg_replace('/\D/', '', (string) $documento);

        // Sequências repetidas (00000000000, 111...) passam no cálculo mas não existem.
        if (preg_match('/^(\d)\1*$/', $digitos)) {
            return false;
        }

        return in_array(strlen($digitos), [11, 14], true) && self::confere($digitos);
    }

    /**
     * "11222333000181" vira "11.222.333/0001-81"; CPF vira "123.456.789-09". Outros formatos voltam como vieram.
     */
    public static function formatar(string $documento): string
    {
        $digitos = preg_replace('/\D/', '', $documento);

        return match (strlen($digitos)) {
            11 => preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digitos),
            14 => preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $digitos),
            default => $documento,
        };
    }

    /**
     * Confere os dois últimos dígitos. Pesos, da direita para a esquerda: CPF de 2 em diante;
     * CNPJ de 2 a 9, recomeçando em 2.
     */
    private static function confere(string $digitos): bool
    {
        $cnpj = strlen($digitos) === 14;

        for ($tamanho = strlen($digitos) - 2; $tamanho < strlen($digitos); $tamanho++) {
            $soma = 0;

            for ($posicao = 0; $posicao < $tamanho; $posicao++) {
                $distancia = $tamanho - 1 - $posicao;
                $soma += (int) $digitos[$posicao] * ($cnpj ? $distancia % 8 + 2 : $distancia + 2);
            }

            $resto = $soma % 11;

            if ((int) $digitos[$tamanho] !== ($resto < 2 ? 0 : 11 - $resto)) {
                return false;
            }
        }

        return true;
    }
}
