<?php

namespace Tests\Feature\Aprovacao;

use App\Aprovacao\Alerta;
use App\Aprovacao\Alertas;
use App\Enums\SituacaoFatura;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
use Tests\TestCase;

class AlertasTest extends TestCase
{
    /** Boleto bancário válido de R$ 1.234,56 que vence em 30/12/2026. */
    private const LINHA = '23791.23454 67890.123457 67890.123457 7 16760000123456';

    private Fornecedor $fornecedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fornecedor = Fornecedor::factory()->create(['documento' => '11222333000181']);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function despesa(array $dados = []): Despesa
    {
        return Despesa::factory()->create([
            'fornecedor_id' => $this->fornecedor->id,
            'valor_centavos' => 123456,
            'vencimento' => '2026-12-30',
            'competencia' => '2026-12-01',
            ...$dados,
        ]);
    }

    /**
     * @return list<string>
     */
    private function tipos(Despesa $despesa): array
    {
        return array_map(fn (Alerta $a): string => $a->tipo, Alertas::da($despesa->fresh()));
    }

    private function boleto(Despesa $despesa, ?string $linha = self::LINHA, ?string $cnpj = '11222333000181'): FaturaRecebida
    {
        return FaturaRecebida::factory()->create([
            'situacao' => SituacaoFatura::Lancada,
            'despesa_id' => $despesa->id,
            'linha_digitavel' => $linha,
            'fornecedor_documento' => $cnpj,
        ]);
    }

    public function test_mesmo_fornecedor_mesmo_valor_e_vencimento_proximo_parece_repetida(): void
    {
        $primeira = $this->despesa(['descricao' => 'Internet dezembro']);
        $segunda = $this->despesa(['descricao' => 'Internet', 'vencimento' => '2026-12-27']);

        $alertas = Alertas::da($segunda->fresh());

        $this->assertSame('repetida', $alertas[0]->tipo);
        $this->assertSame(Alerta::ALTO, $alertas[0]->nivel);
        $this->assertSame($primeira->id, $alertas[0]->outraDespesaId);
        $this->assertStringContainsString('Internet dezembro', $alertas[0]->texto);
        $this->assertContains('repetida', $this->tipos($primeira));
    }

    public function test_mesmo_numero_de_documento_do_mesmo_fornecedor_parece_repetida(): void
    {
        $this->despesa(['numero_documento' => 'NF 1.234', 'valor_centavos' => 50_000, 'vencimento' => '2026-11-10']);
        $outra = $this->despesa(['numero_documento' => 'nf-1234']);

        $this->assertContains('repetida', $this->tipos($outra));
    }

    public function test_vencimento_distante_cancelada_ou_outro_fornecedor_nao_e_repetida(): void
    {
        $this->despesa(['vencimento' => '2026-12-20']);
        $this->despesa(['vencimento' => '2026-12-29'])->cancelar('Lançada por engano');
        Despesa::factory()->create(['valor_centavos' => 123456, 'vencimento' => '2026-12-30', 'competencia' => '2026-12-01']);

        $this->assertNotContains('repetida', $this->tipos($this->despesa()));
    }

    public function test_valor_maior_que_o_da_recorrencia_no_mes_anterior(): void
    {
        $recorrencia = Recorrencia::factory()->create(['fornecedor_id' => $this->fornecedor->id]);
        $this->despesa(['recorrencia_id' => $recorrencia->id, 'valor_centavos' => 100_000, 'vencimento' => '2026-11-10', 'competencia' => '2026-11-01']);

        $pouco = $this->despesa(['recorrencia_id' => $recorrencia->id, 'valor_centavos' => 109_000, 'vencimento' => '2026-12-10']);
        $this->assertNotContains('aumento', $this->tipos($pouco));

        $pouco->update(['valor_centavos' => 120_000]);
        $alerta = collect(Alertas::da($pouco->fresh()))->firstWhere('tipo', 'aumento');
        $this->assertSame(Alerta::ATENCAO, $alerta->nivel);
        $this->assertSame("Valor 20% maior que o de nov/26 (R$\u{00A0}1.000,00).", $alerta->texto);

        $pouco->update(['valor_centavos' => 160_000]);
        $this->assertSame(Alerta::ALTO, collect(Alertas::da($pouco->fresh()))->firstWhere('tipo', 'aumento')->nivel);
    }

