<?php

namespace Tests\Feature\Painel;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Pagamento;
use App\Models\User;
use App\Painel\Desempenho;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class DesempenhoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-20 10:00:00');
    }

    private function desempenho(?int $centro = null): Desempenho
    {
        return new Desempenho(CarbonImmutable::parse('2026-12-01'), $centro);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function despesa(array $dados = []): Despesa
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 10_000, 'vencimento' => '2026-12-10', 'competencia' => '2026-12-01']);
        $despesa->forceFill($dados)->saveQuietly();

        return $despesa->fresh();
    }

    private function aprovada(string $pedida, string $aprovada, bool $automatica = false, array $dados = []): Despesa
    {
        return $this->despesa([
            'aprovacao' => SituacaoAprovacao::Aprovada,
            'aprovacao_pedida_em' => $pedida,
            'aprovacao_em' => $aprovada,
            'aprovacao_automatica' => $automatica,
            ...$dados,
        ]);
    }

    private function pagar(Despesa $despesa, string $data, int $valor, bool $estornado = false): void
    {
        $despesa->forceFill(['situacao' => SituacaoDespesa::Paga])->saveQuietly();
        Pagamento::factory()->create(['despesa_id' => $despesa->id, 'pago_em' => $data, 'valor_centavos' => $valor, 'estornado_em' => $estornado ? now() : null]);
    }

    public function test_tempo_ate_aprovar_e_aprovacao_automatica(): void
    {
        $this->aprovada('2026-12-01 08:00', '2026-12-01 10:00');          // 2 h
        $this->aprovada('2026-12-02 08:00', '2026-12-03 08:00');          // 24 h
        $this->aprovada('2026-12-04 08:00', '2026-12-04 14:00');          // 6 h
        $this->aprovada('2026-12-05 08:00', '2026-12-05 08:00', true);    // automática: fora da mediana
        $this->aprovada('2026-11-20 08:00', '2026-11-28 08:00');          // decidida em novembro
        $this->despesa(['aprovacao' => SituacaoAprovacao::Pendente, 'aprovacao_pedida_em' => '2026-12-18 09:00']);  // parada
        $this->despesa(['aprovacao' => SituacaoAprovacao::Pendente, 'aprovacao_pedida_em' => '2026-12-20 08:00']);  // recente

        $this->assertSame(['aprovadas' => 4, 'automaticas' => 1, 'medianaHoras' => 6.0, 'paradas' => 1], $this->desempenho()->aprovacao());
    }

    public function test_pagamento_no_prazo_e_acrescimos(): void
    {
        $this->pagar($this->despesa(), '2026-12-10', 10_000);                          // no dia: no prazo
        $this->pagar($this->despesa(), '2026-12-15', 10_350);                          // atrasado, R$ 3,50 a mais
        $this->pagar($this->despesa(), '2026-12-12', 9_000);                           // atrasado, pago a menos: sem acréscimo
        $this->pagar($this->despesa(), '2026-12-16', 99_999, estornado: true);         // estornado: fora
        $this->pagar($this->despesa(['vencimento' => '2026-10-01']), '2026-11-05', 10_200);  // novembro

        $this->assertSame(['pagos' => 3, 'noPrazo' => 1, 'atrasados' => 2, 'acrescimos' => 350], $this->desempenho()->pagamentos());

        $porMes = $this->desempenho()->acrescimosPorMes();
        $this->assertCount(12, $porMes);
        $this->assertSame('2026-01', array_key_first($porMes));
        $this->assertSame(350, $porMes['2026-12']);
        $this->assertSame(200, $porMes['2026-11']);
    }

    public function test_faturas_sem_conferencia_e_despesas_pelo_sistema(): void
    {
        $usuario = User::factory()->financeiro()->create();
        $despesa = $this->despesa();
        FaturaRecebida::factory()->create()->forceFill(['situacao' => SituacaoFatura::Lancada, 'resolvida_em' => '2026-12-05 10:00', 'despesa_id' => $despesa->id])->saveQuietly();
        FaturaRecebida::factory()->create()->forceFill(['situacao' => SituacaoFatura::Lancada, 'resolvida_em' => '2026-12-06 10:00', 'resolvida_por' => $usuario->id])->saveQuietly();
        FaturaRecebida::factory()->create()->forceFill(['situacao' => SituacaoFatura::Lancada, 'resolvida_em' => '2026-11-06 10:00'])->saveQuietly();
        FaturaRecebida::factory()->paraConferir()->create();

        $this->assertSame(['lancadas' => 2, 'semConferencia' => 1], $this->desempenho()->faturas());

        // A despesa acima e esta foram criadas sem ninguém logado; a de baixo, por uma pessoa.
        $this->despesa();
        $this->despesa(['criado_por' => $usuario->id]);
        $this->despesa(['situacao' => SituacaoDespesa::Cancelada]);
        $this->despesa(['competencia' => '2026-11-01']);

        $this->assertSame(['despesas' => 3, 'peloSistema' => 2], $this->desempenho()->lancamentos());
    }

    public function test_recorte_por_centro_de_custo(): void
    {
        $centro = CentroCusto::factory()->create();
        $this->pagar($this->despesa(['centro_custo_id' => $centro->id]), '2026-12-11', 10_100);
        $this->pagar($this->despesa(), '2026-12-11', 10_900);
        $this->aprovada('2026-12-01 08:00', '2026-12-01 09:00', dados: ['centro_custo_id' => $centro->id]);
        $this->aprovada('2026-12-01 08:00', '2026-12-03 08:00');

        $this->assertSame(100, $this->desempenho($centro->id)->pagamentos()['acrescimos']);
        $this->assertSame(1.0, $this->desempenho($centro->id)->aprovacao()['medianaHoras']);
        $this->assertSame(1000, $this->desempenho()->pagamentos()['acrescimos']);
    }

    public function test_mediana(): void
    {
        $this->assertNull(Desempenho::mediana([]));
        $this->assertSame(3.0, Desempenho::mediana([3.0]));
        $this->assertSame(2.5, Desempenho::mediana([1.0, 2.0, 3.0, 4.0]));
    }

    public function test_painel_manda_o_desempenho_e_o_link_da_fila_so_para_quem_aprova(): void
    {
        $this->despesa(['aprovacao' => SituacaoAprovacao::Pendente, 'aprovacao_pedida_em' => '2026-12-15 09:00']);

        $this->actingAs(User::factory()->administrador()->create());
        $this->getJson('/dados/painel?mes=2026-12')
            ->assertOk()
            ->assertJsonPath('desempenho.aprovacao.paradas', 1)
            ->assertJsonPath('desempenho.aprovacao.horasParada', 24)
            ->assertJsonPath('desempenho.links.aprovacoes', route('aprovacoes'))
            ->assertJsonPath('desempenho.faturas.lancadas', 0)
            ->assertJsonCount(12, 'desempenho.acrescimosPorMes');

        $this->actingAs(User::factory()->consulta()->create());
        $this->getJson('/dados/painel?mes=2026-12')
            ->assertOk()
            ->assertJsonPath('desempenho.aprovacao.paradas', 1)
            ->assertJsonPath('desempenho.links.aprovacoes', null);
    }
}
