<?php

namespace Tests\Feature\Telas;

use App\Categorias\ClassificadorDeCategorias;
use App\Http\Responses\DepoisDoLogin;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Tests\Support\ClassificadorFalso;
use Tests\TestCase;

/**
 * Tela nova das contas do mês (/), o menu das seções e os cadastros que ela usa
 * (/dados/cadastros). O login e o 2FA continuam no Filament, em /antigo.
 */
class AreaLogadaTest extends TestCase
{
    public function test_sem_login_vai_para_o_login_do_painel(): void
    {
        $this->get('/')->assertRedirect('/antigo/login');
        $this->get('/dados/cadastros')->assertUnauthorized();
    }

    public function test_depois_do_login_vai_para_as_contas_do_mes(): void
    {
        $this->assertInstanceOf(DepoisDoLogin::class, app(LoginResponse::class));
    }

    public function test_tela_carrega_os_scripts_e_o_menu_pelo_perfil(): void
    {
        $this->actingAs(User::factory()->administrador()->create());

        $this->get('/')
            ->assertOk()
            ->assertSee('Contas do mês')
            ->assertSee('js/despesas.js', escape: false)
            ->assertSee('data-acao="nova"', escape: false)
            ->assertSee('data-acao="modo-selecao"', escape: false)
            ->assertSee('Usuários')
            ->assertSee('Trilha de ações')
            ->assertSee('/antigo/despesas/lista', escape: false);
    }

    public function test_consulta_nao_ve_lancar_selecionar_nem_administracao(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-acao="nova"', escape: false)
            ->assertDontSee('data-acao="modo-selecao"', escape: false)
            ->assertDontSee('Usuários')
            ->assertDontSee('Integrações')
            ->assertDontSee('Importar planilha')
            ->assertSee('Fornecedores');
    }

    public function test_cadastros_da_tela_e_o_que_a_pessoa_pode(): void
    {
        Categoria::factory()->create(['nome' => 'Ativa']);
        Categoria::factory()->create(['nome' => 'Desativada', 'ativo' => false]);
        Fornecedor::factory()->create(['nome' => 'Fornecedor desativado', 'ativo' => false]);

        $this->actingAs(User::factory()->financeiro()->create());
        $this->getJson('/dados/cadastros')
            ->assertOk()
            ->assertJsonPath('categorias.*.nome', ['Ativa'])
            ->assertJsonPath('fornecedores', [])
            ->assertJsonPath('pode', ['lancar' => true, 'mover' => true, 'cadastrar' => true]);

        $this->actingAs(User::factory()->consulta()->create());
        $this->getJson('/dados/cadastros')
            ->assertJsonPath('pode', ['lancar' => false, 'mover' => false, 'cadastrar' => false]);
    }

    public function test_cadastro_rapido_pela_tela(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $this->postJson('/dados/cadastros/fornecedores', ['nome' => ' Google Brasil ', 'documento' => '06990590000123'])
            ->assertSuccessful()
            ->assertJsonPath('nome', 'Google Brasil');
        $this->postJson('/dados/cadastros/centros-de-custo', ['nome' => 'Tecnologia', 'codigo' => 'TI'])->assertSuccessful();
        $this->postJson('/dados/cadastros/centros-de-custo', ['nome' => 'Outro', 'codigo' => 'TI'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->postJson('/dados/cadastros/contas-de-pagamento', ['nome' => 'Itaú', 'tipo' => 'nao-existe'])
            ->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'Marketing'])->assertCreated()->assertJsonPath('rotulo', 'Marketing');
        $this->postJson('/dados/cadastros/bancos', ['nome' => 'X'])->assertNotFound();

        $this->assertDatabaseHas('fornecedores', ['nome' => 'Google Brasil']);
        $this->assertSame(1, CentroCusto::count());
    }

    public function test_consulta_nao_cadastra_pela_tela(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        $this->postJson('/dados/cadastros/fornecedores', ['nome' => 'Google'])->assertForbidden();
        $this->assertSame(0, Fornecedor::count());
    }

    public function test_sugere_categoria_pelo_historico(): void
    {
        $this->app->instance(ClassificadorDeCategorias::class, new ClassificadorFalso);
        $this->actingAs(User::factory()->financeiro()->create());
        $software = Categoria::factory()->create(['nome' => 'Software']);
        Despesa::factory()->create(['descricao' => 'Google Workspace', 'categoria_id' => $software->id]);

        $this->getJson('/dados/sugestao-de-categoria?descricao=google%20workspace')
            ->assertOk()
            ->assertJsonPath('categoriaId', $software->id)
            ->assertJsonPath('explicacao', 'Sugerida: despesas com esta descrição já foram lançadas nesta categoria.');
    }
}
