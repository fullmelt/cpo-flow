<?php

namespace Tests\Feature\Despesas;

use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use App\Models\User;
use Tests\TestCase;

class RegrasDaDespesaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_situacao_acompanha_o_valor(): void
    {
        $despesa = Despesa::factory()->semValor()->create();
        $this->assertSame(SituacaoDespesa::AguardandoValor, $despesa->situacao);

        $despesa->update(['valor_centavos' => 15000]);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
    }

    public function test_competencia_e_sempre_o_primeiro_dia_do_mes(): void
    {
        $despesa = Despesa::factory()->create(['vencimento' => '2026-12-20', 'competencia' => null]);

        $this->assertSame('2026-12-01', $despesa->competencia->toDateString());
    }

    public function test_atrasada_e_a_pagar_com_vencimento_passado(): void
    {
        $atrasada = Despesa::factory()->vencida()->create();
        Despesa::factory()->vencida()->semValor()->create();
        Despesa::factory()->create();

        $this->assertTrue($atrasada->estaAtrasada());
        $this->assertSame(['rotulo' => 'Atrasada', 'cor' => 'danger'], $atrasada->exibicaoSituacao());
        $this->assertSame([$atrasada->id], Despesa::query()->atrasadas()->pluck('id')->all());
    }

    public function test_pagar_estornar_e_pagar_de_novo(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 50000]);

        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 50000]);
        $this->assertSame(SituacaoDespesa::Paga, $despesa->situacao);

        $despesa->estornarPagamento('Pago em duplicidade');
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
        $this->assertNull($despesa->pagamentoValido()->first());

        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 49000]);

        $this->assertSame(2, $despesa->pagamentos()->count());
        $this->assertSame(49000, $despesa->pagamentoValido()->first()->valor_centavos);
    }

    public function test_nao_paga_duas_vezes(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);

        $this->expectException(OperacaoInvalida::class);
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);
    }

    public function test_nao_paga_sem_valor_nem_cancelada(): void
    {
        $semValor = Despesa::factory()->semValor()->create();
        $cancelada = Despesa::factory()->create();
        $cancelada->cancelar('Contrato encerrado');

        foreach ([$semValor, $cancelada] as $despesa) {
            try {
                $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);
                $this->fail('Deveria recusar o pagamento.');
            } catch (OperacaoInvalida) {
                $this->assertSame(0, $despesa->pagamentos()->count());
            }
        }
    }

    public function test_paga_nao_pode_ser_cancelada(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);

        $this->expectException(OperacaoInvalida::class);
        $despesa->cancelar('Engano');
    }

    public function test_cancelada_nao_volta_a_ficar_em_aberto_ao_editar(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->cancelar('Engano');

        $despesa->update(['valor_centavos' => 999]);

        $this->assertSame(SituacaoDespesa::Cancelada, $despesa->fresh()->situacao);
    }

    public function test_pagamento_e_estorno_ficam_na_trilha_com_quem_fez(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);
        $despesa->estornarPagamento('Teste');

        $pagamento = $despesa->pagamentos()->first();

        $this->assertSame(auth()->id(), $pagamento->registrado_por);
        $this->assertSame(auth()->id(), $pagamento->estornado_por);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => $pagamento->getMorphClass(),
            'subject_id' => $pagamento->id,
            'event' => 'updated',
            'causer_id' => auth()->id(),
        ]);
    }
}
