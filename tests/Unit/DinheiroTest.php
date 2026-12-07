<?php

namespace Tests\Unit;

use App\Support\Dinheiro;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DinheiroTest extends TestCase
{
    /**
     * @return array<string, array{string|int|float|null, ?int}>
     */
    public static function entradas(): array
    {
        return [
            'formato brasileiro' => ['1.234,56', 123456],
            'sem milhar' => ['1234,56', 123456],
            'uma casa decimal' => ['10,5', 1050],
            'inteiro em texto' => ['89', 8900],
            'com símbolo' => ['R$ 2.000,00', 200000],
            'ponto decimal' => ['1234.56', 123456],
            'milhões' => ['1.234.567,89', 123456789],
            'float' => [19.99, 1999],
            'int' => [7, 700],
            'vazio' => ['', null],
            'nulo' => [null, null],
        ];
    }

    #[DataProvider('entradas')]
    public function test_converte_para_centavos(string|int|float|null $entrada, ?int $esperado): void
    {
        $this->assertSame($esperado, Dinheiro::paraCentavos($entrada));
    }

    public function test_texto_que_nao_e_valor_e_recusado(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Dinheiro::paraCentavos('doze reais');
    }

    public function test_formata_no_padrao_brasileiro(): void
    {
        $this->assertSame('R$ 1.234,56', Dinheiro::formatar(123456));
        $this->assertSame('0,05', Dinheiro::formatar(5, false));
        $this->assertSame('—', Dinheiro::formatar(null));
    }
}
