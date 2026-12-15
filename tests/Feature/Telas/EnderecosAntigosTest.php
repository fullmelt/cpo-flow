<?php

namespace Tests\Feature\Telas;

use App\Models\User;
use Tests\TestCase;

/**
 * O Filament saiu; os endereços dele (/antigo/...) levam às telas equivalentes,
 * para favoritos e links antigos não darem em página não encontrada.
 */
class EnderecosAntigosTest extends TestCase
{
    public function test_enderecos_do_sistema_antigo_levam_as_telas_equivalentes(): void
    {
        $this->actingAs(User::factory()->administrador()->create());

        foreach ([
            '/antigo' => '/',
            '/antigo/despesas' => '/despesas',
            '/antigo/despesas/lista' => '/despesas',
            '/antigo/despesas/nova' => '/despesas',
            '/antigo/despesas/42' => '/despesas/42',
            '/antigo/despesas/42/editar' => '/despesas/42',
            '/antigo/recorrencias/nova' => '/recorrencias',
            '/antigo/fornecedores' => '/cadastros/fornecedores',
            '/antigo/centros-de-custo' => '/cadastros/centros-de-custo',
            '/antigo/contas-de-pagamento' => '/cadastros/contas-de-pagamento',
            '/antigo/categorias' => '/cadastros/categorias',
            '/antigo/faturas/7' => '/faturas',
            '/antigo/qualquer/coisa' => '/',
        ] as $antigo => $novo) {
            $this->get($antigo)->assertRedirect(url($novo));
        }
    }

    public function test_quem_nao_ve_despesas_cai_na_primeira_tela_do_menu(): void
    {
        $this->actingAs(User::factory()->administrador()->create());
        $this->get('/')->assertOk();

        $semDespesas = User::factory()->create();
        $semDespesas->syncRoles([]);
        $this->actingAs($semDespesas)->get('/')->assertRedirect(route('manual'));
    }
}
