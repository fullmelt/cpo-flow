<?php

namespace Tests\Feature\Despesas;

use App\Enums\SituacaoDespesa;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Filament\Resources\Despesas\Pages\ContasDoMesPage;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TelaContasDoMesTest extends TestCase
{
    private Categoria $categoria;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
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

    public function test_despesas_abre_no_mes_atual_com_os_grupos(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $this->despesa('Internet da sede', '2026-12-10');
        $this->despesa('Linhas móveis', '2026-12-20');
        $this->despesa('Do mês que vem', '2027-01-10');

        $this->get(DespesaResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Dezembro 2026')
            ->assertSee('TELEFONIA')
            ->assertSee('Internet da sede')
            ->assertSee('Linhas móveis')
            ->assertDontSee('Do mês que vem')
            ->assertSee('Total da categoria');
    }

    public function test_abas_e_troca_de_mes(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $this->despesa('Internet da sede', '2026-12-10');
        $this->despesa('Linhas móveis', '2026-12-20');
        $this->despesa('Energia de novembro', '2026-11-18');

        Livewire::test(ContasDoMesPage::class)
            ->call('filtrar', 'atrasadas')
            ->assertSet('filtro', 'atrasadas')
            ->assertSee('Internet da sede')
            ->assertDontSee('Linhas móveis')
            ->call('filtrar', 'qualquer-coisa')
            ->assertSet('filtro', 'todas')
            ->call('mesAnterior')
            ->assertSet('mes', '2026-11')
            ->assertSee('Novembro 2026')
            ->assertSee('Energia de novembro')
            ->assertDontSee('Internet da sede')
            ->call('irParaMes', '2027-01')
            ->assertSee('Janeiro 2027')
            ->assertSee('Nenhuma conta vence em janeiro 2027.')
            ->call('mesAtual')
            ->assertSet('mes', '2026-12');
    }

    public function test_avisa_das_atrasadas_de_meses_anteriores(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $this->despesa('Esquecida em novembro', '2026-11-10', 4_000);

        Livewire::test(ContasDoMesPage::class)
            ->assertSee('Há 1 conta atrasada')
            ->assertSee('R$ 40,00');
    }

    public function test_circulo_registra_o_pagamento(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        // O envio de arquivo do Livewire confere a data do arquivo temporário: sem relógio adiantado aqui.
        $this->travelBack();
        $despesa = $this->despesa('Internet da sede', today()->toDateString(), 12_000);

        Livewire::test(ContasDoMesPage::class)
            ->assertSee('Registrar pagamento de Internet da sede')
            ->callAction('registrarPagamento', data: [
                'pago_em' => today()->toDateString(),
                'valor_centavos' => '125,00',
                'comprovante' => UploadedFile::fake()->create('comprovante.pdf', 50, 'application/pdf'),
            ], arguments: ['despesa' => $despesa->id])
            ->assertHasNoActionErrors()
            ->assertNotified('Pagamento registrado')
            ->assertSee('R$ 125,00');

        $this->assertSame(SituacaoDespesa::Paga, $despesa->fresh()->situacao);
        $this->assertSame(12_500, $despesa->fresh()->pagamentoValido->valor_centavos);
    }

    public function test_cancela_pela_tela(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $despesa = $this->despesa('Lançada em dobro', '2026-12-10');

        Livewire::test(ContasDoMesPage::class)
            ->callAction('cancelar', data: ['motivo' => 'Duplicada'], arguments: ['despesa' => $despesa->id])
            ->assertNotified('Despesa cancelada')
            ->assertDontSee('Lançada em dobro');

        $this->assertSame(SituacaoDespesa::Cancelada, $despesa->fresh()->situacao);
    }

    public function test_consulta_ve_o_mes_mas_nao_paga_nem_cancela(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $despesa = $this->despesa('Internet da sede', '2026-12-10');

        Livewire::test(ContasDoMesPage::class)
            ->assertSee('Internet da sede')
            ->assertDontSee('Registrar pagamento de Internet da sede')
            ->assertDontSee('Cancelar Internet da sede')
            ->assertActionHidden('registrarPagamento', arguments: ['despesa' => $despesa->id])
            ->assertActionHidden('cancelar', arguments: ['despesa' => $despesa->id]);

        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);
    }
}
