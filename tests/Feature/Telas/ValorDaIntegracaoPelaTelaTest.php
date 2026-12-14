<?php

namespace Tests\Feature\Telas;

use App\Models\Despesa;
use App\Models\Integracao;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ValorDaIntegracaoPelaTelaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
    }

    private function configurarCloudTalk(): void
    {
        $integracao = Integracao::para('cloudtalk');
        $integracao->fill(['ativa' => true, 'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => 10000, 'acrescimo_percentual' => '0']]);
        $integracao->atualizarCredenciais(['api_key_id' => 'id', 'api_key_secret' => 'segredo-que-nao-pode-vazar']);
        $integracao->save();
    }

    private function despesaDaCloudTalk(string $mes = '2026-11-01'): Despesa
    {
        $recorrencia = Recorrencia::factory()->cloudTalk()->create(['inicio' => $mes]);
        $recorrencia->gerarDespesas(CarbonImmutable::parse($mes));

        return $recorrencia->despesas()->sole();
    }

    public function test_importa_o_valor_e_lista_a_tentativa(): void
    {
        $this->actingAs(User::factory()->financeiro()->create(['name' => 'Bruno']));
        $this->configurarCloudTalk();

        Http::fake([
            'my.cloudtalk.io/*' => Http::response(['responseData' => ['itemsCount' => 1, 'pageCount' => 1, 'pageNumber' => 1, 'data' => [['BillingCall' => ['price' => '1.000000']]]]]),
            'olinda.bcb.gov.br/*' => Http::response(['value' => [
                ['cotacaoVenda' => 5.0, 'dataHoraCotacao' => '2026-11-30 13:05:00.000', 'tipoBoletim' => 'Fechamento PTAX'],
            ]]),
        ]);

        $despesa = $this->despesaDaCloudTalk();

        // A conta do uso de novembro vence em dezembro.
        $this->getJson('/dados/mes/2026-12')
            ->assertOk()
            ->assertJsonPath('despesas.0.integracao', 'CloudTalk')
            ->assertJsonPath('despesas.0.pode.importarValor', true);

        $this->getJson("/dados/despesas/{$despesa->id}/importacoes")->assertOk()->assertExactJson(['importacoes' => []]);

        $resposta = $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")->assertOk();
        $resposta->assertJsonPath('valor', 50500)
            ->assertJsonPath('pode.importarValor', false)
            ->assertJsonPath('importacao.sucesso', true)
            ->assertJsonPath('importacao.valor', 50500)
            ->assertJsonPath('importacao.valorOriginal', 'USD 101,00')
            ->assertJsonPath('importacao.por', 'Bruno');
        $this->assertStringNotContainsString('segredo-que-nao-pode-vazar', $resposta->getContent());

        $this->assertSame(50500, $despesa->fresh()->valor_centavos);

        $this->getJson("/dados/despesas/{$despesa->id}/importacoes")
            ->assertOk()
            ->assertJsonCount(1, 'importacoes')
            ->assertJsonPath('importacoes.0.sucesso', true);

        // Com valor, não se importa de novo.
        $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")->assertForbidden();
    }

    public function test_falha_da_integracao_vira_aviso_e_fica_registrada(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $this->configurarCloudTalk();

        Http::fake(['my.cloudtalk.io/*' => Http::response(['erro' => 'x'], 401)]);

        $despesa = $this->despesaDaCloudTalk();

        $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $mensagem) => str_starts_with($mensagem, 'CloudTalk:') && ! str_contains($mensagem, 'segredo'));

        $this->assertNull($despesa->fresh()->valor_centavos);
        $this->getJson("/dados/despesas/{$despesa->id}/importacoes")
            ->assertJsonCount(1, 'importacoes')
            ->assertJsonPath('importacoes.0.sucesso', false);
    }

    public function test_mes_em_aberto_nao_importa(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $this->configurarCloudTalk();
        Http::fake();

        $despesa = $this->despesaDaCloudTalk('2026-12-01');

        $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O mês 12/2026 ainda não terminou; o valor só fecha depois do último dia.');

        Http::assertNothingSent();
    }

    public function test_quem_so_consulta_ve_as_tentativas_mas_nao_importa(): void
    {
        $despesa = $this->despesaDaCloudTalk();
        $this->actingAs(User::factory()->consulta()->create());

        $this->getJson('/dados/mes/2026-12')
            ->assertJsonPath('despesas.0.integracao', 'CloudTalk')
            ->assertJsonPath('despesas.0.pode.importarValor', false);
        $this->getJson("/dados/despesas/{$despesa->id}/importacoes")->assertOk();
        $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")->assertForbidden();
    }

    public function test_despesa_avulsa_nao_tem_integracao(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $despesa = Despesa::factory()->create(['valor_centavos' => null, 'vencimento' => '2026-11-10', 'competencia' => '2026-11-01']);

        $this->getJson('/dados/mes/2026-11')
            ->assertJsonPath('despesas.0.integracao', null)
            ->assertJsonPath('despesas.0.pode.importarValor', false);
        $this->postJson("/dados/despesas/{$despesa->id}/importacao-de-valor")->assertForbidden();
    }
}
