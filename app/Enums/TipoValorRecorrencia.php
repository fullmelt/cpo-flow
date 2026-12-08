<?php

namespace App\Enums;

enum TipoValorRecorrencia: string
{
    /** Mesmo valor todo mês (aluguel, licença com preço fechado). */
    case Fixo = 'fixo';

    /** Nasce "aguardando valor" e alguém digita quando chega a conta. */
    case Variavel = 'variavel';

    /** Nasce "aguardando valor" e o valor vem de uma integração (CloudTalk...). */
    case Integracao = 'integracao';

    public function rotulo(): string
    {
        return match ($this) {
            self::Fixo => 'Fixo',
            self::Variavel => 'Variável (digitado)',
            self::Integracao => 'Vem de integração',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Fixo => 'gray',
            self::Variavel => 'warning',
            self::Integracao => 'info',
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
