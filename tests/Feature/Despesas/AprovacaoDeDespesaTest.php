<?php

namespace Tests\Feature\Despesas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Despesas\Pages\EditDespesa;
use App\Filament\Resources\Despesas\Pages\ListDespesas;
use App\Filament\Resources\Despesas\Pages\ViewDespesa;
use App\Models\Despesa;
use App\Models\Recorrencia;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AprovacaoDeDespesaTest extends TestCase
{
    private User $financeiro;

    private User $aprovador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financeiro = User::factory()->financeiro()->create();
        $this->aprovador = User::factory()->aprovador()->create();
    }

    private function exigirAPartirDe(int $centavos, bool $incluirRecorrencias = false): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: $centavos, incluirRecorrencias: $incluirRecorrencias))->salvar();
    }

    private function lancar(int $centavos): Despesa
    {
        $this->actingAs($this->financeiro);

        return Despesa::factory()->create(['valor_centavos' => $centavos]);
    }

    private function pagar(Despesa $despesa): void
    {
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => $despesa->valor_centavos]);
    }

    public function test_sem_regra_ligada_nada_precisa_de_aprovacao(): void
    {
        $despesa = $this->lancar(10_000_000);

        $this->assertNull($despesa->aprovacao);

        $this->pagar($despesa);
        $this->assertSame(SituacaoDespesa::Paga, $despesa->situacao);
    }

    public function test_despesa_a_partir_do_valor_minimo_espera_aprovacao_e_nao_pode_ser_paga(): void
    {
        $this->exigirAPartirDe(100_000);

        $pequena = $this->lancar(99_999);
        $grande = $this->lancar(100_000);

        $this->assertNull($pequena->aprovacao);
        $this->assertSame(SituacaoAprovacao::Pendente, $grande->aprovacao);
        $this->assertFalse($this->financeiro->can('registrarPagamento', $grande));

        $this->expectException(OperacaoInvalida::class);
        $this->expectExceptionMessage('precisa ser aprovada antes do pagamento');
        $this->pagar($grande);
    }

    public function test_aprovador_aprova_e_libera_o_pagamento(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(250_000);

        $this->actingAs($this->aprovador);
        $despesa->aprovar();

        $this->assertSame(SituacaoAprovacao::Aprovada, $despesa->aprovacao);
        $this->assertSame($this->aprovador->id, $despesa->aprovacao_por);
        $this->assertNotNull($despesa->aprovacao_em);

        $this->actingAs($this->financeiro);
        $this->assertTrue($this->financeiro->can('registrarPagamento', $despesa));
        $this->pagar($despesa);
        $this->assertSame(SituacaoDespesa::Paga, $despesa->fresh()->situacao);

        $atividade = Activity::query()
            ->where('subject_type', Despesa::class)
            ->where('subject_id', $despesa->id)
            ->where('causer_id', $this->aprovador->id)
            ->sole();
        $this->assertSame('pendente', $atividade->properties['old']['aprovacao']);
        $this->assertSame('aprovada', $atividade->properties['attributes']['aprovacao']);
    }

    public function test_quem_lancou_nao_aprova_nem_recusa_mesmo_com_a_permissao(): void
    {
        $this->exigirAPartirDe(0);
        $administrador = User::factory()->administrador()->create();
        $this->actingAs($administrador);
        $despesa = Despesa::factory()->create(['valor_centavos' => 5_000]);

        $this->assertFalse($administrador->can('aprovar', $despesa));
        $this->assertFalse($administrador->can('recusar', $despesa));

        try {
            $despesa->aprovar();
            $this->fail('Quem lançou aprovou a própria despesa.');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('Quem lançou', $erro->getMessage());
        }

        $this->assertSame(SituacaoAprovacao::Pendente, $despesa->fresh()->aprovacao);
        $this->assertTrue($this->aprovador->can('aprovar', $despesa));
    }

    public function test_quem_nao_tem_a_permissao_nao_aprova(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(5_000);
        $outroFinanceiro = User::factory()->financeiro()->create();

        $this->assertFalse($outroFinanceiro->can('aprovar', $despesa));
        $this->assertFalse(User::factory()->consulta()->create()->can('aprovar', $despesa));
    }

    public function test_despesa_lancada_pelo_sistema_pode_ser_aprovada_por_qualquer_aprovador(): void
    {
        $this->exigirAPartirDe(0);
        auth()->logout();
        $despesa = Despesa::factory()->create(['valor_centavos' => 5_000]);

        $this->assertNull($despesa->criado_por);
        $this->assertTrue($this->aprovador->can('aprovar', $despesa));
    }

    public function test_recusa_exige_motivo_bloqueia_pagamento_e_edicao_devolve_para_aprovacao(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(80_000);
        $this->actingAs($this->aprovador);

        try {
            $despesa->recusar(' ');
            $this->fail('Recusou sem motivo.');
        } catch (OperacaoInvalida) {
        }

        $despesa->recusar('Fornecedor errado');
        $this->assertSame(SituacaoAprovacao::Recusada, $despesa->aprovacao);
        $this->assertSame('Fornecedor errado', $despesa->motivo_recusa);
        $this->assertFalse($this->financeiro->can('registrarPagamento', $despesa));

        $this->actingAs($this->financeiro);

        try {
            $this->pagar($despesa);
            $this->fail('Pagou despesa recusada.');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('recusada', $erro->getMessage());
        }

        $despesa->update(['descricao' => 'Corrigida']);

        $this->assertSame(SituacaoAprovacao::Pendente, $despesa->aprovacao);
        $this->assertNull($despesa->motivo_recusa);
        $this->assertNull($despesa->aprovacao_por);
    }

    public function test_mudar_valor_de_despesa_aprovada_pede_nova_aprovacao_mas_observacao_nao(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(80_000);
        $this->actingAs($this->aprovador);
        $despesa->aprovar();

        $this->actingAs($this->financeiro);
        $despesa->update(['observacoes' => 'Boleto chegou por e-mail']);
        $this->assertSame(SituacaoAprovacao::Aprovada, $despesa->aprovacao);

        $despesa->update(['valor_centavos' => 90_000]);
        $this->assertSame(SituacaoAprovacao::Pendente, $despesa->aprovacao);
    }

    public function test_recorrencias_ficam_de_fora_a_nao_ser_que_a_regra_as_inclua(): void
    {
        $this->exigirAPartirDe(0);
        $recorrencia = Recorrencia::factory()->create(['valor_centavos' => 300_000]);
        $recorrencia->gerarDespesas();

        $this->assertTrue($recorrencia->despesas()->get()->every(fn (Despesa $d) => $d->aprovacao === null));

        $this->exigirAPartirDe(0, incluirRecorrencias: true);
        $outra = Recorrencia::factory()->create(['valor_centavos' => 300_000]);
        $outra->gerarDespesas();

        $this->assertTrue($outra->despesas()->get()->every(fn (Despesa $d) => $d->aprovacao === SituacaoAprovacao::Pendente));
    }

    public function test_desligar_ou_subir_o_valor_minimo_libera_quem_esperava(): void
    {
        $this->exigirAPartirDe(10_000);
        $media = $this->lancar(50_000);
        $grande = $this->lancar(500_000);

        $liberadas = (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 100_000))->salvar();

        $this->assertSame(1, $liberadas);
        $this->assertNull($media->fresh()->aprovacao);
        $this->assertSame(SituacaoAprovacao::Pendente, $grande->fresh()->aprovacao);

        (new RegrasDeAprovacao(exigir: false))->salvar();
        $this->assertNull($grande->fresh()->aprovacao);
    }

    public function test_tela_aprovador_aprova_e_recusa_pela_pagina_da_despesa(): void
    {
        $this->exigirAPartirDe(0);
        $aprovar = $this->lancar(10_000);
        $recusar = $this->lancar(20_000);
        $this->actingAs($this->aprovador);

        Livewire::test(ViewDespesa::class, ['record' => $aprovar->getRouteKey()])
            ->assertActionVisible('aprovar')
            ->assertActionHidden('registrarPagamento')
            ->callAction('aprovar')
            ->assertHasNoActionErrors();

        Livewire::test(ViewDespesa::class, ['record' => $recusar->getRouteKey()])
            ->callAction('recusar', data: ['motivo' => ''])
            ->assertHasActionErrors(['motivo' => 'required']);

        Livewire::test(ViewDespesa::class, ['record' => $recusar->getRouteKey()])
            ->callAction('recusar', data: ['motivo' => 'Sem contrato'])
            ->assertHasNoActionErrors();

        $this->assertSame(SituacaoAprovacao::Aprovada, $aprovar->fresh()->aprovacao);
        $this->assertSame('Sem contrato', $recusar->fresh()->motivo_recusa);
    }

    public function test_tela_quem_lancou_ve_a_espera_mas_nao_ve_aprovar_nem_pagar(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(10_000);

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertSee('Aguardando aprovação')
            ->assertActionHidden('aprovar')
            ->assertActionHidden('recusar')
            ->assertActionHidden('registrarPagamento');
    }

    public function test_tela_edicao_de_recusada_mostra_o_motivo(): void
    {
        $this->exigirAPartirDe(0);
        $despesa = $this->lancar(10_000);
        $this->actingAs($this->aprovador);
        $despesa->recusar('Valor acima do contrato');
        $this->actingAs($this->financeiro);

        Livewire::test(EditDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertSee('Despesa recusada')
            ->assertSee('Valor acima do contrato');
    }

    public function test_aba_para_aprovar_lista_so_as_pendentes_em_aberto(): void
    {
        $this->exigirAPartirDe(50_000);
        $pendente = $this->lancar(60_000);
        $livre = $this->lancar(1_000);
        $cancelada = $this->lancar(70_000);
        $cancelada->cancelar('Duplicada');
        $this->actingAs($this->aprovador);

        Livewire::test(ListDespesas::class)
            ->set('activeTab', 'para_aprovar')
            ->assertCanSeeTableRecords([$pendente])
            ->assertCanNotSeeTableRecords([$livre, $cancelada])
            ->callTableAction('aprovar', $pendente)
            ->assertHasNoTableActionErrors();

        $this->assertSame(SituacaoAprovacao::Aprovada, $pendente->fresh()->aprovacao);
    }

    public function test_aba_para_aprovar_some_quando_a_regra_esta_desligada_e_ninguem_espera(): void
    {
        $this->actingAs($this->financeiro);

        Livewire::test(ListDespesas::class)
            ->assertDontSee('Para aprovar');
    }
}
