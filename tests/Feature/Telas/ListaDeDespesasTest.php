<?php

namespace Tests\Feature\Telas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lista de despesas (/despesas, GET /dados/despesas) e detalhe (/despesas/{id},
 * GET /dados/despesas/{id}). As ações são as do DespesaController, testadas em DespesaPelaTelaTest.
 */
class ListaDeDespesasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
    }

    public function test_abas_com_contagem_total_e_aba_padrao(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $aberta = Despesa::factory()->create(['descricao' => 'Aberta', 'vencimento' => '2026-12-20', 'valor_centavos' => 10_000]);
        $atrasada = Despesa::factory()->create(['descricao' => 'Atrasada', 'vencimento' => '2026-12-01', 'valor_centavos' => 5_000]);
        $semValor = Despesa::factory()->semValor()->create(['descricao' => 'Sem valor', 'vencimento' => '2026-12-25']);
        $paga = Despesa::factory()->create(['descricao' => 'Paga', 'vencimento' => '2026-12-02', 'valor_centavos' => 2_000]);
        $paga->registrarPagamento(['pago_em' => '2026-12-02', 'valor_centavos' => 2_000]);
        $cancelada = Despesa::factory()->create(['descricao' => 'Cancelada', 'valor_centavos' => 1_000]);
        $cancelada->cancelar('Em dobro');

        $resposta = $this->getJson('/dados/despesas')->assertOk();

        $resposta->assertJsonPath('filtros.aba', 'em_aberto')
            ->assertJsonPath('quantidade', 3)
            ->assertJsonPath('total', 15_000)
            ->assertJsonPath('pagina', 1)
            ->assertJsonPath('paginas', 1)
            ->assertJsonPath('opcoes', null);
        // ordem padrão: vencimento, do mais antigo
        $this->assertSame([$atrasada->id, $aberta->id, $semValor->id], array_column($resposta->json('despesas'), 'id'));
        $abas = collect($resposta->json('abas'))->pluck('quantidade', 'chave')->all();
        // sem aprovação ligada e sem nada esperando, a aba "Para aprovar" não aparece
        $this->assertSame([
            'em_aberto' => 3, 'atrasadas' => 1, 'aguardando_valor' => 1, 'pagas' => 1, 'canceladas' => 1, 'todas' => 5,
        ], $abas);

        $linha = $resposta->json('despesas.1');
        $this->assertSame('Aberta', $linha['descricao']);
        $this->assertSame(route('despesas.detalhe', $aberta), $linha['url']);
        $this->assertNotNull($linha['categoria']);
        $this->assertFalse($linha['pode']['editar']);

        $this->getJson('/dados/despesas?aba=pagas')->assertJsonPath('despesas.0.id', $paga->id)->assertJsonPath('total', 2_000);
        $this->getJson('/dados/despesas?aba=canceladas')->assertJsonPath('despesas.0.id', $cancelada->id);
        $this->getJson('/dados/despesas?aba=aguardando_valor')->assertJsonPath('quantidade', 1);
        // aba que não existe volta para a padrão
        $this->getJson('/dados/despesas?aba=xyz')->assertJsonPath('filtros.aba', 'em_aberto');
    }

    public function test_aba_para_aprovar_aparece_com_a_aprovacao_ligada(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 1, incluirRecorrencias: false))->salvar();
        $this->actingAs(User::factory()->financeiro()->create());
        $pendente = Despesa::factory()->create(['valor_centavos' => 9_000]);

        $resposta = $this->getJson('/dados/despesas?aba=para_aprovar')->assertOk();

        $this->assertContains('para_aprovar', array_column($resposta->json('abas'), 'chave'));
        $resposta->assertJsonPath('despesas.0.id', $pendente->id)->assertJsonPath('quantidade', 1);
    }

    public function test_busca_e_filtros(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $setor = Categoria::factory()->create(['nome' => 'Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $outra = Categoria::factory()->create(['nome' => 'Escritório']);
        $google = Fornecedor::factory()->create(['nome' => 'Google']);
        $centro = CentroCusto::factory()->create();
        $recorrencia = Recorrencia::factory()->create(['categoria_id' => $software->id]);

        $workspace = Despesa::factory()->create([
            'descricao' => 'Workspace', 'categoria_id' => $software->id, 'fornecedor_id' => $google->id,
            'centro_custo_id' => $centro->id, 'vencimento' => '2026-12-10', 'competencia' => '2026-11-01', 'numero_documento' => 'NF-123',
        ]);
        $servidor = Despesa::factory()->create([
            'descricao' => 'Servidor', 'categoria_id' => $setor->id, 'vencimento' => '2027-01-10', 'competencia' => '2026-12-01',
            'recorrencia_id' => $recorrencia->id,
        ]);
        $papel = Despesa::factory()->create(['descricao' => 'Papel 100%', 'categoria_id' => $outra->id, 'vencimento' => '2026-12-20', 'competencia' => '2027-02-01']);

        $ids = fn (string $q): array => array_column($this->getJson("/dados/despesas?aba=todas&{$q}")->assertOk()->json('despesas'), 'id');

        $this->assertSame([$workspace->id], $ids('busca=work'));
        $this->assertSame([$workspace->id], $ids('busca=google'));
        $this->assertSame([$workspace->id], $ids('busca=NF-1'));
        $this->assertSame([$papel->id], $ids('busca=100%25'));
        $this->assertSame([$workspace->id], $ids("fornecedor={$google->id}"));
        // categoria de cima traz as de dentro
        $this->assertSame([$workspace->id, $servidor->id], $ids("categoria={$setor->id}"));
        $this->assertSame([$workspace->id], $ids("categoria={$software->id}"));
        $this->assertSame([$workspace->id], $ids("centro={$centro->id}"));
        $this->assertSame([$servidor->id], $ids("recorrencia={$recorrencia->id}"));
        $this->assertSame([$workspace->id, $papel->id], $ids('vencimentoDe=2026-12-01&vencimentoAte=2026-12-31'));
        $this->assertSame([$servidor->id], $ids('vencimentoDe=2027-01-01'));
        $this->assertSame([$workspace->id], $ids('competenciaAte=2026-11'));
        $this->assertSame([$servidor->id], $ids('competenciaDe=2026-12&competenciaAte=2026-12'));
        // valor que não serve é ignorado, não quebra a lista
        $this->assertCount(3, $ids('vencimentoDe=ontem&competenciaDe=2026-13&aprovacao=xyz&fornecedor=abc'));

        $opcoes = $this->getJson('/dados/despesas?opcoes=1')->assertOk()->json('opcoes');
        $this->assertContains('Google', array_column($opcoes['fornecedores'], 'nome'));
        $this->assertContains('Tecnologia › Software', array_column($opcoes['categorias'], 'nome'));
        $this->assertSame([$recorrencia->id], array_column($opcoes['recorrencias'], 'id'));
        $this->assertSame(['pendente', 'aprovada', 'recusada'], array_column($opcoes['aprovacao'], 'id'));
    }

    public function test_ordem_e_paginas(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $cara = Despesa::factory()->create(['descricao' => 'Cara', 'valor_centavos' => 900_000, 'vencimento' => '2026-12-28']);
        Despesa::factory()->count(50)->create(['descricao' => 'Zeta', 'valor_centavos' => 100, 'vencimento' => '2026-12-20']);
        $antiga = Despesa::factory()->create(['descricao' => 'Antiga', 'valor_centavos' => 200, 'vencimento' => '2026-12-16']);

        $this->getJson('/dados/despesas')
            ->assertJsonPath('quantidade', 52)
            ->assertJsonPath('paginas', 2)
            ->assertJsonCount(50, 'despesas')
            ->assertJsonPath('despesas.0.id', $antiga->id);
        $this->getJson('/dados/despesas?pagina=2')
            ->assertJsonCount(2, 'despesas')
            ->assertJsonPath('despesas.1.id', $cara->id);
        $this->getJson('/dados/despesas?ordem=valor&direcao=desc')->assertJsonPath('despesas.0.id', $cara->id);
        $this->getJson('/dados/despesas?ordem=vencimento&direcao=desc')->assertJsonPath('despesas.0.id', $cara->id);
        $this->getJson('/dados/despesas?ordem=descricao')->assertJsonPath('despesas.0.id', $antiga->id);
        // ordem que não existe vira a padrão
        $this->getJson('/dados/despesas?ordem=id;drop')->assertJsonPath('filtros.ordem', 'vencimento');
    }

    public function test_detalhe_com_pagamentos_estorno_e_comprovante(): void
    {
        Storage::fake(config('filament.default_filesystem_disk'));
        $financeiro = User::factory()->financeiro()->create(['name' => 'Bruna Financeiro']);
        $this->actingAs($financeiro);
        $recorrencia = Recorrencia::factory()->create(['descricao' => 'Internet mensal']);
        $conta = ContaPagamento::factory()->create(['nome' => 'Conta Itaú']);
        $despesa = Despesa::factory()->create([
            'descricao' => 'Internet', 'valor_centavos' => 10_000, 'vencimento' => '2026-12-10', 'competencia' => '2026-12-01',
            'recorrencia_id' => $recorrencia->id, 'observacoes' => 'Plano empresarial',
        ]);

        $this->post("/dados/despesas/{$despesa->id}/pagamento", [
            'pagoEm' => '2026-12-09', 'valor' => 10_000, 'contaPagamentoId' => $conta->id,
            'comprovante' => UploadedFile::fake()->create('comprovante.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson("/dados/despesas/{$despesa->id}/estorno", ['motivo' => 'Pago na conta errada'])->assertOk();
        $this->post("/dados/despesas/{$despesa->id}/pagamento", [
            'pagoEm' => '2026-12-10', 'valor' => 10_200,
            'comprovante' => UploadedFile::fake()->create('certo.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $d = $this->getJson("/dados/despesas/{$despesa->id}")->assertOk()->json('despesa');

        $this->assertSame('Internet', $d['descricao']);
        $this->assertSame('paga', $d['situacao']);
        $this->assertSame(10_200, $d['valorExibido']);
        $this->assertSame('Plano empresarial', $d['observacoes']);
        $this->assertSame('Bruna Financeiro', $d['criadaPor']);
        $this->assertSame('15/12/2026 10:00', $d['criadaEm']);
        $this->assertSame(['descricao' => 'Internet mensal', 'url' => route('recorrencias', ['editar' => $recorrencia->id])], $d['recorrencia']);
        $this->assertNull($d['aprovacaoDetalhe']);
        $this->assertCount(2, $d['pagamentos']);
        [$valendo, $estornado] = $d['pagamentos'];
        $this->assertSame('2026-12-10', $valendo['pagoEm']);
        $this->assertNull($valendo['estorno']);
        $this->assertSame('certo.pdf', $valendo['comprovante']['nome']);
        $this->assertSame('Conta Itaú', $estornado['conta']);
        $this->assertSame('Bruna Financeiro', $estornado['registradoPor']);
        $this->assertSame(['em' => '15/12/2026 10:00', 'por' => 'Bruna Financeiro', 'motivo' => 'Pago na conta errada'], $estornado['estorno']);

        $this->get($valendo['comprovante']['url'])->assertRedirect();

        // comprovante de outra despesa não abre por este endereço
        $outra = Despesa::factory()->create();
        $pagamento = $despesa->pagamentos()->first();
        $this->get("/dados/despesas/{$outra->id}/pagamentos/{$pagamento->id}/comprovante")->assertNotFound();

        // quem não edita recorrências vê o nome, sem link
        $this->actingAs(User::factory()->consulta()->create());
        $this->getJson("/dados/despesas/{$despesa->id}")
            ->assertJsonPath('despesa.recorrencia.url', null)
            ->assertJsonPath('despesa.pode.estornar', false);
    }

    public function test_detalhe_mostra_a_aprovacao(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 1, incluirRecorrencias: false))->salvar();
        $this->actingAs(User::factory()->financeiro()->create());
        $despesa = Despesa::factory()->create(['valor_centavos' => 50_000]);

        $this->getJson("/dados/despesas/{$despesa->id}")
            ->assertJsonPath('despesa.aprovacaoDetalhe.chave', 'pendente')
            ->assertJsonPath('despesa.aprovacaoDetalhe.por', null);

        $this->actingAs(User::factory()->aprovador()->create(['name' => 'Ana Aprovadora']));
        $this->getJson("/dados/despesas/{$despesa->id}")->assertJsonPath('despesa.pode.aprovar', true);
        $this->postJson("/dados/despesas/{$despesa->id}/recusa", ['motivo' => 'Sem nota'])->assertOk();

        $this->getJson("/dados/despesas/{$despesa->id}")
            ->assertJsonPath('despesa.aprovacaoDetalhe.chave', 'recusada')
            ->assertJsonPath('despesa.aprovacaoDetalhe.por', 'Ana Aprovadora')
            ->assertJsonPath('despesa.aprovacaoDetalhe.em', '15/12/2026 10:00')
            ->assertJsonPath('despesa.aprovacaoDetalhe.motivoRecusa', 'Sem nota');
    }

    public function test_telas_e_acesso(): void
    {
        $despesa = Despesa::factory()->create();

        $this->actingAs(User::factory()->consulta()->create());
        $this->get('/despesas')->assertOk()
            ->assertSee('js/lista-de-despesas.js', escape: false)
            ->assertSee('js/acoes-despesa.js', escape: false)
            ->assertDontSee('data-acao="nova"', escape: false);
        $this->get("/despesas/{$despesa->id}")->assertOk()->assertSee('js/despesa.js', escape: false);
        $this->get('/despesas/999999')->assertNotFound();

        $this->actingAs(User::factory()->financeiro()->create());
        $this->get('/despesas')->assertOk()->assertSee('data-acao="nova"', escape: false);

        $semPerfil = User::factory()->create();
        $this->actingAs($semPerfil);
        $this->get('/despesas')->assertForbidden();
        $this->get("/despesas/{$despesa->id}")->assertForbidden();
        $this->getJson('/dados/despesas')->assertForbidden();
        $this->getJson("/dados/despesas/{$despesa->id}")->assertForbidden();
    }
}
