<?php

namespace Tests\Feature\Telas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Categoria;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ações da tela do mês (POST /dados/despesas...): o servidor confere a policy e
 * as regras do model em cada uma; a tela só mostra o que ele devolve.
 */
class DespesaPelaTelaTest extends TestCase
{
    private User $financeiro;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
        $this->financeiro = User::factory()->financeiro()->create();
    }

    private function pdf(string $nome = 'boleto.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nome, 50, 'application/pdf');
    }

    // Lançar e editar

    public function test_lanca_despesa_com_anexo_e_devolve_como_a_tela_le(): void
    {
        $this->actingAs($this->financeiro);
        $categoria = Categoria::factory()->create();
        $fornecedor = Fornecedor::factory()->create();

        $resposta = $this->post('/dados/despesas', [
            'descricao' => '  Aluguel da sede ',
            'fornecedorId' => $fornecedor->id,
            'categoriaId' => $categoria->id,
            'valor' => '1234567',
            'vencimento' => '2026-12-10',
            'anexos' => [$this->pdf('boleto dezembro.pdf')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $despesa = Despesa::sole();
        $resposta->assertJsonPath('id', $despesa->id)
            ->assertJsonPath('valor', 1_234_567)
            ->assertJsonPath('competencia', '2026-12')
            ->assertJsonPath('anexos.0.nome', 'boleto dezembro.pdf');
        $this->assertSame('Aluguel da sede', $despesa->descricao);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
        $this->assertSame($this->financeiro->id, $despesa->criado_por);
        Storage::disk('local')->assertExists($despesa->anexos[0]);
    }

    public function test_despesa_sem_valor_fica_aguardando_valor(): void
    {
        $this->actingAs($this->financeiro);

        $this->postJson('/dados/despesas', [
            'descricao' => 'Conta de luz',
            'categoriaId' => Categoria::factory()->create()->id,
            'vencimento' => '2026-12-20',
            'competencia' => '2026-11',
        ])->assertCreated()->assertJsonPath('situacao', 'sem-valor')->assertJsonPath('competencia', '2026-11');

        $this->assertSame(SituacaoDespesa::AguardandoValor, Despesa::sole()->situacao);
    }

    public function test_valida_os_campos_com_mensagens_em_portugues(): void
    {
        $this->actingAs($this->financeiro);
        $desativada = Categoria::factory()->create(['ativo' => false]);

        $this->postJson('/dados/despesas', [
            'descricao' => '',
            'categoriaId' => $desativada->id,
            'valor' => 0,
            'vencimento' => '10/12/2026',
            'competencia' => '2026-13',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['descricao', 'categoriaId', 'valor', 'vencimento', 'competencia']);

        $this->assertSame(0, Despesa::count());
    }

    public function test_edita_mantendo_e_removendo_anexos(): void
    {
        $this->actingAs($this->financeiro);
        $categoria = Categoria::factory()->create();
        $this->post('/dados/despesas', [
            'descricao' => 'Licenças', 'categoriaId' => $categoria->id, 'valor' => 1000, 'vencimento' => '2026-12-10',
            'anexos' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $despesa = Despesa::sole();

        $this->post("/dados/despesas/{$despesa->id}", [
            'descricao' => 'Licenças de software', 'categoriaId' => $categoria->id, 'valor' => 2000, 'vencimento' => '2026-12-12',
            'anexosMantidos' => [1],
            'anexos' => [$this->pdf('c.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('anexos.*.nome', ['b.pdf', 'c.pdf']);

        $despesa->refresh();
        $this->assertSame('Licenças de software', $despesa->descricao);
        $this->assertSame(2000, $despesa->valor_centavos);
        $this->assertSame('2026-12-12', $despesa->vencimento->toDateString());
    }

    public function test_categoria_desativada_que_ja_era_da_despesa_continua_valendo_na_edicao(): void
    {
        $this->actingAs($this->financeiro);
        $categoria = Categoria::factory()->create();
        $despesa = Despesa::factory()->create(['categoria_id' => $categoria->id, 'vencimento' => '2026-12-10']);
        $categoria->update(['ativo' => false]);

        $this->postJson("/dados/despesas/{$despesa->id}", [
            'descricao' => 'Outra descrição', 'categoriaId' => $categoria->id, 'vencimento' => '2026-12-10',
            'anexosMantidos' => [],
        ])->assertOk();
    }

    public function test_consulta_nao_lanca_nem_edita(): void
    {
        $despesa = Despesa::factory()->create();
        $this->actingAs(User::factory()->consulta()->create());
        $dados = ['descricao' => 'X', 'categoriaId' => $despesa->categoria_id, 'vencimento' => '2026-12-10'];

        $this->postJson('/dados/despesas', $dados)->assertForbidden();
        $this->postJson("/dados/despesas/{$despesa->id}", $dados)->assertForbidden();
    }

    // Pagar e estornar

    public function test_registra_pagamento_com_comprovante_e_estorna(): void
    {
        $this->actingAs($this->financeiro);
        $despesa = Despesa::factory()->create(['valor_centavos' => 10_000, 'vencimento' => '2026-12-10']);
        $conta = ContaPagamento::factory()->create();

        $this->post("/dados/despesas/{$despesa->id}/pagamento", [
            'pagoEm' => '2026-12-14', 'valor' => 10_350, 'contaPagamentoId' => $conta->id,
            'comprovante' => $this->pdf('comprovante.pdf'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('situacao', 'paga')
            ->assertJsonPath('valorExibido', 10_350)
            ->assertJsonPath('pagoEm', '2026-12-14');

        $pagamento = $despesa->fresh()->pagamentoValido;
        $this->assertSame($conta->id, $pagamento->conta_pagamento_id);
        Storage::disk('local')->assertExists($pagamento->comprovante);

        $this->postJson("/dados/despesas/{$despesa->id}/estorno", ['motivo' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->postJson("/dados/despesas/{$despesa->id}/estorno", ['motivo' => 'Pago na conta errada'])
            ->assertOk()->assertJsonPath('situacao', 'atrasada');
    }

    public function test_pagamento_sem_comprovante_ou_no_futuro_e_recusado(): void
    {
        $this->actingAs($this->financeiro);
        $despesa = Despesa::factory()->create(['valor_centavos' => 10_000]);

        $this->postJson("/dados/despesas/{$despesa->id}/pagamento", ['pagoEm' => '2026-12-20', 'valor' => 10_000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pagoEm', 'comprovante']);
        $this->assertNotSame(SituacaoDespesa::Paga, $despesa->fresh()->situacao);
    }

    public function test_despesa_sem_valor_nao_e_paga_pela_tela(): void
    {
        $this->actingAs($this->financeiro);
        $despesa = Despesa::factory()->semValor()->create();

        $this->post("/dados/despesas/{$despesa->id}/pagamento", [
            'pagoEm' => '2026-12-14', 'valor' => 1000, 'comprovante' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_consulta_nao_paga_nem_cancela(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 10_000]);
        $this->actingAs(User::factory()->consulta()->create());

        $this->post("/dados/despesas/{$despesa->id}/pagamento", [
            'pagoEm' => '2026-12-14', 'valor' => 10_000, 'comprovante' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => 'x'])->assertForbidden();
    }

    // Cancelar

    public function test_cancela_com_motivo(): void
    {
        $this->actingAs($this->financeiro);
        $despesa = Despesa::factory()->create();

        $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => 'Lançada em dobro'])->assertOk();

        $this->assertSame(SituacaoDespesa::Cancelada, $despesa->fresh()->situacao);
        $this->getJson('/dados/mes/'.$despesa->vencimento->format('Y-m'))->assertJsonPath('despesas', []);
    }

    // Aprovação

    public function test_aprovador_aprova_e_recusa_quem_lancou_nao(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 1, incluirRecorrencias: false))->salvar();
        $this->actingAs($this->financeiro);
        $uma = Despesa::factory()->create(['valor_centavos' => 5_000]);
        $outra = Despesa::factory()->create(['valor_centavos' => 6_000]);

        $this->postJson("/dados/despesas/{$uma->id}/aprovacao")->assertForbidden();

        $this->actingAs(User::factory()->aprovador()->create());
        $this->postJson("/dados/despesas/{$uma->id}/aprovacao")->assertOk()->assertJsonPath('situacao', 'pendente');
        $this->postJson("/dados/despesas/{$outra->id}/recusa", ['motivo' => 'Sem nota fiscal'])
            ->assertOk()
            ->assertJsonPath('situacao', 'recusada')
            ->assertJsonPath('motivoRecusa', 'Sem nota fiscal');

        $this->assertSame(SituacaoAprovacao::Aprovada, $uma->fresh()->aprovacao);
        $this->assertSame(SituacaoAprovacao::Recusada, $outra->fresh()->aprovacao);
    }

    public function test_despesa_ja_aprovada_nao_se_aprova_de_novo(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 1, incluirRecorrencias: false))->salvar();
        $this->actingAs($this->financeiro);
        $despesa = Despesa::factory()->create(['valor_centavos' => 5_000]);
        $this->actingAs(User::factory()->aprovador()->create());
        $this->postJson("/dados/despesas/{$despesa->id}/aprovacao")->assertOk();

        // Já aprovada: a policy não deixa aprovar de novo.
        $this->postJson("/dados/despesas/{$despesa->id}/aprovacao")->assertForbidden();
    }

    // Anexos

    public function test_anexo_abre_por_link_temporario_so_para_quem_ve_despesas(): void
    {
        $this->actingAs($this->financeiro);
        $this->post('/dados/despesas', [
            'descricao' => 'Com anexo', 'categoriaId' => Categoria::factory()->create()->id, 'vencimento' => '2026-12-10',
            'anexos' => [$this->pdf()],
        ], ['Accept' => 'application/json'])->assertCreated();
        $despesa = Despesa::sole();

        $this->get("/dados/despesas/{$despesa->id}/anexos/0")->assertRedirect();
        $this->get("/dados/despesas/{$despesa->id}/anexos/5")->assertNotFound();
    }
}