    public function test_despesa_avulsa_compara_com_a_anterior_do_mesmo_fornecedor_e_categoria(): void
    {
        $anterior = $this->despesa(['valor_centavos' => 100_000, 'vencimento' => '2026-10-05', 'competencia' => '2026-10-01']);
        $agora = $this->despesa(['categoria_id' => $anterior->categoria_id, 'valor_centavos' => 130_000]);
        $outraCategoria = $this->despesa(['valor_centavos' => 130_000, 'vencimento' => '2026-12-15']);

        $this->assertContains('aumento', $this->tipos($agora));
        $this->assertNotContains('aumento', $this->tipos($outraCategoria));

        // Uma compra não se compara com a assinatura mensal do mesmo fornecedor.
        $assinatura = Recorrencia::factory()->create();
        $this->despesa(['recorrencia_id' => $assinatura->id, 'categoria_id' => $anterior->categoria_id, 'valor_centavos' => 10_000, 'vencimento' => '2026-11-05', 'competencia' => '2026-11-01']);
        $this->assertSame('Valor 30% maior que o de out/26 (R$'."\u{00A0}".'1.000,00).', collect(Alertas::da($agora->fresh()))->firstWhere('tipo', 'aumento')->texto);
    }

    public function test_primeira_despesa_do_fornecedor_pede_atencao(): void
    {
        $primeira = $this->despesa();

        $this->assertSame(['fornecedor_novo'], $this->tipos($primeira));

        $this->despesa(['valor_centavos' => 999, 'vencimento' => '2026-10-01', 'competencia' => '2026-10-01']);
        $this->assertSame([], $this->tipos($primeira));
    }

    public function test_boleto_que_confere_nao_gera_alerta(): void
    {
        $this->despesa(['valor_centavos' => 5_000, 'vencimento' => '2026-08-01', 'competencia' => '2026-08-01']);
        $despesa = $this->despesa();
        $this->boleto($despesa);

        $this->assertSame([], $this->tipos($despesa));
    }

    public function test_boleto_com_digito_errado(): void
    {
        $despesa = $this->despesa();
        $this->boleto($despesa, str_replace('16760000123456', '16760000123457', self::LINHA));

        $this->assertContains('boleto_invalido', $this->tipos($despesa));
    }

    public function test_boleto_com_valor_ou_vencimento_diferente_da_despesa(): void
    {
        $despesa = $this->despesa(['valor_centavos' => 120_000, 'vencimento' => '2026-12-28']);
        $this->boleto($despesa);

        $alertas = collect(Alertas::da($despesa->fresh()))->keyBy('tipo');

        $this->assertSame(Alerta::ALTO, $alertas['boleto_valor']->nivel);
        $this->assertSame(Alerta::ATENCAO, $alertas['boleto_vencimento']->nivel);
        $this->assertStringContainsString('30/12/2026', $alertas['boleto_vencimento']->texto);
    }

    public function test_cnpj_da_cobranca_diferente_do_fornecedor(): void
    {
        $despesa = $this->despesa();
        $this->boleto($despesa, null, '99888777000100');

        $this->assertContains('cnpj_diferente', $this->tipos($despesa));
    }

    public function test_mesmo_boleto_em_duas_despesas(): void
    {
        $primeira = $this->despesa(['valor_centavos' => 123456, 'vencimento' => '2026-11-30', 'competencia' => '2026-11-01']);
        $segunda = $this->despesa(['vencimento' => '2026-12-30']);
        $this->boleto($primeira);
        $this->boleto($segunda);

        $alerta = collect(Alertas::da($segunda->fresh()))->firstWhere('tipo', 'repetida');

        $this->assertSame($primeira->id, $alerta->outraDespesaId);
        $this->assertStringContainsString('mesmo boleto', $alerta->texto);
    }

    public function test_paga_ou_cancelada_nao_tem_alerta(): void
    {
        $paga = $this->despesa();
        $paga->registrarPagamento(['pago_em' => '2026-12-29', 'valor_centavos' => 123456]);
        $cancelada = $this->despesa(['vencimento' => '2026-10-01', 'competencia' => '2026-10-01']);
        $cancelada->cancelar('Não era nossa');

        $this->assertSame([], Alertas::da($paga->fresh()));
        $this->assertSame([], Alertas::da($cancelada->fresh()));
        $this->assertSame('ok', Alertas::risco([]));
    }

    public function test_telas_recebem_alertas_e_risco(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $primeira = $this->despesa(['descricao' => 'Primeira']);
        $segunda = $this->despesa(['descricao' => 'Segunda', 'vencimento' => '2026-12-29']);

        $mes = $this->getJson('/dados/mes/2026-12')->assertOk()->json('despesas');
        $linha = collect($mes)->firstWhere('id', $segunda->id);
        $this->assertSame('alto', $linha['risco']);
        $this->assertSame('repetida', $linha['alertas'][0]['tipo']);
        $this->assertSame($primeira->id, $linha['alertas'][0]['outraDespesaId']);

        $lista = $this->getJson('/dados/despesas?aba=todas')->assertOk()->json('despesas');
        $this->assertSame('alto', collect($lista)->firstWhere('id', $primeira->id)['risco']);

        $this->getJson("/dados/despesas/{$segunda->id}")
            ->assertOk()
            ->assertJsonPath('despesa.risco', 'alto')
            ->assertJsonPath('despesa.alertas.0.tipo', 'repetida');
    }
}
