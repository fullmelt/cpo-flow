<?php

namespace App\Planilhas;

use App\Support\Dinheiro;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Converte o que vem numa célula (texto, número ou data do Excel) nos tipos do
 * sistema. Valor que não se entende lança InvalidArgumentException com uma
 * mensagem para a pessoa.
 */
final class Valores
{
    private const MESES = [
        'jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6,
        'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12,
    ];

    public static function texto(mixed $valor): ?string
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('d/m/Y');
        }

        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (int) $valor;
        }

        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? null : preg_replace('/\s+/u', ' ', $texto);
    }

    public static function centavos(mixed $valor): ?int
    {
        if (is_int($valor) || is_float($valor)) {
            return (int) round($valor * 100);
        }

        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        try {
            return Dinheiro::paraCentavos($texto);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException("não é um valor: \"{$texto}\"");
        }
    }

    public static function data(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof DateTimeInterface) {
            return self::conferirAno(CarbonImmutable::instance($valor)->startOfDay(), $valor);
        }

        if (is_int($valor) || is_float($valor)) {
            // Data do Excel guardada como número (dias desde 30/12/1899).
            return self::conferirAno(CarbonImmutable::create(1899, 12, 30)->addDays((int) $valor), $valor);
        }

        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $texto = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?.*$/', '', $texto);

        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2}|\d{4})$/', $texto, $partes)) {
            [, $dia, $mes, $ano] = array_map('intval', $partes);
        } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $texto, $partes)) {
            [, $ano, $mes, $dia] = array_map('intval', $partes);
        }

        if (isset($ano, $mes, $dia)) {
            $ano = $ano < 100 ? 2000 + $ano : $ano;

            if (! checkdate($mes, $dia, $ano)) {
                throw new InvalidArgumentException("não é uma data: \"{$texto}\"");
            }

            return self::conferirAno(CarbonImmutable::create($ano, $mes, $dia), $valor);
        }

        if (ctype_digit($texto)) {
            return self::data((int) $texto);
        }

        throw new InvalidArgumentException("não é uma data: \"{$texto}\"");
    }

    /**
     * Primeiro dia do mês. Aceita "01/2026", "1/26", "2026-01", "jan/2026",
     * "janeiro de 2026" ou uma data completa.
     */
    public static function mes(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof DateTimeInterface || is_int($valor) || is_float($valor)) {
            return self::data($valor)?->startOfMonth();
        }

        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $simples = Str::ascii(mb_strtolower($texto));

        if (preg_match('/^(\d{1,2})[\/\-.](\d{2}|\d{4})$/', $simples, $partes)) {
            return self::criarMes((int) $partes[2], (int) $partes[1], $texto);
        }

        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})$/', $simples, $partes)) {
            return self::criarMes((int) $partes[1], (int) $partes[2], $texto);
        }

        if (preg_match('/^([a-z]{3})[a-z]*\.?(?:\s*(?:\/|-|de)\s*|\s+)(\d{2}|\d{4})$/', $simples, $partes) && isset(self::MESES[$partes[1]])) {
            return self::criarMes((int) $partes[2], self::MESES[$partes[1]], $texto);
        }

        try {
            return self::data($texto)?->startOfMonth();
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException("não é um mês: \"{$texto}\"");
        }
    }

    private static function criarMes(int $ano, int $mes, string $original): CarbonImmutable
    {
        $ano = $ano < 100 ? 2000 + $ano : $ano;

        if ($mes < 1 || $mes > 12) {
            throw new InvalidArgumentException("não é um mês: \"{$original}\"");
        }

        return self::conferirAno(CarbonImmutable::create($ano, $mes, 1), $original);
    }

    private static function conferirAno(CarbonImmutable $data, mixed $original): CarbonImmutable
    {
        if ($data->year < 2000 || $data->year > 2100) {
            $texto = $original instanceof DateTimeInterface ? $data->format('d/m/Y') : (string) (is_scalar($original) ? $original : '');

            throw new InvalidArgumentException("data fora do esperado: \"{$texto}\"");
        }

        return $data;
    }
}
