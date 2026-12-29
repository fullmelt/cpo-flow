<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Linha digitável ou código de barras de um boleto, conferido pelos dígitos
 * verificadores (regras da Febraban), sem chamar ninguém de fora.
 *
 * Aceita boleto bancário (linha de 47 dígitos ou código de 44) e de
 * arrecadação, como contas de consumo e tributos (linha de 48 dígitos ou
 * código de 44 começando por 8). Pontos e espaços são ignorados.
 *
 * O vencimento do bancário sai do fator de vencimento, que voltou a 1000 em
 * 22/02/2025: o mesmo fator serve a duas datas, e vale a mais perto da data de
 * referência. Por isso a data serve de conferência, não de verdade.
 */
final readonly class Boleto
{
    private const BASE_ANTIGA = '1997-10-07';

    private const BASE_NOVA = '2025-02-22';

    private function __construct(
        public string $digitos,
        public bool $valido,
        public bool $arrecadacao,
        public ?int $valorCentavos,
        private ?int $fator,
    ) {}

    /**
     * Null quando não há linha. Uma linha com dígitos a mais ou a menos volta
     * como inválida: alguém leu errado, e é isso que a conferência precisa saber.
     */
    public static function daLinha(?string $linha): ?self
    {
        $digitos = preg_replace('/\D/', '', (string) $linha);

        if ($digitos === '') {
            return null;
        }

        $arrecadacao = $digitos[0] === '8';

        $codigo = match (strlen($digitos)) {
            44 => $digitos,
            47 => $arrecadacao ? null : self::codigoDaLinhaBancaria($digitos),
            48 => $arrecadacao ? self::codigoDaLinhaDeArrecadacao($digitos) : null,
            default => null,
        };

        if ($codigo === null) {
            return new self($digitos, false, $arrecadacao, null, null);
        }

        return $arrecadacao ? self::deArrecadacao($digitos, $codigo) : self::bancario($digitos, $codigo);
    }

    /**
     * O vencimento que o boleto informa, ou null se ele não informa (fator zero, ou arrecadação).
     */
    public function vencimento(CarbonInterface $referencia): ?CarbonImmutable
    {
        if ($this->fator === null || $this->fator === 0) {
            return null;
        }

        $antiga = CarbonImmutable::parse(self::BASE_ANTIGA)->addDays($this->fator);
        $nova = CarbonImmutable::parse(self::BASE_NOVA)->addDays($this->fator - 1000);
        $ref = CarbonImmutable::parse($referencia)->startOfDay();

        return abs($ref->diffInDays($nova)) <= abs($ref->diffInDays($antiga)) ? $nova : $antiga;
    }

    private static function bancario(string $digitos, string $codigo): self
    {
        $valido = self::modulo11Bancario(substr($codigo, 0, 4).substr($codigo, 5)) === (int) $codigo[4];

        if (strlen($digitos) === 47) {
            $valido = $valido
                && self::modulo10(substr($digitos, 0, 9)) === (int) $digitos[9]
                && self::modulo10(substr($digitos, 10, 10)) === (int) $digitos[20]
                && self::modulo10(substr($digitos, 21, 10)) === (int) $digitos[31];
        }

        $valor = (int) substr($codigo, 9, 10);

        return new self($digitos, $valido, false, $valor > 0 ? $valor : null, (int) substr($codigo, 5, 4));
    }

    private static function deArrecadacao(string $digitos, string $codigo): self
    {
        $identificador = $codigo[2];

        if (! in_array($identificador, ['6', '7', '8', '9'], true)) {
            return new self($digitos, false, true, null, null);
        }

        $modulo = fn (string $numero): int => in_array($identificador, ['6', '7'], true)
            ? self::modulo10($numero)
            : self::modulo11Arrecadacao($numero);

        $valido = $modulo(substr($codigo, 0, 3).substr($codigo, 4)) === (int) $codigo[3];

        if (strlen($digitos) === 48) {
            for ($bloco = 0; $bloco < 4; $bloco++) {
                $valido = $valido && $modulo(substr($digitos, $bloco * 12, 11)) === (int) $digitos[$bloco * 12 + 11];
            }
        }

        // Com identificador 7 ou 9, o valor é só de referência (pode mudar): não serve para conferir.
        $valor = in_array($identificador, ['6', '8'], true) ? (int) substr($codigo, 4, 11) : 0;

        return new self($digitos, $valido, true, $valor > 0 ? $valor : null, null);
    }

    /**
     * Linha bancária: três campos com DV, o DV geral, fator e valor. O código
     * de barras é banco+moeda, DV geral, fator+valor e o campo livre.
     */
    private static function codigoDaLinhaBancaria(string $linha): string
    {
        return substr($linha, 0, 4)
            .$linha[32]
            .substr($linha, 33, 14)
            .substr($linha, 4, 5)
            .substr($linha, 10, 10)
            .substr($linha, 21, 10);
    }

    /** Linha de arrecadação: quatro blocos de 11 dígitos, cada um com o seu DV. */
    private static function codigoDaLinhaDeArrecadacao(string $linha): string
    {
        return substr($linha, 0, 11).substr($linha, 12, 11).substr($linha, 24, 11).substr($linha, 36, 11);
    }

    /** Pesos 2 e 1 da direita para a esquerda, somando os algarismos de cada produto. */
    private static function modulo10(string $numero): int
    {
        $soma = 0;
        $peso = 2;

        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $produto = (int) $numero[$i] * $peso;
            $soma += intdiv($produto, 10) + $produto % 10;
            $peso = $peso === 2 ? 1 : 2;
        }

        return (10 - $soma % 10) % 10;
    }

    /** Soma com pesos de 2 a 9, da direita para a esquerda. */
    private static function somaModulo11(string $numero): int
    {
        $soma = 0;
        $peso = 2;

        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $soma += (int) $numero[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }

        return $soma;
    }

    /** DV geral do boleto bancário: 0, 10 e 11 viram 1. */
    private static function modulo11Bancario(string $numero): int
    {
        $dv = 11 - self::somaModulo11($numero) % 11;

        return in_array($dv, [0, 10, 11], true) ? 1 : $dv;
    }

    /** Arrecadação: resto 0 ou 1 dá DV 0; resto 10 dá 1. */
    private static function modulo11Arrecadacao(string $numero): int
    {
        $resto = self::somaModulo11($numero) % 11;

        return match ($resto) {
            0, 1 => 0,
            10 => 1,
            default => 11 - $resto,
        };
    }
}
