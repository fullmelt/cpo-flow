<?php

namespace Tests\Feature\Despesas;

use App\Despesas\MudancaDeMes;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Despesas\Pages\ContasDoMesPage;
use App\Filament\Resources\Despesas\Pages\ListDespesas;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\TestCase;

class MoverDeMesTest extends TestCase
{
    private Categoria $categoria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
        $this->categoria = Categoria::factory()->create(['nome' => 'Telefonia']);
    }

    private function despesa(string $descricao, string $vencimento, ?int $centavos = 10_000): Despesa
    {
        return Despesa::factory()->create([
            'descricao' => $descricao,
            'vencimento' => $vencimento,
            'competencia' => $vencimento,
            'valor_centavos' => $centavos,
            'categoria_id' => $this->categoria->id,
        ]);
    }

    // Regra

    public function test_muda_o_vencimento_no_mesmo_dia_e_mantem_a_competencia(): void
    {
        $despesa = $this->despesa('Internet', '2026-12-10');

        $despesa->moverParaOMes(CarbonImmutable::parse('2027-02-01'));

        $despesa->refresh();
        $this->assertSame('2027-02-10', $despesa->vencimento->toDateString());
        $this->assertSame('2026-12-01', $despesa->competencia->toDateString());
    }

    public function test_dia_que_nao_existe_no_mes_vai_para_o_ultimo_dia(): void
    {
        $despesa = $this->despesa('Aluguel', '2026-12-31');

        $despesa->moverParaOMes(CarbonImmutable::parse('2027-02-01'));

        $this->assertSame('2027-02-28', $despesa->fresh()->vencimento->toDateString());
    }

    public function test_paga_e_cancelada_nao_mudam_de_mes(): void
    {
        $paga = $this->despesa('Paga', '2026-12-05');
        $paga->registrarPagamento(['pago_em' => '2026-12-05', 'valor_centavos' => 10_000]);
        $cancelada = $this->despesa('Cancelada', '2026-12-05');
        $cancelada->cancelar('Duplicada');

        foreach ([$paga->fresh(), $cancelada->fresh()] as $despesa) {
            try {
                $despesa->moverParaOMes(CarbonImmutable::parse('2027-01-01'));
                $this->fail('Deveria recusar');
            } catch (OperacaoInvalida) {
                $this->assertSame('2026-12-05', $despesa->fresh()->vencimento->toDateString());
            }
        }
    }

    public function test_conta_de_recorrencia_movida_nao_e_gerada_de_novo(): void
    {
        $recorrencia = Recorrencia::factory()->create([
            'descricao' => 'Internet',
            'categoria_id' => $this->categoria->id,
            'inicio' => '2026-12-01',
        ]);
        $recorrencia->gerarDespesas(CarbonImmutable::parse('2026-12-01'));
        $dezembro = $recorrencia->despesas()->sole();

        $dezembro->moverParaOMes(CarbonImmutable::parse('2027-01-01'));

        $this->assertSame(0, $recorrencia->gerarDespesas(CarbonImmutable::parse('2026-12-01')));
        $this->assertSame(1, $recorrencia->despesas()->count());
    }

    public function test_em_lote_move_o_que_pode_e_conta_o_que_ficou(): void
    {
        $usuario = User::factory()->financeiro()->create();
        $aberta = $this->despesa('Aberta', '2026-12-10');
        $paga = $this->despesa('Paga', '2026-12-05');
        $paga->registrarPagamento(['pago_em' => '2026-12-05', 'valor_centavos' => 10_000]);

        $resultado = MudancaDeMes::mover(
            Despesa::query()->whereKey([$aberta->id, $paga->id])->get(),
            CarbonImmutable::parse('2027-01-01'),
            $usuario,
        );

        $this->assertSame(1, $resultado->movidas);
        $this->assertCount(1, $resultado->ignoradas);
        $this->assertStringContainsString('Paga', $resultado->ignoradas[0]);
        $this->assertSame('2027-01-10', $aberta->fresh()->vencimento->toDateString());
        $this->assertSame('2026-12-05', $paga->fresh()->vencimento->toDateString());
    }

    public function test_quem_nao_edita_despesas_nao_move_nem_em_lote(): void
    {
        $aberta = $this->despesa('Aberta', '2026-12-10');

        $resultado = MudancaDeMes::mover([$aberta], CarbonImmutable::parse('2027-01-01'), User::factory()->consulta()->create());

        $this->assertSame(0, $resultado->movidas);
        $this->assertSame('2026-12-10', $aberta->fresh()->vencimento->toDateString());
    }

    // Tela das contas do mês

    public function test_marca_e_move_pela_tela_do_mes(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $internet = $this->despesa('Internet', '2026-12-10');
        $linhas = $this->despesa('Linhas móveis', '2026-12-20');
        $fica = $this->despesa('Fica em dezembro', '2026-12-22');

        Livewire::test(ContasDoMesPage::class)
            ->set('selecionadas', [(string) $internet->id, (string) $linhas->id])
            ->assertSee('2 contas marcadas')
            ->callAction('moverDeMes', data: ['mes' => '2027-01'])
            ->assertHasNoActionErrors()
            ->assertNotified('2 contas movidas para janeiro 2027')
            ->assertSet('selecionadas', [])
            ->assertDontSee('Internet')
            ->assertSee('Fica em dezembro');

        $this->assertSame('2027-01-10', $internet->fresh()->vencimento->toDateString());
        $this->assertSame('2027-01-20', $linhas->fresh()->vencimento->toDateString());
        $this->assertSame('2026-12-22', $fica->fresh()->vencimento->toDateString());
    }

    public function test_caixa_da_categoria_marca_e_desmarca_as_contas_que_podem_mudar(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $a = $this->despesa('A', '2026-12-10');
        $b = $this->despesa('B', '2026-12-11');
        $paga = $this->despesa('Paga', '2026-12-05');
        $paga->registrarPagamento(['pago_em' => '2026-12-05', 'valor_centavos' => 10_000]);

        $tela = Livewire::test(ContasDoMesPage::class)
            ->set('selecionadas', [(string) $a->id])
            ->call('selecionarGrupo', [$a->id, $b->id]);

        $this->assertEqualsCanonicalizing([(string) $a->id, (string) $b->id], $tela->get('selecionadas'));

        $tela->call('selecionarGrupo', [$a->id, $b->id])->assertSet('selecionadas', []);
    }

    public function test_trocar_de_mes_ou_de_aba_limpa_a_selecao(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $a = $this->despesa('A', '2026-12-10');

        Livewire::test(ContasDoMesPage::class)
            ->set('selecionadas', [(string) $a->id])
            ->call('filtrar', 'pendentes')
            ->assertSet('selecionadas', [])
            ->set('selecionadas', [(string) $a->id])
            ->call('proximoMes')
            ->assertSet('selecionadas', []);
    }

    public function test_perfil_consulta_nao_ve_a_selecao(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $this->despesa('Internet', '2026-12-10');

        Livewire::test(ContasDoMesPage::class)
            ->assertDontSeeHtml('wire:model.live="selecionadas"')
            ->assertActionHidden('moverDeMes');
    }

    // Lista completa

    public function test_move_em_lote_pela_lista(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $a = $this->despesa('A', '2026-12-10');
        $b = $this->despesa('B', '2026-12-11');

        $fica = $this->despesa('Fica', '2026-12-12');

        Livewire::test(ListDespesas::class)
            ->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('moverDeMes')->table()->bulk(), data: ['mes' => '2027-03'])
            ->assertHasNoActionErrors()
            ->assertNotified('2 contas movidas para março 2027');

        $this->assertSame('2027-03-10', $a->fresh()->vencimento->toDateString());
        $this->assertSame('2027-03-11', $b->fresh()->vencimento->toDateString());
        $this->assertSame('2026-12-12', $fica->fresh()->vencimento->toDateString());
        $this->assertSame(SituacaoDespesa::APagar, $a->fresh()->situacao);
    }
}
