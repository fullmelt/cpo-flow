<?php

namespace App\Filament\Campos;

use App\Support\Dinheiro;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;
use InvalidArgumentException;

/**
 * Campo de valor em reais. Mostra "1.234,56" e grava centavos (inteiro).
 */
final class CampoValor
{
    public static function make(string $nome, bool $aceitaZero = false): TextInput
    {
        return TextInput::make($nome)
            ->prefix('R$')
            ->placeholder('0,00')
            ->inputMode('decimal')
            ->mask(RawJs::make("\$money(\$input, ',')"))
            ->formatStateUsing(fn (mixed $state): ?string => is_numeric($state) ? Dinheiro::formatar((int) $state, false) : $state)
            ->dehydrateStateUsing(fn (mixed $state): ?int => Dinheiro::paraCentavos($state))
            ->rule(fn (): Closure => function (string $atributo, mixed $valor, Closure $falha) use ($aceitaZero): void {
                try {
                    $centavos = Dinheiro::paraCentavos($valor);
                } catch (InvalidArgumentException) {
                    $falha('Informe um valor como 1.234,56.');

                    return;
                }

                if ($centavos !== null && ($aceitaZero ? $centavos < 0 : $centavos <= 0)) {
                    $falha($aceitaZero ? 'O valor não pode ser negativo.' : 'O valor precisa ser maior que zero.');
                }
            });
    }
}
