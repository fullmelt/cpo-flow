<?php

namespace App\Enums;

/**
 * Situação gravada da despesa. "Atrasada" não é gravada: é uma despesa a pagar
 * com vencimento passado (veja Despesa::estaAtrasada() e o escopo atrasadas()).
 */
enum SituacaoDespesa: string
{
    case AguardandoValor = 'aguardando_valor';
    case APagar = 'a_pagar';
    case Paga = 'paga';
    case Cancelada = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::AguardandoValor => 'Aguardando valor',
            self::APagar => 'A pagar',
            self::Paga => 'Paga',
            self::Cancelada => 'Cancelada',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::AguardandoValor => 'warning',
            self::APagar => 'primary',
            self::Paga => 'success',
            self::Cancelada => 'gray',
        };
    }

    public function encerrada(): bool
    {
        return $this === self::Paga || $this === self::Cancelada;
    }

    /**
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        return array_combine(
            array_map(fn (self $caso) => $caso->value, self::cases()),
            array_map(fn (self $caso) => $caso->rotulo(), self::cases()),
        );
    }
}
