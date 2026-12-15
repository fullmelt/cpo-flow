<?php

namespace Tests\Feature\Telas;

use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
use Tests\TestCase;

/**
 * Tela de cadastros (/cadastros/{tipo}) e as rotas /dados/cadastros/{tipo}: listar
 * ativos e inativos, criar, editar, desativar e excluir categoria com destino.
 */
class CadastrosPelaTelaTest extends TestCase
{
    public function test_tela_abre_cada_aba(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        foreach (['fornecedores', 'categorias', 'centros-de-custo', 'contas-de-pagamento'] as $tipo) {
            $this->get("/cadastros/{$tipo}")->assertOk()->assertSee('data-tipo="'.$tipo.'"', false);
        }

        $this->get('/cadastros')->assertOk()->assertSee('data-tipo="fornecedores"', false);
        $this->get('/cadastros/bancos')->assertNotFound();
    }

    public function test_lista_traz_ativos_e_inativos_com_o_uso(): void
    {
        $ativo = Fornecedor::factory()->create(['nome' => 'Atlas', 'documento' => '10000002000134']);
        Fornecedor::factory()->create(['nome' => 'Velho', 'ativo' => false]);
        Despesa::factory()->count(2)->create(['fornecedor_id' => $ativo->id]);

        $this->actingAs(User::factory()->consulta()->create());

        $this->getJson('/dados/cadastros/fornecedores')
            ->assertOk()
            ->assertJsonPath('itens.0.nome', 'Atlas')
            ->assertJsonPath('itens.0.documento', '10000002000134')
            ->assertJsonPath('itens.0.despesas', 2)
            ->assertJsonPath('itens.1.ativo', false)
            ->assertJsonPath('pode', ['criar' => false, 'editar' => false]);
    }

    public function test_categorias_vem_em_arvore_com_nivel_e_cor_da_de_cima(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        Categoria::factory()->create(['nome' => 'Aluguel']);
        Recorrencia::factory()->create(['categoria_id' => $software->id]);

        $this->actingAs(User::factory()->financeiro()->create());

        $itens = $this->getJson('/dados/cadastros/categorias')->assertOk()->json('itens');

        $this->assertSame(['Aluguel', 'Setor de Tecnologia', 'Software'], array_column($itens, 'nome'));
        $this->assertSame([0, 0, 1], array_column($itens, 'nivel'));
        $this->assertSame('Setor de Tecnologia › Software', $itens[2]['rotulo']);
        $this->assertSame($itens[1]['cor'], $itens[2]['cor']);
        $this->assertSame(1, $itens[2]['recorrencias']);
        $this->assertTrue($itens[2]['pode']['excluir']);
    }

