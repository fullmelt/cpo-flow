<?php

namespace Tests\Unit;

use App\Support\Boleto;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Exemplos montados com as regras da Febraban (dígitos verificadores calculados à parte).
 */
class BoletoTest extends TestCase
{
    private const LINHA_BANCARIA = '23791.23454 67890.123457 67890.123457 7 16760000123456';

    private const CODIGO_BANCARIO = '23797167600001234561234567890123456789012345';

    private const LINHA_ARRECADACAO = '83680000000-9 98760000123-2 45678901234-5 56789012345-6';

    public function test_linha_bancaria_valida_com_valor_e_vencimento(): void
    {
        $boleto = Boleto::daLinha(self::LINHA_BANCARIA);

        $this->assertTrue($boleto->valido);
        $this->assertFalse($boleto->arrecadacao);
        $this->assertSame(123456, $boleto->valorCentavos);
        $this->assertSame('2026-12-30', $boleto->vencimento(CarbonImmutable::parse('2026-12-01'))->toDateString());
    }

    public function test_codigo_de_barras_bancario_tambem_vale(): void
    {
        $boleto = Boleto::daLinha(self::CODIGO_BANCARIO);

        $this->assertTrue($boleto->valido);
        $this->assertSame(123456, $boleto->valorCentavos);
    }

    public function test_um_digito_trocado_invalida(): void
    {
        // Troca um dígito do valor: o DV geral deixa de bater.
        $this->assertFalse(Boleto::daLinha(str_replace('0000123456', '0000123457', self::LINHA_BANCARIA))->valido);
        // Troca um dígito do primeiro campo: o DV do campo deixa de bater.
        $this->assertFalse(Boleto::daLinha('2379'.'2'.substr(preg_replace('/\D/', '', self::LINHA_BANCARIA), 5))->valido);
    }

    public function test_linha_com_digitos_a_menos_e_invalida(): void
    {
        $this->assertFalse(Boleto::daLinha('23791.23454 67890.12345')->valido);
    }

    public function test_sem_linha_nao_ha_boleto(): void
    {
        $this->assertNull(Boleto::daLinha(null));
        $this->assertNull(Boleto::daLinha(' - . '));
    }

    public function test_arrecadacao_com_valor_efetivo(): void
    {
        $boleto = Boleto::daLinha(self::LINHA_ARRECADACAO);

        $this->assertTrue($boleto->valido);
        $this->assertTrue($boleto->arrecadacao);
        $this->assertSame(9876, $boleto->valorCentavos);
        $this->assertNull($boleto->vencimento(CarbonImmutable::parse('2026-12-01')));
    }

    public function test_arrecadacao_pelo_modulo_11(): void
    {
        $boleto = Boleto::daLinha('838700000001432199991239456789012341567890123457');

        $this->assertTrue($boleto->valido);
        $this->assertSame(4321, $boleto->valorCentavos);
        $this->assertFalse(Boleto::daLinha('838700000001432199991239456789012341567890123458')->valido);
    }

    public function test_fator_de_vencimento_antes_da_virada_de_2025(): void
    {
        // Fator 9000 na base antiga é 29/05/2022; na nova, 2047. Perto de 2022 vale a antiga.
        $linha = self::linhaComFator(9000);

        $this->assertSame('2022-05-29', Boleto::daLinha($linha)->vencimento(CarbonImmutable::parse('2022-05-01'))->toDateString());
    }

    private static function linhaComFator(int $fator): string
    {
        $digitos = preg_replace('/\D/', '', self::LINHA_BANCARIA);

        return substr($digitos, 0, 33).sprintf('%04d', $fator).substr($digitos, 37);
    }
}
