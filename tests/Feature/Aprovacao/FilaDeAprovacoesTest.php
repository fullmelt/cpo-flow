<?php

namespace Tests\Feature\Aprovacao;

use App\Aprovacao\FilaDeAprovacoes;
use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class FilaDeAprovacoesTest extends TestCase
{
    private User $financeiro;

    private User $aprovador;

    private Fornecedor $fornecedor;

    private int $proximoValor = 10_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financeiro = User::factory()->financeiro()->create(['name' => 'Bruno']);
        $this->aprovador = User::factory()->aprovador()->create();
        // Uma despesa antiga do fornecedor, de antes da aprovação: sem ela, toda despesa teria o alerta de fornecedor novo.
        $this->fornecedor = Fornecedor::factory()->create();
        Despesa::factory()->create(['fornecedor_id' => $this->fornecedor->id, 'valor_centavos' => 999, 'vencimento' => '2026-06-01', 'competencia' => '2026-06-01']);
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 0))->salvar();
    }

    /**
     * Despesa aguardando aprovação; cada uma com um valor, para nenhuma parecer repetida.
     *
     * @param  array<string, mixed>  $dados
     */
    private function pendente(array $dados = [], ?User $quem = null): Despesa
    {
        $this->actingAs($quem ?? $this->financeiro);
        $this->proximoValor += 1_000;

        return Despesa::factory()->create([
            'fornecedor_id' => $this->fornecedor->id,
            'valor_centavos' => $this->proximoValor,
            'vencimento' => '2026-12-20',
            'competencia' => '2026-12-01',
            ...$dados,
        ])->fresh();
    }

    public function test_ordena_por_risco_e_vencimento_e_as_proprias_vao_para_o_fim(): void
    {
        $semAlerta = $this->pendente(['descricao' => 'Sem alerta', 'vencimento' => '2026-12-10']);
        $semAlertaDepois = $this->pendente(['descricao' => 'Sem alerta depois', 'vencimento' => '2026-12-28']);
        $repetida = $this->pendente(['descricao' => 'Repetida', 'vencimento' => '2026-12-27']);
        // A outra, já aprovada, sai da fila mas continua contando para o alerta.
        $this->pendente(['valor_centavos' => $repetida->valor_centavos, 'vencimento' => '2026-12-26']);
        $this->actingAs($this->aprovador);
        Despesa::where('valor_centavos', $repetida->valor_centavos)->where('id', '!=', $repetida->id)->first()->aprovar();
        $nova = $this->pendente(['descricao' => 'Fornecedor novo', 'fornecedor_id' => Fornecedor::factory()]);
        $minha = $this->pendente(['descricao' => 'Minha', 'vencimento' => '2026-12-01'], $this->aprovador);

        $this->assertSame(SituacaoAprovacao::Pendente, $semAlerta->aprovacao);

        $resposta = $this->actingAs($this->aprovador)->getJson('/dados/aprovacoes')->assertOk();

        $this->assertSame(
            ['Repetida', 'Fornecedor novo', 'Sem alerta', 'Sem alerta depois', 'Minha'],
            array_column($resposta->json('despesas'), 'descricao'),
        );
        $this->assertSame(['alto', 'atencao', 'ok', 'ok', 'ok'], array_column($resposta->json('despesas'), 'risco'));
        $this->assertSame([true, true, true, true, false], array_column(array_column($resposta->json('despesas'), 'pode'), 'aprovar'));
        $this->assertSame('Bruno', $resposta->json('despesas.0.lancadaPor'));
        $this->assertTrue($resposta->json('despesas.4.lancadaPorMim'));
        $this->assertNotNull($resposta->json('despesas.0.aguardandoDesde'));
        $this->assertSame(['total' => 5, 'valor' => 11_000 + 12_000 + 13_000 + 15_000 + 16_000, 'paraMim' => 4, 'conferir' => 1, 'atencao' => 1, 'semAlerta' => 2], $resposta->json('resumo'));
        $this->assertNotContains($nova->id, [$semAlerta->id, $semAlertaDepois->id, $minha->id]);
    }

    public function test_nao_mostra_aprovadas_recusadas_nem_canceladas(): void
    {
        $this->pendente(['descricao' => 'Espera']);
        $this->pendente(['descricao' => 'Cancelada'])->cancelar('Não precisa');
        $aprovada = $this->pendente(['descricao' => 'Aprovada']);
        $this->actingAs($this->aprovador);
        $aprovada->aprovar();

        $this->getJson('/dados/aprovacoes')->assertOk()->assertJsonPath('despesas.*.descricao', ['Espera']);
    }

    public function test_aprova_em_lote_e_deixa_de_fora_o_que_nao_pode(): void
    {
        $uma = $this->pendente();
        $outra = $this->pendente();
        $minha = $this->pendente([], $this->aprovador);
        $jaDecidida = $this->pendente();
        $this->actingAs($this->aprovador);
        $jaDecidida->recusar('Falta a nota');

        $this->postJson('/dados/aprovacoes/lote', ['despesas' => [$uma->id, $outra->id, $minha->id, $jaDecidida->id]])
            ->assertOk()
            ->assertJsonPath('aprovadas', 2)
            ->assertJsonPath('puladas.0.id', $minha->id)
            ->assertJsonPath('puladas.0.motivo', 'Você lançou esta despesa: outra pessoa aprova.')
            ->assertJsonPath('puladas.1.motivo', 'Não está mais aguardando aprovação.');

        $this->assertSame(SituacaoAprovacao::Aprovada, $uma->fresh()->aprovacao);
        $this->assertSame($this->aprovador->id, $outra->fresh()->aprovacao_por);
        $this->assertSame(SituacaoAprovacao::Pendente, $minha->fresh()->aprovacao);
        $this->assertSame(SituacaoAprovacao::Recusada, $jaDecidida->fresh()->aprovacao);
        $this->assertSame(1, Activity::where('subject_id', $uma->id)->where('causer_id', $this->aprovador->id)->count());
    }

    public function test_lote_valida_a_lista(): void
    {
        $this->actingAs($this->aprovador);
        $this->postJson('/dados/aprovacoes/lote', ['despesas' => []])->assertJsonValidationErrors(['despesas' => 'Escolha ao menos uma despesa.']);
        $this->postJson('/dados/aprovacoes/lote', ['despesas' => range(1, FilaDeAprovacoes::LOTE_MAXIMO + 1)])->assertJsonValidationErrors('despesas');
    }

    public function test_menu_mostra_quantas_esperam_a_pessoa(): void
    {
        $this->pendente();
        $this->pendente();
        $this->pendente([], $this->aprovador);

        $this->assertSame(2, FilaDeAprovacoes::quantasPara($this->aprovador));
        $this->assertSame(0, FilaDeAprovacoes::quantasPara($this->financeiro));
        $this->actingAs($this->aprovador)->get('/aprovacoes')->assertOk()->assertSee('esperando a sua aprovação', false);
    }
}
