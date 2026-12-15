<?php

namespace Tests\Feature\Painel;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Pagamento;
use App\Models\User;
use App\Painel\Resumo;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class PainelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
    }

    private function despesa(int $centavos, string $vencimento, array $atributos = []): Despesa
    {
        return Despesa::factory()->create($atributos + ['valor_centavos' => $centavos, 'vencimento' => $vencimento, 'competencia' => $vencimento]);
    }

    private function pagar(Despesa $despesa, int $centavos, string $data, bool $estornado = false): void
    {
        $despesa->forceFill(['situacao' => SituacaoDespesa::Paga])->save();
        Pagamento::factory()->create([
            'despesa_id' => $despesa->id,
            'pago_em' => $data,
            'valor_centavos' => $centavos,
            'estornado_em' => $estornado ? now() : null,
        ]);
    }

    public function test_situacao_do_dia(): void
    {
        $this->despesa(10000, '2026-12-01');                      // atrasada
        $this->despesa(20000, '2026-12-08');                      // vence hoje
        $this->despesa(30000, '2026-12-15');                      // vence em 7 dias
        $this->despesa(40000, '2026-12-16');                      // depois da janela
        Despesa::factory()->semValor()->create(['vencimento' => '2026-12-10']);
        $this->despesa(99900, '2026-12-09', ['situacao' => SituacaoDespesa::Cancelada]);
        FaturaRecebida::factory()->paraConferir()->create();
        FaturaRecebida::factory()->create(['situacao' => SituacaoFatura::Falha]);
        FaturaRecebida::factory()->create(['situacao' => SituacaoFatura::Lancada]);

        $resumo = new Resumo;

        $this->assertSame(['quantidade' => 4, 'total' => 100000], $resumo->aPagar());
        $this->assertSame(['quantidade' => 1, 'total' => 10000], $resumo->atrasadas());
        $this->assertSame(['quantidade' => 2, 'total' => 50000], $resumo->vencendo());
        $this->assertSame(1, $resumo->aguardandoValor());
        $this->assertSame(2, $resumo->faturasParaConferir());
    }

    public function test_gasto_da_competencia_e_pago_no_mes(): void
    {
        $paga = $this->despesa(15000, '2026-12-05');
        $this->pagar($paga, 15500, '2026-12-05');                 // juros: vale o valor pago
        $this->pagar($this->despesa(7000, '2026-11-20'), 7000, '2026-12-02', estornado: true);
        $this->pagar($this->despesa(5000, '2026-11-25'), 5000, '2026-11-30');
        $this->despesa(25000, '2026-12-20');
        $this->despesa(80000, '2026-12-20', ['situacao' => SituacaoDespesa::Cancelada]);
        Despesa::factory()->semValor()->create(['vencimento' => '2026-12-28', 'competencia' => '2026-12-28']);

        $resumo = new Resumo;

        $this->assertSame(['total' => 40000, 'sem_valor' => 1], $resumo->gastoNaCompetencia());
        $this->assertSame(['total' => 12000, 'sem_valor' => 0], $resumo->gastoNaCompetencia(CarbonImmutable::parse('2026-11-01')));
        $this->assertSame(15500, $resumo->pagoNoMes());

        $serie = $resumo->gastoPorMes();
        $this->assertCount(12, $serie);
        $this->assertSame('2026-01', array_key_first($serie));
        $this->assertSame(['2026-11' => 12000, '2026-12' => 40000], array_slice($serie, -2, 2, true));
        $this->assertSame(0, $serie['2026-06']);
    }

    public function test_categorias_somam_na_de_cima_e_as_menores_viram_outras(): void
    {
        $telefonia = Categoria::factory()->create(['nome' => 'Telefonia']);
        $linhas = Categoria::factory()->create(['nome' => 'Linhas', 'categoria_pai_id' => $telefonia->id]);
        $moveis = Categoria::factory()->create(['nome' => 'Móveis', 'categoria_pai_id' => $linhas->id]);
        $this->despesa(10000, '2026-12-10', ['categoria_id' => $telefonia->id]);
        $this->despesa(4000, '2026-12-10', ['categoria_id' => $linhas->id]);
        $this->despesa(1000, '2026-12-10', ['categoria_id' => $moveis->id]);

        for ($i = 1; $i <= 8; $i++) {
            $this->despesa($i * 100, '2026-12-10', ['categoria_id' => Categoria::factory()->create(['nome' => "Categoria {$i}"])->id]);
        }

        $porCategoria = (new Resumo)->porCategoria();

        $this->assertCount(Resumo::MAXIMO_DE_BARRAS, $porCategoria);
        $this->assertSame(15000, $porCategoria['Telefonia']);
        $this->assertSame('Telefonia', array_key_first($porCategoria));
        $this->assertSame(300, $porCategoria['Outras categorias']);  // categorias 1 e 2
        $this->assertSame('Outras categorias', array_key_last($porCategoria));
    }

    public function test_filtro_de_centro_de_custo_vale_para_tudo(): void
    {
        $sede = CentroCusto::factory()->create(['nome' => 'Sede']);
        $this->despesa(10000, '2026-12-10', ['centro_custo_id' => $sede->id]);
        $this->despesa(4000, '2026-12-10');

        $this->assertSame(['Sede' => 10000, 'Sem centro de custo' => 4000], (new Resumo)->porCentroDeCusto());

        $soSede = Resumo::dosFiltros(['mes' => '2026-12', 'centro_custo_id' => (string) $sede->id]);
        $this->assertSame(10000, $soSede->gastoNaCompetencia()['total']);
        $this->assertSame(['quantidade' => 1, 'total' => 10000], $soSede->aPagar());
    }

    public function test_filtro_invalido_cai_no_mes_atual(): void
    {
        $this->assertSame('2026-12-01', Resumo::dosFiltros(['mes' => '2026-13', 'centro_custo_id' => 'x'])->mes->toDateString());
        $this->assertNull(Resumo::dosFiltros(null)->centroCustoId);
        $this->assertSame('2025-02-01', Resumo::dosFiltros(['mes' => '2025-02'])->mes->toDateString());
        $this->assertSame('janeiro de 2027', Resumo::opcoesDeMes()['2027-01']);
        $this->assertCount(24, Resumo::opcoesDeMes());
    }

    public function test_comparacao_com_o_mes_anterior(): void
    {
        $this->assertSame('Sem gasto no mês anterior para comparar', Resumo::comparacao(100, 0));
        $this->assertSame('12% a mais que o mês anterior', Resumo::comparacao(112, 100));
        $this->assertSame('50% a menos que o mês anterior', Resumo::comparacao(50, 100));
        $this->assertSame('Igual ao mês anterior', Resumo::comparacao(100, 100));
    }

    public function test_tela_mostra_indicadores_graficos_e_vencimentos(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $atrasada = $this->despesa(123456, '2026-12-01', ['descricao' => 'Aluguel da sede']);
        $distante = $this->despesa(5000, '2027-02-10');

        $this->get('/painel')->assertOk()->assertSee('Mês de competência');
        // O painel antigo saiu; /antigo leva ao primeiro item do menu (contas do mês).
        $this->get('/antigo')->assertRedirect(route('inicio'));

        $resposta = $this->getJson('/dados/painel?mes=2026-12')->assertOk();
        $resposta->assertJsonPath('mes', '2026-12')
            ->assertJsonPath('nomeDoMes', 'dezembro de 2026')
            ->assertJsonPath('indicadores.atrasadas', ['quantidade' => 1, 'total' => 123456])
            ->assertJsonPath('indicadores.gasto.total', 123456)
            ->assertJsonPath('indicadores.gasto.comparacao', 'Sem gasto no mês anterior para comparar')
            ->assertJsonPath('indicadores.faturasParaConferir', 0)
            ->assertJsonPath('porCategoria.0', ['nome' => $atrasada->categoria->nome, 'total' => 123456])
            ->assertJsonCount(12, 'porMes')
            ->assertJsonPath('porMes.11.mes', '2026-12')
            ->assertJsonPath('porMes.11.total', 123456)
            ->assertJsonPath('vencimentos.total', 1)
            ->assertJsonPath('vencimentos.lista.0.id', $atrasada->id)
            ->assertJsonPath('vencimentos.lista.0.situacao', 'atrasada')
            ->assertJsonPath('vencimentos.lista.0.url', route('inicio', ['mes' => '2026-12']));
        $this->assertNotContains($distante->id, array_column($resposta->json('vencimentos.lista'), 'id'));
        $this->assertSame(route('despesas', ['aba' => 'atrasadas']), $resposta->json('links.atrasadas'));
        $this->assertCount(24, $resposta->json('meses'));

        $this->getJson('/dados/painel?mes=2026-11')
            ->assertJsonPath('porCategoria', [])
            ->assertJsonPath('porMes.11.total', 0);

        // Filtro que não vale cai no mês atual.
        $this->getJson('/dados/painel?mes=2026-13&centroCustoId=abc')
            ->assertJsonPath('mes', '2026-12')
            ->assertJsonPath('centroCustoId', null);
    }

    public function test_financeiro_ve_faturas_para_conferir_e_filtra_por_centro(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $centro = CentroCusto::factory()->create(['nome' => 'Operação']);
        $this->despesa(1000, '2026-12-10', ['centro_custo_id' => $centro->id]);
        $this->despesa(9000, '2026-12-11');
        FaturaRecebida::factory()->create(['situacao' => SituacaoFatura::ParaConferir]);

        $this->getJson('/dados/painel')
            ->assertJsonPath('indicadores.faturasParaConferir', 1)
            ->assertJsonPath('links.faturas', route('faturas'))
            ->assertJsonPath('indicadores.aPagar.total', 10000);

        $this->getJson("/dados/painel?centroCustoId={$centro->id}")
            ->assertJsonPath('centroCustoId', $centro->id)
            ->assertJsonPath('indicadores.aPagar.total', 1000)
            ->assertJsonPath('porCentroDeCusto', [['nome' => 'Operação', 'total' => 1000]])
            ->assertJsonPath('vencimentos.total', 1);
    }
}
