<?php

namespace Tests\Feature\Faturas;

use App\Enums\SituacaoFatura;
use App\Faturas\LeitorDeFaturas;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Models\User;
use App\Support\Arquivos;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    public function test_tela_abre_e_lista_pendentes_e_resolvidas(): void
    {
        $pendente = $this->faturaParaConferir();
        $descartada = FaturaRecebida::factory()->create(['situacao' => SituacaoFatura::Descartada, 'motivo' => 'Arquivo errado']);

        $this->get('/faturas')->assertOk()->assertSee('Faturas recebidas');
        $this->get('/antigo/faturas')->assertRedirect('/faturas');

        $resposta = $this->getJson('/dados/faturas')
            ->assertOk()
            ->assertJsonPath('pode.buscar', true)
            ->assertJsonCount(2, 'faturas');

        $faturas = collect($resposta->json('faturas'))->keyBy('id');
        $this->assertTrue($faturas[$pendente->id]['pendente']);
        $this->assertTrue($faturas[$pendente->id]['pode']['conferir']);
        $this->assertSame(48790, $faturas[$pendente->id]['valor']);
        $this->assertSame('2026-12-15', $faturas[$pendente->id]['vencimento']);
        $this->assertSame('2026-11', $faturas[$pendente->id]['competencia']);
        $this->assertStringEndsWith("/dados/faturas/{$pendente->id}/pdf", $faturas[$pendente->id]['pdf']);
        $this->assertFalse($faturas[$descartada->id]['pendente']);
        $this->assertFalse($faturas[$descartada->id]['pode']['conferir']);
        $this->assertSame('Motivo do descarte', $faturas[$descartada->id]['rotuloMotivo']);
    }

    public function test_pdf_abre_por_link_temporario(): void
    {
        $fatura = $this->faturaParaConferir();

        $this->get("/dados/faturas/{$fatura->id}/pdf")->assertRedirect();
    }

    public function test_lanca_em_despesa_existente_corrigindo_o_valor(): void
    {
        $fatura = $this->faturaParaConferir();
        $despesa = Despesa::factory()->create(['valor_centavos' => null]);

        $this->getJson("/dados/faturas/{$fatura->id}/despesas-em-aberto")
            ->assertOk()
            ->assertJsonPath('despesas.0.id', $despesa->id);

        $this->postJson("/dados/faturas/{$fatura->id}/lancamento", ['despesaId' => $despesa->id, 'valor' => 0, 'vencimento' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['valor', 'vencimento']);

        $this->postJson("/dados/faturas/{$fatura->id}/lancamento", [
            'despesaId' => $despesa->id,
            'valor' => 50000,
            'vencimento' => '2026-12-15',
        ])
            ->assertOk()
            ->assertJsonPath('situacao', 'lancada')
            ->assertJsonPath('despesa.id', $despesa->id)
            ->assertJsonPath('pode.conferir', false);

        $this->assertSame(50000, $despesa->refresh()->valor_centavos);
        $this->assertSame('2026-12-15', $despesa->vencimento->toDateString());
        $this->assertCount(1, $despesa->anexos);
        $this->assertSame(SituacaoFatura::Lancada, $fatura->refresh()->situacao);
        $this->assertSame(auth()->id(), $fatura->resolvida_por);

        // Resolvida, não aceita mais conferência.
        $this->postJson("/dados/faturas/{$fatura->id}/descarte", ['motivo' => 'qualquer'])->assertForbidden();
    }

    public function test_cria_despesa_nova_pela_tela(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Operadora Exemplo']);
        $fatura = $this->faturaParaConferir();
        $fatura->forceFill(['fornecedor_id' => $fornecedor->id])->save();

        $this->getJson('/dados/faturas')
            ->assertJsonPath('faturas.0.descricaoSugerida', 'Operadora Exemplo (11/2026)')
            ->assertJsonPath('faturas.0.fornecedorId', $fornecedor->id);

        $this->postJson("/dados/faturas/{$fatura->id}/despesa", ['descricao' => '', 'valor' => 48790, 'vencimento' => '2026-12-15'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['descricao', 'categoriaId']);

        $resposta = $this->postJson("/dados/faturas/{$fatura->id}/despesa", [
            'descricao' => 'Operadora Exemplo (11/2026)',
            'fornecedorId' => $fornecedor->id,
            'categoriaId' => Categoria::factory()->create()->id,
            'centroCustoId' => null,
            'valor' => 48790,
            'vencimento' => '2026-12-15',
            'competencia' => null,
        ])->assertOk()->assertJsonPath('situacao', 'lancada');

        $despesa = Despesa::sole();
        $resposta->assertJsonPath('despesaCriada', ['id' => $despesa->id, 'mes' => '2026-12']);
        $this->assertSame(48790, $despesa->valor_centavos);
        $this->assertSame($fornecedor->id, $despesa->fornecedor_id);
        $this->assertSame('2026-11-01', $despesa->competencia->toDateString());
        $this->assertSame($despesa->id, $fatura->refresh()->despesa_id);
    }

    public function test_criar_despesa_aceita_outra_competencia_e_recusa_categoria_desativada(): void
    {
        $fatura = $this->faturaParaConferir();
        $desativada = Categoria::factory()->create(['ativo' => false]);
        $dados = ['descricao' => 'Conta', 'valor' => 1000, 'vencimento' => '2026-12-15'];

        $this->postJson("/dados/faturas/{$fatura->id}/despesa", $dados + ['categoriaId' => $desativada->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categoriaId']);

        $this->postJson("/dados/faturas/{$fatura->id}/despesa", $dados + ['categoriaId' => Categoria::factory()->create()->id, 'competencia' => '2026-10'])
            ->assertOk();

        $this->assertSame('2026-10-01', Despesa::sole()->competencia->toDateString());
    }

    public function test_descartar_pede_motivo_e_ler_de_novo_refaz_a_leitura(): void
    {
        $fatura = $this->faturaParaConferir();

        $this->postJson("/dados/faturas/{$fatura->id}/descarte", ['motivo' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['motivo' => 'Informe o motivo.']);

        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que(['eh_cobranca' => false]));

        $this->postJson("/dados/faturas/{$fatura->id}/leitura")
            ->assertOk()
            ->assertJsonPath('pendente', true);

        $this->assertStringContainsString('não parece uma fatura', $fatura->refresh()->motivo);

        $this->postJson("/dados/faturas/{$fatura->id}/descarte", ['motivo' => 'Comprovante, não fatura'])
            ->assertOk()
            ->assertJsonPath('situacao', 'descartada')
            ->assertJsonPath('motivo', 'Comprovante, não fatura');

        $this->assertSame(SituacaoFatura::Descartada, $fatura->refresh()->situacao);
        $this->postJson("/dados/faturas/{$fatura->id}/leitura")->assertForbidden();
    }

    public function test_consulta_ve_mas_nao_confere_nem_busca(): void
    {
        $fatura = $this->faturaParaConferir();
        $despesa = Despesa::factory()->create();
        $this->actingAs(User::factory()->consulta()->create());

        $this->get('/faturas')->assertOk();
        $this->getJson('/dados/faturas')
            ->assertOk()
            ->assertJsonPath('pode.buscar', false)
            ->assertJsonPath('faturas.0.pode.conferir', false);

        $this->getJson("/dados/faturas/{$fatura->id}/despesas-em-aberto")->assertForbidden();
        $this->postJson("/dados/faturas/{$fatura->id}/lancamento", ['despesaId' => $despesa->id, 'valor' => 100, 'vencimento' => '2026-12-15'])->assertForbidden();
        $this->postJson("/dados/faturas/{$fatura->id}/despesa", [])->assertForbidden();
        $this->postJson("/dados/faturas/{$fatura->id}/descarte", ['motivo' => 'x'])->assertForbidden();
        $this->postJson("/dados/faturas/{$fatura->id}/leitura")->assertForbidden();
        $this->postJson('/dados/faturas/busca')->assertForbidden();

        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->refresh()->situacao);
    }

    public function test_buscar_agora_avisa_quando_a_integracao_esta_desligada(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->administrador()->create());

        $this->getJson('/dados/faturas')->assertJsonPath('pode.buscar', true);
        $this->postJson('/dados/faturas/busca')->assertUnprocessable()->assertJsonStructure(['message']);

        Http::assertNothingSent();
    }

    public function test_buscar_agora_explica_por_que_nada_entrou(): void
    {
        $this->actingAs(User::factory()->administrador()->create());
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

        $this->postJson('/dados/faturas/busca')
            ->assertOk()
            ->assertExactJson([
                'novas' => 0,
                'titulo' => 'Nenhuma fatura nova',
                'texto' => 'Nenhum PDF na pasta "Faturas". Ficou de fora 1 arquivo que não é PDF: só PDFs soltos na pasta são lidos.',
                'atencao' => true,
            ]);
    }

    public function test_integracoes_novas_aparecem_e_a_chave_do_google_e_validada(): void
    {
        $this->actingAs(User::factory()->administrador()->create());

        $this->getJson('/dados/integracoes')->assertOk();
        $this->assertSame(['claude', 'cloudtalk', 'google_drive'], Integracao::orderBy('chave')->pluck('chave')->all());

        $this->postJson('/dados/integracoes/google_drive', [
            'ativa' => false,
            'credenciais' => ['conta_de_servico' => '{"qualquer": "coisa"}'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['credenciais.conta_de_servico']);

        $chave = json_encode(['client_email' => 'robo@projeto.iam.gserviceaccount.com', 'private_key' => 'chave-secreta']);
        $resposta = $this->postJson('/dados/integracoes/google_drive', [
            'ativa' => true,
            'credenciais' => ['conta_de_servico' => $chave],
            'configuracao' => ['pasta' => 'https://drive.google.com/drive/folders/PASTA123'],
        ])->assertOk();

        // Depois de salvar, a tela mostra com quem compartilhar a pasta, mas nunca a chave.
        $this->assertStringContainsString('robo@projeto.iam.gserviceaccount.com', (string) $resposta->json('configuracao.0.ajuda'));
        $this->assertStringNotContainsString('chave-secreta', $resposta->getContent());

        $drive = Integracao::para('google_drive');
        $this->assertTrue($drive->ativa);
        $this->assertSame('https://drive.google.com/drive/folders/PASTA123', $drive->config('pasta'));

        // Integração sem configuração (Claude) salva só com a chave.
        $this->postJson('/dados/integracoes/claude', ['ativa' => true, 'credenciais' => ['api_key' => 'sk-ant-teste']])
            ->assertOk()
            ->assertJsonPath('configuracao', []);

        $this->assertSame('sk-ant-teste', Integracao::para('claude')->credencial('api_key'));
    }
}
