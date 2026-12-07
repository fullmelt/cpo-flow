<?php

namespace App\Enums;

enum TipoContaPagamento: string
{
    case ContaBancaria = 'conta_bancaria';
    case CartaoCredito = 'cartao_credito';
    case Caixa = 'caixa';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::ContaBancaria => 'Conta bancária',
            self::CartaoCredito => 'Cartão de crédito',
            self::Caixa => 'Caixa (dinheiro)',
            self::Outro => 'Outro',
        };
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
