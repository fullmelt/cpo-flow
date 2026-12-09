<?php

namespace Tests\Feature\Cadastros;

use App\Enums\TipoContaPagamento;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Categorias\CategoriaResource;
use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Filament\Resources\CentrosCusto\Pages\ManageCentrosCusto;
use App\Filament\Resources\ContasPagamento\Pages\ManageContasPagamento;
use App\Filament\Resources\Fornecedores\Pages\ManageFornecedores;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Fornecedor;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\TestCase;

class CadastrosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_cria_fornecedor(): void
    {
        Livewire::test(ManageFornecedores::class)
            ->callAction(CreateAction::class, data: [
                'nome' => 'CloudTalk',
                'documento' => '12.345.678/0001-90',
                'email' => 'financeiro@cloudtalk.test',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('fornecedores', ['nome' => 'CloudTalk', 'ativo' => true]);
    }

    public function test_cria_subcategoria_e_mostra_o_caminho(): void
    {
        $pai = Categoria::factory()->create(['nome' => 'Tecnologia']);

        Livewire::test(ManageCategorias::class)
            ->callAction(CreateAction::class, data: ['nome' => 'Telefonia', 'categoria_pai_id' => $pai->id])
            ->assertHasNoActionErrors()
            ->assertSee('Tecnologia › Telefonia');
    }

    public function test_poe_categoria_com_subcategorias_dentro_de_outra(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software']);
        Categoria::factory()->create(['nome' => 'Armazenamento', 'categoria_pai_id' => $software->id]);

        Livewire::test(ManageCategorias::class)
            ->callAction(TestAction::make(EditAction::class)->table($software), data: ['categoria_pai_id' => $setor->id])
            ->assertHasNoActionErrors()
            ->assertSee('Setor de Tecnologia › Software')
            ->assertSee('Setor de Tecnologia › Software › Armazenamento');

        $this->assertSame($setor->id, $software->fresh()->categoria_pai_id);
    }

    public function test_categoria_nao_fica_dentro_dela_mesma_nem_de_uma_filha(): void
    {
        $software = Categoria::factory()->create(['nome' => 'Software']);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $outra = Categoria::factory()->create(['nome' => 'Outra']);

        $opcoes = CategoriaResource::opcoesDePai($software);
        $this->assertArrayNotHasKey($software->id, $opcoes);
        $this->assertArrayNotHasKey($nuvem->id, $opcoes);
        $this->assertArrayHasKey($outra->id, $opcoes);

        Livewire::test(ManageCategorias::class)
            ->callAction(TestAction::make(EditAction::class)->table($software), data: ['categoria_pai_id' => $nuvem->id])
            ->assertHasActionErrors(['categoria_pai_id']);

        $this->expectException(OperacaoInvalida::class);
        $software->update(['categoria_pai_id' => $nuvem->id]);
    }

    public function test_codigo_do_centro_de_custo_e_unico(): void
    {
        CentroCusto::factory()->create(['codigo' => 'ADM']);

        Livewire::test(ManageCentrosCusto::class)
            ->callAction(CreateAction::class, data: ['codigo' => 'ADM', 'nome' => 'Outro'])
            ->assertHasActionErrors(['codigo' => 'unique']);
    }

    public function test_cria_conta_de_pagamento(): void
    {
        Livewire::test(ManageContasPagamento::class)
            ->callAction(CreateAction::class, data: ['nome' => 'Itaú CC', 'tipo' => TipoContaPagamento::ContaBancaria->value])
            ->assertHasNoActionErrors();

        $this->assertSame(TipoContaPagamento::ContaBancaria, ContaPagamento::firstWhere('nome', 'Itaú CC')->tipo);
    }

    public function test_cadastro_se_desativa_mas_nao_se_exclui(): void
    {
        $fornecedor = Fornecedor::factory()->create();

        Livewire::test(ManageFornecedores::class)
            ->assertActionDoesNotExist(TestAction::make(DeleteAction::class)->table($fornecedor))
            ->callAction(TestAction::make(EditAction::class)->table($fornecedor), data: ['ativo' => false])
            ->assertHasNoActionErrors();

        $this->assertFalse($fornecedor->fresh()->ativo);
    }

    public function test_perfil_consulta_ve_cadastros_mas_nao_altera(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $fornecedor = Fornecedor::factory()->create();

        Livewire::test(ManageFornecedores::class)
            ->assertActionHidden(CreateAction::class)
            ->assertActionHidden(TestAction::make(EditAction::class)->table($fornecedor));
    }
}
