<?php

namespace Tests\Feature\Cadastros;

use App\Filament\Resources\Despesas\Pages\CreateDespesa;
use App\Filament\Resources\Recorrencias\Pages\CreateRecorrencia;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Fornecedor;
use App\Models\Perfil;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Botão "+" nos seletores de cadastro: cria no popup e já deixa escolhido.
 */
class CadastroRapidoTest extends TestCase
{
    private function criarNoCampo(string $campo): TestAction
    {
        return TestAction::make('createOption')->schemaComponent($campo);
    }

    public function test_cria_fornecedor_pela_despesa_e_ja_deixa_escolhido(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $tela = Livewire::test(CreateDespesa::class)
            ->callAction($this->criarNoCampo('fornecedor_id'), data: [
                'nome' => 'Papelaria Central',
                'documento' => '12.345.678/0001-90',
            ])
            ->assertHasNoActionErrors();

        $fornecedor = Fornecedor::firstWhere('nome', 'Papelaria Central');
        $this->assertNotNull($fornecedor);
        $this->assertTrue($fornecedor->ativo);
        $tela->assertSchemaStateSet(['fornecedor_id' => $fornecedor->id]);
    }

    public function test_cria_categoria_e_centro_de_custo_pela_despesa(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $pai = Categoria::factory()->create(['nome' => 'Escritório']);

        $tela = Livewire::test(CreateDespesa::class)
            ->callAction($this->criarNoCampo('categoria_id'), data: [
                'nome' => 'Papelaria',
                'categoria_pai_id' => $pai->id,
            ])
            ->assertHasNoActionErrors()
            ->callAction($this->criarNoCampo('centro_custo_id'), data: [
                'codigo' => 'ADM-02',
                'nome' => 'Administrativo',
            ])
            ->assertHasNoActionErrors();

        $categoria = Categoria::firstWhere('nome', 'Papelaria');
        $centro = CentroCusto::firstWhere('codigo', 'ADM-02');
        $this->assertSame($pai->id, $categoria->categoria_pai_id);
        $tela->assertSchemaStateSet([
            'categoria_id' => $categoria->id,
            'centro_custo_id' => $centro->id,
        ]);
    }

    public function test_codigo_repetido_de_centro_de_custo_e_recusado_no_popup(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        CentroCusto::factory()->create(['codigo' => 'ADM-01']);

        Livewire::test(CreateDespesa::class)
            ->callAction($this->criarNoCampo('centro_custo_id'), data: [
                'codigo' => 'ADM-01',
                'nome' => 'Outro',
            ])
            ->assertHasActionErrors(['codigo' => 'unique']);

        $this->assertSame(1, CentroCusto::where('codigo', 'ADM-01')->count());
    }

    public function test_cria_fornecedor_pela_recorrencia(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        Livewire::test(CreateRecorrencia::class)
            ->callAction($this->criarNoCampo('fornecedor_id'), data: ['nome' => 'Nuvem Telecom'])
            ->assertHasNoActionErrors();

        $this->assertTrue(Fornecedor::where('nome', 'Nuvem Telecom')->exists());
    }

    public function test_quem_lanca_despesa_sem_editar_cadastros_nao_ve_o_botao(): void
    {
        $perfil = Perfil::create(['name' => 'Lançador', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['despesas.ver', 'despesas.editar']);
        $lancador = User::factory()->create();
        $lancador->assignRole($perfil);
        $this->actingAs($lancador);

        Livewire::test(CreateDespesa::class)
            ->assertActionHidden($this->criarNoCampo('fornecedor_id'))
            ->assertActionHidden($this->criarNoCampo('categoria_id'))
            ->assertActionHidden($this->criarNoCampo('centro_custo_id'));
    }
}
