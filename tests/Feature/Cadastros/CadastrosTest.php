<?php

namespace Tests\Feature\Cadastros;

use App\Exceptions\OperacaoInvalida;
use App\Models\Categoria;
use App\Models\User;
use Tests\TestCase;

/**
 * Categoria em árvore: mudar de lugar leva as de dentro junto e não pode formar laço.
 * Criar, editar e desativar cada cadastro está em Tests\Feature\Telas\CadastrosPelaTelaTest.
 */
class CadastrosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_poe_categoria_com_subcategorias_dentro_de_outra(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software']);
        Categoria::factory()->create(['nome' => 'Armazenamento', 'categoria_pai_id' => $software->id]);

        $this->postJson("/dados/cadastros/categorias/{$software->id}", ['nome' => 'Software', 'paiId' => $setor->id, 'ativo' => true])
            ->assertOk()
            ->assertJsonPath('rotulo', 'Setor de Tecnologia › Software')
            ->assertJsonPath('nivel', 1);

        $this->assertSame($setor->id, $software->fresh()->categoria_pai_id);
        $itens = $this->getJson('/dados/cadastros/categorias')->assertOk()->json('itens');
        $this->assertSame(
            ['Setor de Tecnologia', 'Setor de Tecnologia › Software', 'Setor de Tecnologia › Software › Armazenamento'],
            array_column($itens, 'rotulo'),
        );
        $this->assertSame([0, 1, 2], array_column($itens, 'nivel'));
    }

    public function test_categoria_nao_fica_dentro_dela_mesma_nem_de_uma_filha(): void
    {
        $software = Categoria::factory()->create(['nome' => 'Software']);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $outra = Categoria::factory()->create(['nome' => 'Outra']);

        foreach ([$software, $nuvem] as $pai) {
            $this->postJson("/dados/cadastros/categorias/{$software->id}", ['nome' => 'Software', 'paiId' => $pai->id, 'ativo' => true])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['paiId' => 'Uma categoria não pode ficar dentro dela mesma nem de uma subcategoria dela.']);
        }
        $this->assertNull($software->fresh()->categoria_pai_id);

        $this->postJson("/dados/cadastros/categorias/{$software->id}", ['nome' => 'Software', 'paiId' => $outra->id, 'ativo' => true])->assertOk();

        // O model recusa o laço mesmo fora da tela.
        $this->expectException(OperacaoInvalida::class);
        $outra->update(['categoria_pai_id' => $nuvem->id]);
    }
}
