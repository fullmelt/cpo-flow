<?php

namespace Tests\Feature\Faturas;

use App\Enums\SituacaoFatura;
use App\Faturas\LeitorDeFaturas;
use App\Filament\Resources\Faturas\Pages\ListFaturas;
use App\Filament\Resources\Faturas\Pages\ViewFatura;
use App\Filament\Resources\Integracoes\Pages\EditIntegracao;
use App\Filament\Resources\Integracoes\Pages\ListIntegracoes;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Models\User;
use App\Support\Arquivos;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\LeitorFalso;
use Tests\TestCase;

class TelasDeFaturaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        Storage::fake('local');
        $this->actingAs(User::factory()->financeiro()->create());
    }

    private function faturaParaConferir(array $atributos = []): FaturaRecebida
    {
        Arquivos::disco()->put('faturas/2026/12/teste.pdf', '%PDF-1.7 conteúdo');

        return FaturaRecebida::factory()->paraConferir()->create($atributos + ['caminho' => 'faturas/2026/12/teste.pdf']);
    }

    public function test_lista_abre_na_fila_de_conferencia(): void
    {
        $pendente = $this->faturaParaConferir();
        $descartada = FaturaRecebida::factory()->create(['situacao' => SituacaoFatura::Descartada]);

        Livewire::test(ListFaturas::class)
            ->assertCanSeeTableRecords([$pendente])
            ->assertCanNotSeeTableRecords([$descartada])
            ->set('activeTab', 'todas')
            ->assertCanSeeTableRecords([$pendente, $descartada]);
    }

    public function test_lanca_em_despesa_existente_corrigindo_o_valor(): void
    {
        $fatura = $this->faturaParaConferir();
        $despesa = Despesa::factory()->create(['valor_centavos' => null]);

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->mountAction('lancarEmDespesa')
            ->assertActionDataSet(['valor_centavos' => '487,90', 'vencimento' => '2026-12-15'])
            ->setActionData(['despesa_id' => $despesa->id, 'valor_centavos' => '500,00'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Fatura lançada na despesa');

        $this->assertSame(50000, $despesa->refresh()->valor_centavos);
        $this->assertSame('2026-12-15', $despesa->vencimento->toDateString());
        $this->assertCount(1, $despesa->anexos);
        $this->assertSame(SituacaoFatura::Lancada, $fatura->refresh()->situacao);
        $this->assertSame(auth()->id(), $fatura->resolvida_por);
    }

    public function test_cria_despesa_nova_pela_tela(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Operadora Exemplo']);
        $fatura = $this->faturaParaConferir();
        $fatura->forceFill(['fornecedor_id' => $fornecedor->id])->save();

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->mountAction('criarDespesa')
            ->assertActionDataSet(['descricao' => 'Operadora Exemplo (11/2026)', 'fornecedor_id' => $fornecedor->id])
            ->setActionData(['categoria_id' => Categoria::factory()->create()->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $despesa = Despesa::sole();
        $this->assertSame(48790, $despesa->valor_centavos);
        $this->assertSame('2026-11-01', $despesa->competencia->toDateString());
        $this->assertSame($despesa->id, $fatura->refresh()->despesa_id);
    }

    public function test_criar_despesa_ja_vem_com_a_categoria_sugerida(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Operadora Exemplo']);
        $categoria = Categoria::factory()->create(['nome' => 'Telefonia']);
        Despesa::factory()->count(2)->create(['fornecedor_id' => $fornecedor->id, 'categoria_id' => $categoria->id]);
        $fatura = $this->faturaParaConferir();
        $fatura->forceFill(['fornecedor_id' => $fornecedor->id])->save();

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->mountAction('criarDespesa')
            ->assertActionDataSet(['categoria_id' => $categoria->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($categoria->id, Despesa::latest('id')->first()->categoria_id);
    }

    public function test_descartar_pede_motivo_e_ler_de_novo_refaz_a_leitura(): void
    {
        $fatura = $this->faturaParaConferir();

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->callAction('descartar', ['motivo' => ''])
            ->assertHasActionErrors(['motivo' => 'required']);

        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que(['eh_cobranca' => false]));

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->callAction('lerDeNovo')
            ->assertNotified();

        $this->assertStringContainsString('não parece uma fatura', $fatura->refresh()->motivo);

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->callAction('descartar', ['motivo' => 'Comprovante, não fatura'])
            ->assertHasNoActionErrors();

        $this->assertSame(SituacaoFatura::Descartada, $fatura->refresh()->situacao);

        // Resolvida, não oferece mais as ações.
        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->assertActionHidden('lancarEmDespesa')
            ->assertActionHidden('descartar');
    }

    public function test_consulta_ve_mas_nao_confere_nem_busca(): void
    {
        $fatura = $this->faturaParaConferir();
        $this->actingAs(User::factory()->consulta()->create());

        Livewire::test(ViewFatura::class, ['record' => $fatura->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('lancarEmDespesa')
            ->assertActionHidden('criarDespesa')
            ->assertActionHidden('descartar');

        Livewire::test(ListFaturas::class)->assertActionHidden('buscarAgora');
    }

    public function test_buscar_agora_avisa_quando_a_integracao_esta_desligada(): void
    {
        Http::fake();

        Livewire::test(ListFaturas::class)
            ->callAction('buscarAgora')
            ->assertNotified('Não foi possível buscar');

        Http::assertNothingSent();
    }

    public function test_buscar_agora_explica_por_que_nada_entrou(): void
    {
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($chave, $privada);

        $drive = Integracao::para('google_drive');
        $drive->fill(['ativa' => true, 'configuracao' => ['pasta' => 'PASTA123']]);
        $drive->atualizarCredenciais(['conta_de_servico' => json_encode(['client_email' => 'robo@projeto.iam.gserviceaccount.com', 'private_key' => $privada])]);
        $drive->save();

        $claude = Integracao::para('claude');
        $claude->ativa = true;
        $claude->atualizarCredenciais(['api_key' => 'sk-ant-teste']);
        $claude->save();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 't']),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => [['id' => 'f1', 'name' => 'conta.jpg', 'mimeType' => 'image/jpeg']]]),
            'www.googleapis.com/drive/v3/files/PASTA123*' => Http::response(['id' => 'PASTA123', 'name' => 'Faturas', 'mimeType' => 'application/vnd.google-apps.folder']),
        ]);

        Livewire::test(ListFaturas::class)
            ->callAction('buscarAgora')
            ->assertNotified(
                Notification::make()
                    ->title('Nenhuma fatura nova')
                    ->body('Nenhum PDF na pasta "Faturas". Ficou de fora 1 arquivo que não é PDF: só PDFs soltos na pasta são lidos.')
                    ->status('warning')
                    ->persistent(),
            );
    }

    public function test_integracoes_novas_aparecem_e_a_chave_do_google_e_validada(): void
    {
        $this->actingAs(User::factory()->administrador()->create());

        Livewire::test(ListIntegracoes::class)->assertOk();
        $this->assertSame(['claude', 'cloudtalk', 'google_drive'], Integracao::orderBy('chave')->pluck('chave')->all());

        $drive = Integracao::para('google_drive');

        Livewire::test(EditIntegracao::class, ['record' => $drive->getRouteKey()])
            ->fillForm(['credenciais_novas' => ['conta_de_servico' => '{"qualquer": "coisa"}']])
            ->call('save')
            ->assertHasFormErrors(['credenciais_novas.conta_de_servico']);

        Livewire::test(EditIntegracao::class, ['record' => $drive->getRouteKey()])
            ->fillForm([
                'ativa' => true,
                'credenciais_novas' => ['conta_de_servico' => json_encode(['client_email' => 'robo@projeto.iam.gserviceaccount.com', 'private_key' => 'chave'])],
                'configuracao' => ['pasta' => 'https://drive.google.com/drive/folders/PASTA123'],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.credenciais_novas.conta_de_servico', null)
            // Depois de salvar, a tela mostra com quem compartilhar a pasta, mas nunca a chave.
            ->assertSee('robo@projeto.iam.gserviceaccount.com');

        $this->assertTrue($drive->refresh()->ativa);
        $this->assertSame('https://drive.google.com/drive/folders/PASTA123', $drive->config('pasta'));

        // Integração sem configuração (Claude) abre e salva só com a chave.
        Livewire::test(EditIntegracao::class, ['record' => Integracao::para('claude')->getRouteKey()])
            ->fillForm(['ativa' => true, 'credenciais_novas' => ['api_key' => 'sk-ant-teste']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('sk-ant-teste', Integracao::para('claude')->credencial('api_key'));
    }
}
