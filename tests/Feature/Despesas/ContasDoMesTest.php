<?php

namespace Tests\Feature\Despesas;

use App\Despesas\ContasDoMes;
use App\Filament\Resources\Despesas\Pages\ContasDoMesPage;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\TestCase;

class ContasDoMesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
        $this->actingAs(User::factory()->financeiro()->create());
    }

    private function despesa(string $descricao, string $vencimento, ?int $centavos, Categoria $categoria): Despesa
    {
        return Despesa::factory()->create([
            'descricao' => $descricao,
            'vencimento' => $vencimento,
            'competencia' => $vencimento,
            'valor_centavos' => $centavos,
            'categoria_id' => $categoria->id,
        ]);
    }

    public function test_soma_o_mes_pelo_vencimento_e_agrupa_pela_categoria_principal(): void
    {
        $ocupacao = Categoria::factory()->create(['nome' => 'Ocupação']);
        $aluguel = Categoria::factory()->create(['nome' => 'Aluguel', 'categoria_pai_id' => $ocupacao->id]);
        $software = Categoria::factory()->create(['nome' => 'Software']);

        $paga = $this->despesa('Aluguel da sede', '2026-12-05', 100_000, $aluguel);
        $paga->registrarPagamento(['pago_em' => '2026-12-06', 'valor_centavos' => 101_000]);
        $this->despesa('Condomínio', '2026-12-20', 5_000, $ocupacao);
        $this->despesa('Servidores', '2026-12-10', 20_000, $software);
        $this->despesa('CloudTalk', '2026-12-28', null, $software);
        $this->despesa('Cancelada', '2026-12-12', 9_000, $software)->cancelar('Lançada em dobro');
        $this->despesa('De novembro', '2026-11-30', 7_000, $software);
        $this->despesa('De janeiro', '2027-01-01', 8_000, $software);

        $contas = new ContasDoMes(CarbonImmutable::parse('2026-12-01'));

        $this->assertSame(4, $contas->quantidade());
        $this->assertSame(126_000, $contas->totalCentavos());
        $this->assertSame(101_000, $contas->pagoCentavos(), 'Vale o que foi pago, com juros.');
        $this->assertSame(25_000, $contas->pendenteCentavos());
        $this->assertSame(20_000, $contas->atrasadoCentavos());
        $this->assertSame(1, $contas->quantidadeAtrasadas());
        $this->assertSame(1, $contas->quantidadePagas());
        $this->assertSame(1, $contas->quantidadeAguardandoValor());
        $this->assertSame(25, $contas->percentualQuitado());
        $this->assertSame(['todas' => 4, 'pendentes' => 3, 'atrasadas' => 1, 'pagas' => 1], $contas->quantidadesPorFiltro());

        $grupos = $contas->grupos();
        $this->assertSame(['Ocupação', 'Software'], array_column($grupos, 'nome'));
        $this->assertSame(106_000, $grupos[0]['total']);
        $this->assertSame(101_000, $grupos[0]['pago']);
        $this->assertSame(5_000, $grupos[0]['pendente']);
        $this->assertSame(95, $grupos[0]['percentualPago']);
        // As da própria Ocupação ficam no card dela; a de Aluguel, no card de dentro.
        $this->assertSame(['Condomínio', 'Aluguel da sede'], array_column($grupos[0]['despesas'], 'descricao'));
        $this->assertSame(['Condomínio'], array_column($grupos[0]['diretas'], 'descricao'));
        $this->assertSame(['Aluguel'], array_column($grupos[0]['filhos'], 'nome'));
        $this->assertSame(101_000, $grupos[0]['filhos'][0]['total']);
        $this->assertSame(100, $grupos[0]['filhos'][0]['percentualPago']);
        $this->assertSame(20_000, $grupos[1]['atrasado']);

        $atrasadas = $contas->grupos(ContasDoMes::ATRASADAS);
        $this->assertSame(['Software'], array_column($atrasadas, 'nome'));
        $this->assertSame(['Servidores'], array_column($atrasadas[0]['despesas'], 'descricao'));
        $this->assertSame(['Ocupação'], array_column($contas->grupos(ContasDoMes::PAGAS), 'nome'));
    }

    public function test_subcategorias_de_qualquer_nivel_ficam_no_card_da_categoria_de_cima(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $hardware = Categoria::factory()->create(['nome' => 'Hardware', 'categoria_pai_id' => $setor->id]);

        $this->despesa('Servidores', '2026-12-08', 52_000, $nuvem);
        $this->despesa('CRM', '2026-12-20', 64_000, $software);
        $this->despesa('Notebook', '2026-12-10', 300_000, $hardware);
        $this->despesa('Consultoria', '2026-12-15', 10_000, $setor);

        $grupos = (new ContasDoMes(CarbonImmutable::parse('2026-12-01')))->grupos();

        $this->assertSame(['Setor de Tecnologia'], array_column($grupos, 'nome'));
        $this->assertSame(426_000, $grupos[0]['total']);
        $setor = $grupos[0];
        $this->assertSame(['Consultoria'], array_column($setor['diretas'], 'descricao'));
        $this->assertSame(['Hardware', 'Software'], array_column($setor['filhos'], 'nome'));
        $software = $setor['filhos'][1];
        $this->assertSame(116_000, $software['total']);
        $this->assertSame(['CRM'], array_column($software['diretas'], 'descricao'));
        $this->assertSame(['Nuvem'], array_column($software['filhos'], 'nome'));
        $this->assertSame(['Servidores'], array_column($software['filhos'][0]['despesas'], 'descricao'));
        $this->assertNotSame($software['cor'], $software['filhos'][0]['cor'], 'O card de dentro tem cor própria.');

        $this->actingAs(User::factory()->financeiro()->create());
        Livewire::withQueryParams(['mes' => '2026-12'])->test(ContasDoMesPage::class)
            ->assertSeeInOrder(['SETOR DE TECNOLOGIA', '4 contas', 'Consultoria', 'HARDWARE', 'Notebook', 'SOFTWARE', '2 contas', 'CRM', 'NUVEM', 'Servidores', 'Total de Nuvem', 'Total de Software', 'Total da categoria'])
            ->assertSee('class="cpo-grupo cpo-grupo-dentro"', escape: false);
    }

    public function test_card_sem_subcategorias_nao_tem_cards_dentro(): void
    {
        $software = Categoria::factory()->create(['nome' => 'Software']);
        $this->despesa('CRM', '2026-12-20', 64_000, $software);

        $this->actingAs(User::factory()->financeiro()->create());
        Livewire::withQueryParams(['mes' => '2026-12'])->test(ContasDoMesPage::class)
            ->assertSee('CRM')
            ->assertDontSee('class="cpo-grupo cpo-grupo-dentro"', escape: false);
    }

    public function test_avisa_das_atrasadas_de_meses_anteriores_sem_somar_no_mes(): void
    {
        $categoria = Categoria::factory()->create();
        $this->despesa('Esquecida em outubro', '2026-10-10', 3_000, $categoria);
        $this->despesa('Esquecida em novembro', '2026-11-10', 4_000, $categoria);
        $this->despesa('Paga em novembro', '2026-11-12', 5_000, $categoria)
            ->registrarPagamento(['pago_em' => '2026-11-12', 'valor_centavos' => 5_000]);

        $contas = new ContasDoMes(CarbonImmutable::parse('2026-12-01'));

        $this->assertSame(0, $contas->quantidade());
        $this->assertSame(['quantidade' => 2, 'centavos' => 7_000], $contas->atrasadasDeMesesAnteriores());
    }

    public function test_mes_da_tela_e_nomes(): void
    {
        $this->assertSame('Dezembro 2026', ContasDoMes::doTexto('')->nomeDoMes());
        $this->assertSame('Dezembro 2026', ContasDoMes::doTexto('2026-13')->nomeDoMes());
        $this->assertSame('Março 2027', ContasDoMes::doTexto('2027-03')->nomeDoMes());
    }

    public function test_situacao_e_tipo_de_cada_linha(): void
    {
        $categoria = Categoria::factory()->create();
        $atrasada = $this->despesa('Atrasada', '2026-12-01', 1_000, $categoria);
        $pendente = $this->despesa('Pendente', '2026-12-30', 1_000, $categoria);
        $semValor = $this->despesa('Sem valor', '2026-12-30', null, $categoria);
        $recorrente = Recorrencia::factory()->create();
        $pendente->update(['recorrencia_id' => $recorrente->id]);

        $this->assertSame('Atrasada', ContasDoMes::situacao($atrasada)['rotulo']);
        $this->assertSame('Pendente', ContasDoMes::situacao($pendente)['rotulo']);
        $this->assertSame('Sem valor', ContasDoMes::situacao($semValor)['rotulo']);
        $this->assertSame('Avulsa', ContasDoMes::tipo($atrasada));
        $this->assertContains(ContasDoMes::tipo($pendente->fresh()), ['Fixa', 'Variável', 'Integração']);
        $this->assertNull(ContasDoMes::valorExibido($semValor));
    }
}
