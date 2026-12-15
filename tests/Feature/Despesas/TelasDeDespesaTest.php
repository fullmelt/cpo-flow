<?php

namespace Tests\Feature\Despesas;

use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * O que a tela de despesas faz pelas rotas /dados/despesas e ainda não está em
 * Tests\Feature\Telas\DespesaPelaTelaTest e ListaDeDespesasTest.
 */
class TelasDeDespesaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_edicao_registra_na_trilha_so_o_que_mudou(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 123456]);

        $this->postJson("/dados/despesas/{$despesa->id}", [
            'descricao' => $despesa->descricao,
            'fornecedorId' => $despesa->fornecedor_id,
            'categoriaId' => $despesa->categoria_id,
            'centroCustoId' => $despesa->centro_custo_id,
            'numeroDocumento' => $despesa->numero_documento,
            'valor' => 150000,
            'vencimento' => $despesa->vencimento->toDateString(),
            'competencia' => $despesa->competencia?->format('Y-m'),
            'observacoes' => $despesa->observacoes,
            'anexosMantidos' => [],
        ])->assertOk()->assertJsonPath('valor', 150000);

        $this->assertSame(150000, $despesa->fresh()->valor_centavos);

        // A trilha registra só o que mudou: a lista de anexos vazia não vira "Anexos: — → []".
        $alteracao = Activity::query()->where('subject_id', $despesa->id)->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(['valor_centavos'], array_keys($alteracao->attribute_changes['attributes'] ?? $alteracao->properties['attributes']));
    }

    public function test_despesa_paga_nao_se_edita_nem_cancela_e_pode_ser_estornada(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);

        $this->getJson("/dados/despesas/{$despesa->id}")
            ->assertOk()
            ->assertJsonPath('despesa.pode.editar', false)
            ->assertJsonPath('despesa.pode.pagar', false)
            ->assertJsonPath('despesa.pode.cancelar', false)
            ->assertJsonPath('despesa.pode.estornar', true);
        $this->postJson("/dados/despesas/{$despesa->id}", [
            'descricao' => 'Outra', 'categoriaId' => $despesa->categoria_id, 'vencimento' => $despesa->vencimento->toDateString(),
        ])->assertForbidden();
        $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => 'Engano'])->assertForbidden();

        $this->postJson("/dados/despesas/{$despesa->id}/estorno", ['motivo' => 'Pago na conta errada'])->assertOk();

        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);
        $this->assertSame('Pago na conta errada', $despesa->pagamentos()->first()->motivo_estorno);
    }

    public function test_cancela_com_motivo(): void
    {
        $despesa = Despesa::factory()->create();

        $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['motivo' => 'Informe o motivo.']);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);

        $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => 'Lançada em duplicidade'])->assertOk();

        $despesa->refresh();
        $this->assertSame(SituacaoDespesa::Cancelada, $despesa->situacao);
        $this->assertSame('Lançada em duplicidade', $despesa->motivo_cancelamento);
    }
}
