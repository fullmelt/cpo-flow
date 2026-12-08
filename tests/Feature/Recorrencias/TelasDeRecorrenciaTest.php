<?php

namespace Tests\Feature\Recorrencias;

use App\Enums\SituacaoDespesa;
use App\Enums\TipoValorRecorrencia;
use App\Filament\Resources\Recorrencias\Pages\CreateRecorrencia;
use App\Filament\Resources\Recorrencias\Pages\EditRecorrencia;
use App\Filament\Resources\Recorrencias\Pages\ListRecorrencias;
use App\Models\Categoria;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class TelasDeRecorrenciaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_cadastra_recorrencia_fixa_e_gera_as_despesas(): void
    {
        Livewire::test(CreateRecorrencia::class)
            ->fillForm([
                'descricao' => 'Aluguel da sede',
                'fornecedor_id' => Fornecedor::factory()->create()->id,
                'categoria_id' => Categoria::factory()->create()->id,
                'tipo_valor' => TipoValorRecorrencia::Fixo->value,
                'valor_centavos' => '8.500,00',
                'dia_vencimento' => 10,
                'meses_apos_competencia' => 0,
                'inicio' => '2026-12-01',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $recorrencia = Recorrencia::firstWhere('descricao', 'Aluguel da sede');

        $this->assertSame(850000, $recorrencia->valor_centavos);
        $this->assertSame(auth()->id(), $recorrencia->criado_por);
        $this->assertSame(2, $recorrencia->despesas()->count());
        $this->assertSame(SituacaoDespesa::APagar, $recorrencia->despesas()->first()->situacao);
    }

    public function test_fixa_exige_valor_e_integracao_exige_conector(): void
    {
        $dados = [
            'descricao' => 'Teste',
            'categoria_id' => Categoria::factory()->create()->id,
            'dia_vencimento' => 5,
            'meses_apos_competencia' => 0,
            'inicio' => '2026-12-01',
        ];

        Livewire::test(CreateRecorrencia::class)
            ->fillForm($dados + ['tipo_valor' => TipoValorRecorrencia::Fixo->value, 'valor_centavos' => ''])
            ->call('create')
            ->assertHasFormErrors(['valor_centavos' => 'required']);

        Livewire::test(CreateRecorrencia::class)
            ->fillForm($dados + ['tipo_valor' => TipoValorRecorrencia::Integracao->value])
            ->call('create')
            ->assertHasFormErrors(['integracao' => 'required']);

        $this->assertSame(0, Recorrencia::count());
    }

    public function test_recorrencia_de_integracao_nasce_aguardando_valor(): void
    {
        Livewire::test(CreateRecorrencia::class)
            ->fillForm([
                'descricao' => 'CloudTalk',
                'categoria_id' => Categoria::factory()->create()->id,
                'tipo_valor' => TipoValorRecorrencia::Integracao->value,
                'integracao' => 'cloudtalk',
                'dia_vencimento' => 15,
                'meses_apos_competencia' => 1,
                'inicio' => '2026-12-01',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $despesa = Recorrencia::firstWhere('descricao', 'CloudTalk')->despesas()->orderBy('competencia')->first();

        $this->assertSame(SituacaoDespesa::AguardandoValor, $despesa->situacao);
        $this->assertSame('2027-01-15', $despesa->vencimento->toDateString());
        $this->assertSame('cloudtalk', $despesa->integracaoDeOrigem());
    }

    public function test_editar_nao_altera_despesas_ja_geradas(): void
    {
        $recorrencia = Recorrencia::factory()->create(['valor_centavos' => 10000]);
        $recorrencia->gerarDespesas();

        Livewire::test(EditRecorrencia::class, ['record' => $recorrencia->getRouteKey()])
            ->fillForm(['valor_centavos' => '200,00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(20000, $recorrencia->fresh()->valor_centavos);
        $this->assertSame([10000, 10000], $recorrencia->despesas()->pluck('valor_centavos')->all());
    }

    public function test_lista_mostra_as_recorrencias(): void
    {
        $recorrencias = Recorrencia::factory()->count(2)->create();

        Livewire::test(ListRecorrencias::class)->assertCanSeeTableRecords($recorrencias);
    }

    public function test_consulta_nao_cadastra(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        Livewire::test(CreateRecorrencia::class)->assertForbidden();
    }
}