    public function test_cria_e_edita_cada_tipo(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $id = $this->postJson('/dados/cadastros/fornecedores', [
            'nome' => ' Atlas ', 'documento' => '', 'email' => 'cobranca@atlas.test', 'telefone' => '11 4000-0000', 'observacoes' => 'Boleto todo dia 5',
        ])->assertCreated()->assertJsonPath('nome', 'Atlas')->assertJsonPath('documento', null)->json('id');

        $this->postJson("/dados/cadastros/fornecedores/{$id}", ['nome' => 'Atlas Sistemas', 'email' => null, 'ativo' => false])
            ->assertOk()
            ->assertJsonPath('ativo', false);
        $this->assertDatabaseHas('fornecedores', ['id' => $id, 'nome' => 'Atlas Sistemas', 'email' => null, 'ativo' => false, 'telefone' => '11 4000-0000']);

        $centro = $this->postJson('/dados/cadastros/centros-de-custo', ['codigo' => 'TI', 'nome' => 'Tecnologia'])
            ->assertCreated()->assertJsonPath('rotulo', 'TI · Tecnologia')->json('id');
        // o próprio código não conta como repetido na edição
        $this->postJson("/dados/cadastros/centros-de-custo/{$centro}", ['codigo' => 'TI', 'nome' => 'Tecnologia da informação'])->assertOk();

        $conta = $this->postJson('/dados/cadastros/contas-de-pagamento', ['nome' => 'Itaú', 'tipo' => 'conta_bancaria'])
            ->assertCreated()->assertJsonPath('tipoRotulo', 'Conta bancária')->json('id');
        $this->postJson("/dados/cadastros/contas-de-pagamento/{$conta}", ['nome' => 'Itaú', 'tipo' => 'cartao_credito'])->assertOk();
        $this->assertSame('cartao_credito', ContaPagamento::find($conta)->tipo->value);

        $pai = $this->postJson('/dados/cadastros/categorias', ['nome' => 'Software'])->assertCreated()->json('id');
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'Nuvem', 'paiId' => $pai])
            ->assertCreated()->assertJsonPath('rotulo', 'Software › Nuvem')->assertJsonPath('nivel', 1);
    }

    public function test_validacoes_do_formulario(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        CentroCusto::factory()->create(['codigo' => 'TI']);
        $software = Categoria::factory()->create(['nome' => 'Software']);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);

        $this->postJson('/dados/cadastros/fornecedores', ['nome' => '', 'email' => 'nao-e-email'])
            ->assertUnprocessable()->assertJsonValidationErrors(['nome', 'email']);
        $this->postJson('/dados/cadastros/centros-de-custo', ['codigo' => 'TI', 'nome' => 'Outro'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->postJson('/dados/cadastros/contas-de-pagamento', ['nome' => 'Caixa'])
            ->assertUnprocessable()->assertJsonValidationErrors('tipo');
        // mesmo nome no mesmo lugar, sem diferenciar acento e maiúscula
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'NUVÉM', 'paiId' => $software->id])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'Nuvem'])->assertCreated();
        // laço: Software dentro da Nuvem, que está dentro dela
        $this->postJson("/dados/cadastros/categorias/{$software->id}", ['nome' => 'Software', 'paiId' => $nuvem->id])
            ->assertUnprocessable()->assertJsonValidationErrors('paiId');
        $this->postJson('/dados/cadastros/fornecedores/999999', ['nome' => 'X'])->assertNotFound();
    }

    public function test_editar_categoria_sem_mandar_a_de_cima_confere_o_nome_onde_ela_esta(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $software = Categoria::factory()->create(['nome' => 'Software']);
        Categoria::factory()->create(['nome' => 'Backup']);
        $backup = Categoria::factory()->create(['nome' => 'Backup', 'categoria_pai_id' => $software->id]);
        Categoria::factory()->create(['nome' => 'Licenças', 'categoria_pai_id' => $software->id]);

        // "Backup" também existe lá em cima, mas esta fica dentro de Software: não é repetida.
        $this->postJson("/dados/cadastros/categorias/{$backup->id}", ['nome' => 'Backup', 'ativo' => false])->assertOk();
        $this->assertSame($software->id, $backup->fresh()->categoria_pai_id);

        // Já a irmã dela tem o mesmo nome.
        $this->postJson("/dados/cadastros/categorias/{$backup->id}", ['nome' => 'Licenças'])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');
    }

    public function test_exclui_categoria_passando_as_despesas_para_o_destino(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $velha = Categoria::factory()->create(['nome' => 'Velha']);
        $nova = Categoria::factory()->create(['nome' => 'Nova']);
        $inativa = Categoria::factory()->create(['nome' => 'Inativa', 'ativo' => false]);
        $despesa = Despesa::factory()->create(['categoria_id' => $velha->id]);
        $aprovacao = $despesa->refresh()->aprovacao;

        $this->getJson("/dados/categorias/{$velha->id}/exclusao")
            ->assertOk()
            ->assertJsonPath('precisaDestino', true)
            ->assertJsonPath('texto', fn (string $texto): bool => str_contains($texto, '1 despesa'));

        $this->postJson("/dados/categorias/{$velha->id}/exclusao", [])
            ->assertUnprocessable()->assertJsonPath('message', 'Escolha para qual categoria vão as despesas e recorrências desta.');
        $this->postJson("/dados/categorias/{$velha->id}/exclusao", ['destinoId' => $inativa->id])->assertUnprocessable();

        $this->postJson("/dados/categorias/{$velha->id}/exclusao", ['destinoId' => $nova->id])->assertNoContent();

        $this->assertModelMissing($velha);
        $this->assertSame($nova->id, $despesa->refresh()->categoria_id);
        $this->assertSame($aprovacao, $despesa->aprovacao);
    }

    public function test_quem_nao_edita_cadastros_nao_cria_nem_edita_nem_exclui(): void
    {
        $fornecedor = Fornecedor::factory()->create();
        $categoria = Categoria::factory()->create();
        $this->actingAs(User::factory()->consulta()->create());

        $this->get('/cadastros/fornecedores')->assertOk()->assertDontSee('data-acao="novo"', false);
        $this->postJson('/dados/cadastros/fornecedores', ['nome' => 'X'])->assertForbidden();
        $this->postJson("/dados/cadastros/fornecedores/{$fornecedor->id}", ['nome' => 'X'])->assertForbidden();
        $this->getJson("/dados/categorias/{$categoria->id}/exclusao")->assertForbidden();
        $this->postJson("/dados/categorias/{$categoria->id}/exclusao")->assertForbidden();
        $this->assertModelExists($categoria);
    }

    public function test_categoria_em_uso_so_sai_com_quem_edita_despesas(): void
    {
        $perfil = Perfil::create(['name' => 'Cadastrador', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['despesas.ver', 'cadastros.editar']);
        $cadastrador = User::factory()->create();
        $cadastrador->assignRole($perfil);
        $emUso = Categoria::factory()->create(['nome' => 'Em uso']);
        Despesa::factory()->create(['categoria_id' => $emUso->id]);
        $destino = Categoria::factory()->create(['nome' => 'Destino']);

        $this->actingAs($cadastrador);

        $this->getJson('/dados/cadastros/categorias')
            ->assertJsonPath('itens.0.nome', 'Destino')
            ->assertJsonPath('itens.0.pode.excluir', true)
            ->assertJsonPath('itens.1.pode.excluir', false);
        $this->postJson("/dados/categorias/{$emUso->id}/exclusao", ['destinoId' => $destino->id])->assertForbidden();
    }
}
