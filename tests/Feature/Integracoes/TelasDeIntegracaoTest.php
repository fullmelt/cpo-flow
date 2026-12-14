<?php

namespace Tests\Feature\Integracoes;

use App\Filament\Resources\Despesas\Pages\ViewDespesa;
use App\Filament\Resources\Despesas\RelationManagers\ImportacoesRelationManager;
use App\Models\Despesa;
use App\Models\Integracao;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelasDeIntegracaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        $this->actingAs(User::factory()->administrador()->create());
    }

    public function test_tela_e_lista_com_uma_linha_por_conector_sem_credenciais(): void
    {
        $this->get('/integracoes')->assertOk()->assertSee('Integrações');
        $this->get('/antigo/integracoes')->assertRedirect('/integracoes');

        $integracao = Integracao::para('cloudtalk');
        $integracao->atualizarCredenciais(['api_key_id' => 'id-real', 'api_key_secret' => 'segredo-real']);
        $integracao->save();

        $resposta = $this->getJson('/dados/integracoes')->assertOk();

        $this->assertSame(['cloudtalk', 'google_drive', 'claude'], $resposta->json('integracoes.*.chave'));
        $this->assertStringNotContainsString('segredo-real', $resposta->getContent());
        $this->assertStringNotContainsString('id-real', $resposta->getContent());
        $resposta
            ->assertJsonPath('integracoes.0.configurada', true)
            ->assertJsonPath('integracoes.0.credenciais.1', [
                'nome' => 'api_key_secret', 'rotulo' => 'API Key Secret', 'tipo' => 'senha', 'ajuda' => null,
                'opcoes' => [], 'obrigatorio' => true, 'exemplo' => null, 'informada' => true,
            ])
            ->assertJsonPath('integracoes.0.configuracao.0.valor', 'USD')
            ->assertJsonPath('integracoes.1.configurada', false)
            ->assertJsonPath('integracoes.0.ultimaImportacao', null);
    }

    public function test_salva_credenciais_e_mantem_as_que_vierem_em_branco(): void
    {
        $this->postJson('/dados/integracoes/cloudtalk', [
            'ativa' => true,
            'credenciais' => ['api_key_id' => 'id-real', 'api_key_secret' => 'segredo-real'],
            'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => 15000, 'acrescimo_percentual' => '3.50'],
        ])->assertOk()->assertJsonPath('ativa', true)->assertJsonPath('configurada', true)
            ->assertJsonMissing(['segredo-real']);

        $integracao = Integracao::para('cloudtalk');
        $this->assertTrue($integracao->ativa);
        $this->assertSame('segredo-real', $integracao->credencial('api_key_secret'));
        $this->assertSame(15000, $integracao->config('licencas_centavos'));
        $this->assertSame('3.5', $integracao->config('acrescimo_percentual'));
        $this->assertStringNotContainsString('segredo-real', $integracao->getRawOriginal('credenciais'));

        $this->postJson('/dados/integracoes/cloudtalk', [
            'ativa' => true,
            'credenciais' => ['api_key_id' => '', 'api_key_secret' => null],
            'configuracao' => ['moeda' => 'EUR', 'licencas_centavos' => 0, 'acrescimo_percentual' => '0'],
        ])->assertOk();

        $integracao->refresh();
        $this->assertSame('segredo-real', $integracao->credencial('api_key_secret'));
        $this->assertSame('EUR', $integracao->config('moeda'));

        // A trilha de ações registra a configuração, nunca a chave.
        $this->assertDatabaseHas('activity_log', ['subject_type' => Integracao::class, 'subject_id' => $integracao->id]);
        $this->assertStringNotContainsString('segredo-real', (string) DB::table('activity_log')->pluck('properties')->implode(' '));
    }

    public function test_valida_a_configuracao(): void
    {
        $this->postJson('/dados/integracoes/cloudtalk', [
            'ativa' => false,
            'configuracao' => ['moeda' => 'BRL', 'licencas_centavos' => -1, 'acrescimo_percentual' => '101'],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'configuracao.moeda', 'configuracao.licencas_centavos', 'configuracao.acrescimo_percentual',
        ]);
    }

    public function test_nao_ativa_sem_credenciais(): void
    {
        $this->postJson('/dados/integracoes/cloudtalk', [
            'ativa' => true,
            'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => 0, 'acrescimo_percentual' => '0'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['ativa' => 'Informe as credenciais antes de ativar.']);

        $this->assertFalse(Integracao::para('cloudtalk')->ativa);
    }

    public function test_testar_conexao(): void
    {
        $this->postJson('/dados/integracoes/cloudtalk/teste')->assertUnprocessable()->assertJsonPath('message', 'Salve as credenciais primeiro.');

        Http::fake(['my.cloudtalk.io/*' => Http::sequence()
            ->push(['responseData' => ['itemsCount' => 42, 'pageCount' => 1, 'pageNumber' => 1, 'data' => []]])
            ->whenEmpty(Http::response([], 401))]);

        $integracao = Integracao::para('cloudtalk');
        $integracao->atualizarCredenciais(['api_key_id' => 'id', 'api_key_secret' => 'segredo']);
        $integracao->save();

        $this->postJson('/dados/integracoes/cloudtalk/teste')->assertOk()->assertJsonStructure(['mensagem']);
        Http::assertSentCount(1);

        // Chave recusada: a mensagem explica, sem repetir a chave.
        $this->postJson('/dados/integracoes/cloudtalk/teste')->assertUnprocessable()->assertJsonStructure(['message']);
    }

    public function test_conector_desconhecido_nao_existe(): void
    {
        $this->postJson('/dados/integracoes/outra', ['ativa' => false])->assertNotFound();
    }

    public function test_financeiro_nao_ve_nem_configura(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $this->get('/integracoes')->assertForbidden();
        $this->getJson('/dados/integracoes')->assertForbidden();
        $this->postJson('/dados/integracoes/cloudtalk', ['ativa' => false])->assertForbidden();
        $this->postJson('/dados/integracoes/cloudtalk/teste')->assertForbidden();
        $this->get('/')->assertDontSee('href="'.route('integracoes').'"', escape: false);
    }

    public function test_importar_valor_pela_tela_da_despesa(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $integracao = Integracao::para('cloudtalk');
        $integracao->fill(['ativa' => true, 'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => 10000, 'acrescimo_percentual' => '0']]);
        $integracao->atualizarCredenciais(['api_key_id' => 'id', 'api_key_secret' => 'segredo']);
        $integracao->save();

        Http::fake([
            'my.cloudtalk.io/*' => Http::response(['responseData' => ['itemsCount' => 1, 'pageCount' => 1, 'pageNumber' => 1, 'data' => [['BillingCall' => ['price' => '1.000000']]]]]),
            'olinda.bcb.gov.br/*' => Http::response(['value' => [
                ['cotacaoVenda' => 5.0, 'dataHoraCotacao' => '2026-11-30 13:05:00.000', 'tipoBoletim' => 'Fechamento PTAX'],
            ]]),
        ]);

        $recorrencia = Recorrencia::factory()->cloudTalk()->create(['inicio' => '2026-11-01']);
        $recorrencia->gerarDespesas(CarbonImmutable::parse('2026-11-01'));
        $despesa = $recorrencia->despesas()->sole();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->callAction('importarValor')
            ->assertNotified('Valor importado: R$ 505,00');

        $this->assertSame(50500, $despesa->fresh()->valor_centavos);

        Livewire::test(ImportacoesRelationManager::class, ['ownerRecord' => $despesa, 'pageClass' => ViewDespesa::class])
            ->assertCanSeeTableRecords($despesa->importacoes);
    }

    public function test_acao_de_importar_some_em_despesa_avulsa(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $despesa = Despesa::factory()->create(['valor_centavos' => null]);

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertActionHidden('importarValor');

        $this->assertFalse(ImportacoesRelationManager::canViewForRecord($despesa, ViewDespesa::class));
    }
}
