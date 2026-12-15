<?php

namespace App\Exportacao;

/**
 * Uma coluna da planilha exportada. O tipo diz como o valor da linha é gravado:
 * texto (string), dinheiro (centavos, int), data e mês (CarbonInterface).
 */
final class Coluna
{
    public const TEXTO = 'texto';

    public const DINHEIRO = 'dinheiro';

    public const DATA = 'data';

    public const MES = 'mes';

    private function __construct(
        public readonly string $titulo,
        public readonly string $tipo,
        public readonly float $largura,
    ) {}

    public static function texto(string $titulo, float $largura = 24): self
    {
        return new self($titulo, self::TEXTO, $largura);
    }

    public static function dinheiro(string $titulo, float $largura = 14): self
    {
        return new self($titulo, self::DINHEIRO, $largura);
    }

    public static function data(string $titulo, float $largura = 12): self
    {
        return new self($titulo, self::DATA, $largura);
    }

    public static function mes(string $titulo, float $largura = 10): self
    {
        return new self($titulo, self::MES, $largura);
    }
}
