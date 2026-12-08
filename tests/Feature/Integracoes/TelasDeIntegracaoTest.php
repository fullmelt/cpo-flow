<?php

namespace Tests\Feature\Integracoes;

use App\Filament\Resources\Despesas\Pages\ViewDespesa;
use App\Filament\Resources\Despesas\RelationManagers\ImportacoesRelationManager;
use App\Filament\Resources\Integracoes\Pages\EditIntegracao;
use App\Filament\Resources\Integracoes\Pages\ListIntegracoes;
use App\Models\Despesa;
use App\Models\Integracao;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    public function test_lista_cria_uma_linha_por_conector(): void
    {
        Livewire::test(ListIntegracoes::class)->assertOk();

        $this->assertTrue(Integracao::where('chave', 'cloudtalk')->exists());
    }

    public function test_salva_credenciais_sem_devolver_para_a_tela_e_mantem_quando_em_branco(): void
    {
        $integracao = Integracao::para('cloudtalk');

        Livewire::test(EditIntegracao::class, ['record' => $integracao->getRouteKey()])
            ->fillForm([
                'ativa' => true,
                'credenciais_novas' => ['api_key_id' => 'id-real', 'api_key_secret' => 'segredo-real'],
                'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => '150,00', 'acrescimo_percentual' => '3.5'],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.credenciais_novas.api_key_id', null)
            ->assertSet('data.credenciais_novas.api_key_secret', null);

        $integracao->refresh();
        $this->assertTrue($integracao->ativa);
        $this->assertSame('segredo-real', $integracao->credencial('api_key_secret'));
        $this->assertSame(15000, (int) $integracao->config('licencas_centavos'));
        $this->assertStringNotContainsString('segredo-real', $integracao->getRawOriginal('credenciais'));

        Livewire::test(EditIntegracao::class, ['record' => $integracao->getRouteKey()])
            ->assertSet('data.credenciais_novas.api_key_secret', null)
            ->fillForm(['credenciais_novas' => ['api_key_id' => '', 'api_key_secret' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('segredo-real', $integracao->fresh()->credencial('api_key_secret'));
    }

    public function test_nao_ativa_sem_credenciais(): void
    {
        $integracao = Integracao::para('cloudtalk');

        Livewire::test(EditIntegracao::class, ['record' => $integracao->getRouteKey()])
            ->fillForm(['ativa' => true])
            ->call('save')
            ->assertNotified('Informe as credenciais antes de ativar.');

        $this->assertFalse($integracao->fresh()->ativa);
    }

    public function test_testar_conexao(): void
    {
        Http::fake(['my.cloudtalk.io/*' => Http::response(['responseData' => ['itemsCount' => 42, 'pageCount' => 1, 'pageNumber' => 1, 'data' => []]])]);

        $integracao = Integracao::para('cloudtalk');
        $integracao->atualizarCredenciais(['api_key_id' => 'id', 'api_key_secret' => 'segredo']);
        $integracao->save();

        Livewire::test(EditIntegracao::class, ['record' => $integracao->getRouteKey()])
            ->callAction('testarConexao')
            ->assertNotified();

        Http::assertSentCount(1);
    }

    public function test_financeiro_nao_configura(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        Livewire::test(EditIntegracao::class, ['record' => Integracao::para('cloudtalk')->getRouteKey()])->assertForbidden();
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
