<?php

namespace Tests\Feature\Cadastros;

use App\Models\Perfil;
use App\Models\User;
use Tests\TestCase;

/**
 * Botão "+" nos seletores de cadastro: cria pelo POST /dados/cadastros/{tipo},
 * o mesmo da tela de cadastros (criar e já escolher estão em CadastrosPelaTelaTest e AreaLogadaTest).
 */
class CadastroRapidoTest extends TestCase
{
    public function test_quem_lanca_despesa_sem_editar_cadastros_nao_tem_o_mais(): void
    {
        $perfil = Perfil::create(['name' => 'Lançador', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['despesas.ver', 'despesas.editar']);
        $lancador = User::factory()->create();
        $lancador->assignRole($perfil);
        $this->actingAs($lancador);

        $this->getJson('/dados/cadastros')
            ->assertOk()
            ->assertJsonPath('pode.lancar', true)
            ->assertJsonPath('pode.cadastrar', false);

        $this->postJson('/dados/cadastros/fornecedores', ['nome' => 'Papelaria Central'])->assertForbidden();
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'Papelaria'])->assertForbidden();
        $this->postJson('/dados/cadastros/centros-de-custo', ['codigo' => 'ADM-02', 'nome' => 'Administrativo'])->assertForbidden();
        $this->postJson('/dados/cadastros/contas-de-pagamento', ['nome' => 'Itaú', 'tipo' => 'conta_bancaria'])->assertForbidden();
        $this->assertDatabaseCount('fornecedores', 0);
    }
}
