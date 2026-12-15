<?php

namespace Tests\Feature\Telas;

use App\Enums\SituacaoDespesa;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
use Tests\TestCase;

/**
 * Tela de recorrências (/recorrencias) e as rotas /dados/recorrencias: listar,
 * criar e editar; ao salvar, as despesas que faltam são geradas na hora.
 */
class RecorrenciasPelaTelaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(array $mudancas = []): array
    {
        return array_merge([
            'descricao' => 'Aluguel da sede',
            'fornecedorId' => null,
            'categoriaId' => Categoria::factory()->create()->id,
            'centroCustoId' => null,
            'tipoValor' => 'fixo',
            'valor' => 850000,
            'integracao' => null,
            'diaVencimento' => 10,
            'mesesAposCompetencia' => 0,
            'inicio' => '2026-12',
            'fim' => null,
            'observacoes' => null,
            'ativa' => true,
        ], $mudancas);
    }

    public function test_lista_com_o_que_a_tela_mostra(): void
    {
        $software = Categoria::factory()->create(['nome' => 'Software']);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $recorrencia = Recorrencia::factory()->cloudTalk()->create([
            'descricao' => 'CloudTalk', 'categoria_id' => $nuvem->id, 'inicio' => '2026-11-01', 'meses_apos_competencia' => 1, 'dia_vencimento' => 10,
        ]);
        $recorrencia->gerarDespesas();

        $this->actingAs(User::factory()->consulta()->create());

        $this->get('/recorrencias')->assertOk()->assertDontSee('data-acao="nova"', false);
        $this->getJson('/dados/recorrencias')
            ->assertOk()
            ->assertJsonPath('recorrencias.0.descricao', 'CloudTalk')
            ->assertJsonPath('recorrencias.0.categoria', 'Software › Nuvem')
            ->assertJsonPath('recorrencias.0.tipoValor', 'integracao')
            ->assertJsonPath('recorrencias.0.integracao', 'cloudtalk')
            ->assertJsonPath('recorrencias.0.integracaoNome', 'CloudTalk')
            ->assertJsonPath('recorrencias.0.vencimentoTexto', 'Dia 10 do mês seguinte')
            ->assertJsonPath('recorrencias.0.inicio', '2026-11')
            ->assertJsonPath('recorrencias.0.despesasGeradas', 3)
            ->assertJsonPath('recorrencias.0.pode.editar', false)
            ->assertJsonPath('pode.criar', false)
            ->assertJsonPath('integracoes.0', ['id' => 'cloudtalk', 'nome' => 'CloudTalk']);
    }

    public function test_cria_fixa_e_gera_as_despesas_na_hora(): void
    {
        $usuario = User::factory()->financeiro()->create();
        $this->actingAs($usuario);
        $fornecedor = Fornecedor::factory()->create();
        $centro = CentroCusto::factory()->create();

        $resposta = $this->postJson('/dados/recorrencias', $this->dados([
            'descricao' => ' Aluguel da sede ', 'fornecedorId' => $fornecedor->id, 'centroCustoId' => $centro->id, 'fim' => '2027-06',
        ]))->assertCreated()->assertJsonPath('geradas', 2);

        $recorrencia = Recorrencia::findOrFail($resposta->json('recorrencia.id'));
        $this->assertSame('Aluguel da sede', $recorrencia->descricao);
        $this->assertSame(850000, $recorrencia->valor_centavos);
        $this->assertSame('2027-06-01', $recorrencia->fim->toDateString());
        $this->assertSame($usuario->id, $recorrencia->criado_por);
        $this->assertSame(2, $recorrencia->despesas()->count());
        $this->assertSame(SituacaoDespesa::APagar, $recorrencia->despesas()->first()->situacao);
        $resposta->assertJsonPath('recorrencia.despesasGeradas', 2);
    }

    public function test_variavel_e_integracao_nao_guardam_valor(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $id = $this->postJson('/dados/recorrencias', $this->dados(['tipoValor' => 'variavel', 'valor' => 5000]))
            ->assertCreated()->assertJsonPath('recorrencia.valor', null)->json('recorrencia.id');
        $this->assertNull(Recorrencia::find($id)->valor_centavos);
        $this->assertSame(SituacaoDespesa::AguardandoValor, Recorrencia::find($id)->despesas()->first()->situacao);

        $id = $this->postJson('/dados/recorrencias', $this->dados([
            'descricao' => 'CloudTalk', 'tipoValor' => 'integracao', 'valor' => null, 'integracao' => 'cloudtalk',
            'diaVencimento' => 15, 'mesesAposCompetencia' => 1,
        ]))->assertCreated()->assertJsonPath('recorrencia.integracaoNome', 'CloudTalk')->json('recorrencia.id');

        // A de integração nasce aguardando o valor, vence no mês seguinte e sabe de qual conector vem.
        $despesa = Recorrencia::find($id)->despesas()->orderBy('competencia')->first();
        $this->assertSame(SituacaoDespesa::AguardandoValor, $despesa->situacao);
        $this->assertSame('2027-01-15', $despesa->vencimento->toDateString());
        $this->assertSame('cloudtalk', $despesa->integracaoDeOrigem());
    }

    public function test_validacoes(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $inativa = Categoria::factory()->create(['ativo' => false]);

        $this->postJson('/dados/recorrencias', $this->dados(['valor' => null]))->assertUnprocessable()->assertJsonValidationErrors('valor');
        $this->postJson('/dados/recorrencias', $this->dados(['tipoValor' => 'integracao', 'integracao' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('integracao');
        $this->postJson('/dados/recorrencias', $this->dados(['tipoValor' => 'integracao', 'integracao' => 'google_drive']))
            ->assertUnprocessable()->assertJsonValidationErrors('integracao');
        $this->postJson('/dados/recorrencias', $this->dados(['diaVencimento' => 32]))->assertUnprocessable()->assertJsonValidationErrors('diaVencimento');
        $this->postJson('/dados/recorrencias', $this->dados(['inicio' => '2026-13']))->assertUnprocessable()->assertJsonValidationErrors('inicio');
        $this->postJson('/dados/recorrencias', $this->dados(['fim' => '2026-11']))
            ->assertUnprocessable()->assertJsonValidationErrors(['fim' => 'O último mês não pode ser antes do primeiro.']);
        $this->postJson('/dados/recorrencias', $this->dados(['categoriaId' => $inativa->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('categoriaId');
        $this->assertSame(0, Recorrencia::count());
    }

    public function test_edita_sem_mexer_nas_despesas_ja_geradas_e_mantem_cadastro_desativado(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $categoria = Categoria::factory()->create();
        $recorrencia = Recorrencia::factory()->create(['categoria_id' => $categoria->id, 'valor_centavos' => 10000, 'inicio' => '2026-12-01']);
        $recorrencia->gerarDespesas();
        $categoria->update(['ativo' => false]);

        $this->postJson("/dados/recorrencias/{$recorrencia->id}", $this->dados([
            'categoriaId' => $categoria->id, 'valor' => 20000, 'ativa' => false,
        ]))->assertOk()->assertJsonPath('geradas', 0)->assertJsonPath('recorrencia.ativa', false);

        $recorrencia->refresh();
        $this->assertSame(20000, $recorrencia->valor_centavos);
        $this->assertFalse($recorrencia->ativa);
        $this->assertSame([10000, 10000], $recorrencia->despesas()->pluck('valor_centavos')->all());
    }

    public function test_consulta_nao_cria_nem_edita(): void
    {
        $recorrencia = Recorrencia::factory()->create();
        $this->actingAs(User::factory()->consulta()->create());

        $this->postJson('/dados/recorrencias', $this->dados())->assertForbidden();
        $this->postJson("/dados/recorrencias/{$recorrencia->id}", $this->dados())->assertForbidden();
    }
}
