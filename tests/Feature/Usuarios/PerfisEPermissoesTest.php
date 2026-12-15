<?php

namespace Tests\Feature\Usuarios;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use App\Models\Perfil;
use App\Models\User;
use App\Support\Perfis;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PerfisEPermissoesTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->administrador()->create();
        $this->actingAs($this->admin);
    }

    private function perfil(string $nome): Perfil
    {
        return Perfil::findByName($nome);
    }

    public function test_sincronizar_nao_desfaz_o_que_foi_mudado_na_tela(): void
    {
        $this->perfil(Perfis::FINANCEIRO)->definirPermissoes(['despesas.ver', 'despesas.editar']);

        Perfis::sincronizar();

        $this->assertSame(['despesas.editar', 'despesas.ver'], $this->perfil(Perfis::FINANCEIRO)->fresh()->nomesDasPermissoes());
    }

    public function test_sincronizar_entrega_permissao_nova_aos_perfis_prontos_que_a_tem_no_mapa(): void
    {
        // Como no primeiro deploy desta versão: a permissão ainda não existia.
        Permission::findByName('despesas.aprovar')->delete();

        Perfis::sincronizar();

        $this->assertTrue($this->perfil(Perfis::APROVADOR)->fresh()->hasPermissionTo('despesas.aprovar'));
        $this->assertTrue($this->perfil(Perfis::ADMINISTRADOR)->fresh()->hasPermissionTo('despesas.aprovar'));
        $this->assertFalse($this->perfil(Perfis::FINANCEIRO)->fresh()->hasPermissionTo('despesas.aprovar'));
    }

    public function test_administrador_tem_sempre_todas_as_permissoes_e_nao_se_edita(): void
    {
        $administrador = $this->perfil(Perfis::ADMINISTRADOR);
        $administrador->revokePermissionTo('auditoria.ver');

        Perfis::sincronizar();
        $this->assertEqualsCanonicalizing(array_keys(Perfis::PERMISSOES), $administrador->fresh()->nomesDasPermissoes());

        $this->postJson("/dados/perfis/{$administrador->id}", ['nome' => null, 'descricao' => 'x', 'permissoes' => ['despesas.ver']])
            ->assertForbidden();

        $this->expectException(OperacaoInvalida::class);
        $administrador->definirPermissoes(['despesas.ver']);
    }

    public function test_lista_perfis_com_permissoes_usuarios_e_regras(): void
    {
        User::factory()->financeiro()->count(2)->create();

        $resposta = $this->getJson('/dados/perfis')->assertOk();

        $perfis = collect($resposta->json('perfis'))->keyBy('nome');
        $this->assertSame(Perfis::ADMINISTRADOR, $resposta->json('perfis.0.nome'));
        $this->assertTrue($perfis[Perfis::ADMINISTRADOR]['administrador']);
        $this->assertTrue($perfis[Perfis::ADMINISTRADOR]['meu']);
        $this->assertFalse($perfis[Perfis::ADMINISTRADOR]['pode']['editar']);
        $this->assertSame(2, $perfis[Perfis::FINANCEIRO]['usuarios']);
        $this->assertTrue($perfis[Perfis::FINANCEIRO]['padrao']);
        $this->assertFalse($perfis[Perfis::FINANCEIRO]['pode']['excluir']);
        $this->assertContains(Perfis::PERMISSOES['pagamentos.registrar'], $perfis[Perfis::FINANCEIRO]['rotulos']);
        $this->assertCount(count(Perfis::PERMISSOES), $resposta->json('permissoes'));
        $this->assertFalse($resposta->json('regras.exigir'));
    }

    public function test_perfis_prontos_ganham_descricao_e_aparecem_no_cadastro_de_usuario(): void
    {
        $opcoes = Perfis::opcoes();

        $this->assertSame(Perfis::ADMINISTRADOR, array_key_first($opcoes));
        $this->assertSame('Aprovador: aprova ou recusa despesas', $opcoes[Perfis::APROVADOR]);
    }

    public function test_cria_perfil_com_permissoes_e_ele_vai_para_o_cadastro_de_usuario(): void
    {
        $this->postJson('/dados/perfis', [
            'nome' => 'Financeiro aprovador',
            'descricao' => 'lança, paga e aprova o que outros lançaram',
            'permissoes' => ['despesas.ver', 'despesas.editar', 'pagamentos.registrar', 'despesas.aprovar'],
        ])->assertCreated()->assertJsonPath('pode.excluir', true);

        $perfil = $this->perfil('Financeiro aprovador');
        $this->assertSame(
            ['despesas.aprovar', 'despesas.editar', 'despesas.ver', 'pagamentos.registrar'],
            $perfil->nomesDasPermissoes(),
        );

        $this->assertContains('Financeiro aprovador', collect($this->getJson('/dados/usuarios')->json('perfis'))->pluck('id'));

        $this->postJson('/dados/usuarios', [
            'nome' => 'Pessoa Nova',
            'email' => 'pessoa.nova@unicpo.test',
            'senha' => 'SenhaInicial2026',
            'perfil' => 'Financeiro aprovador',
            'ativo' => true,
        ])->assertCreated();

        $usuario = User::firstWhere('email', 'pessoa.nova@unicpo.test');
        $this->assertTrue($usuario->can('despesas.aprovar'));
        $this->assertFalse($usuario->can('usuarios.gerenciar'));
    }

    public function test_nome_repetido_vazio_e_permissao_desconhecida_sao_recusados(): void
    {
        $this->postJson('/dados/perfis', ['nome' => Perfis::FINANCEIRO, 'permissoes' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');

        $this->postJson('/dados/perfis', ['nome' => '  ', 'permissoes' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('nome');

        $this->postJson('/dados/perfis', ['nome' => 'Novo', 'permissoes' => ['tudo.liberado']])
            ->assertUnprocessable()->assertJsonValidationErrors('permissoes.0');
    }

    public function test_editar_permissoes_vale_na_hora_e_fica_na_trilha_e_o_nome_pronto_nao_muda(): void
    {
        $financeiro = User::factory()->financeiro()->create();
        $perfil = $this->perfil(Perfis::FINANCEIRO);

        $this->assertTrue($financeiro->can('pagamentos.registrar'));

        $this->postJson("/dados/perfis/{$perfil->id}", [
            'nome' => 'Financeiro renomeado',
            'descricao' => 'lança e aprova',
            'permissoes' => ['despesas.ver', 'despesas.editar', 'despesas.aprovar'],
        ])->assertOk()->assertJsonPath('nome', Perfis::FINANCEIRO)->assertJsonPath('descricao', 'lança e aprova');

        $financeiro = $financeiro->fresh();
        $this->assertFalse($financeiro->can('pagamentos.registrar'));
        $this->assertTrue($financeiro->can('despesas.aprovar'));

        $atividade = Activity::query()->where('event', 'permissoes_alteradas')->sole();
        $this->assertTrue($atividade->causer->is($this->admin));
        $this->assertContains('Registrar pagamentos', $atividade->properties['old']['permissoes']);
        $this->assertNotContains('Registrar pagamentos', $atividade->properties['attributes']['permissoes']);
        $this->assertContains(Perfis::PERMISSOES['despesas.aprovar'], $atividade->properties['attributes']['permissoes']);
    }

    public function test_perfil_criado_na_tela_pode_ser_renomeado(): void
    {
        $perfil = Perfil::create(['name' => 'Gestor', 'guard_name' => 'web']);

        $this->postJson("/dados/perfis/{$perfil->id}", ['nome' => 'Gestor financeiro', 'descricao' => '', 'permissoes' => ['despesas.ver']])
            ->assertOk()
            ->assertJsonPath('nome', 'Gestor financeiro')
            ->assertJsonPath('descricao', null);
    }

    public function test_salvar_sem_mudar_permissoes_nao_suja_a_trilha(): void
    {
        $perfil = $this->perfil(Perfis::CONSULTA);

        $this->postJson("/dados/perfis/{$perfil->id}", [
            'nome' => null,
            'descricao' => $perfil->descricao,
            'permissoes' => $perfil->nomesDasPermissoes(),
        ])->assertOk();

        $this->assertFalse(Activity::query()->where('event', 'permissoes_alteradas')->exists());
    }

    public function test_ninguem_tira_de_si_o_acesso_a_esta_tela(): void
    {
        $perfil = Perfil::create(['name' => 'Gestor', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['usuarios.gerenciar', 'despesas.ver']);
        $gestor = User::factory()->create();
        $gestor->definirPerfil('Gestor');
        $this->actingAs($gestor);

        $this->postJson("/dados/perfis/{$perfil->id}", ['nome' => 'Gestor', 'permissoes' => ['despesas.ver']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permissoes');

        $this->assertTrue($perfil->fresh()->hasPermissionTo('usuarios.gerenciar'));
    }

    public function test_exclusao_so_de_perfil_criado_na_tela_e_sem_usuarios(): void
    {
        $vazio = Perfil::create(['name' => 'Temporário', 'guard_name' => 'web']);
        $emUso = Perfil::create(['name' => 'Em uso', 'guard_name' => 'web']);
        User::factory()->create()->definirPerfil('Em uso');

        $this->postJson('/dados/perfis/'.$this->perfil(Perfis::CONSULTA)->id.'/exclusao')->assertForbidden();
        $this->postJson("/dados/perfis/{$emUso->id}/exclusao")->assertForbidden();
        $this->postJson("/dados/perfis/{$vazio->id}/exclusao")->assertOk();

        $this->assertNull(Perfil::query()->find($vazio->id));
        $this->assertNotNull(Perfil::query()->find($emUso->id));
        $this->assertTrue(Activity::query()->where('event', 'deleted')->where('subject_type', Perfil::class)->exists());
    }

    public function test_regras_de_aprovacao_se_configuram_na_tela_de_perfis(): void
    {
        $this->postJson('/dados/regras-de-aprovacao', ['exigir' => true, 'aPartirDeCentavos' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('aPartirDeCentavos');

        $this->postJson('/dados/regras-de-aprovacao', [
            'exigir' => true,
            'aPartirDeCentavos' => 150_000,
            'incluirRecorrencias' => false,
        ])->assertOk()->assertJsonPath('liberadas', 0)->assertJsonPath('regras.aPartirDeCentavos', 150_000);

        $regras = RegrasDeAprovacao::atuais();
        $this->assertTrue($regras->exigir);
        $this->assertSame(150_000, $regras->aPartirDeCentavos);
        $this->assertFalse($regras->incluirRecorrencias);
        $this->assertTrue(Activity::query()->where('subject_type', 'App\Models\Configuracao')->exists());
    }

    public function test_desligar_a_aprovacao_libera_o_que_esperava(): void
    {
        (new RegrasDeAprovacao(true, 0, true))->salvar();
        $despesa = Despesa::factory()->create(['valor_centavos' => 50_000]);
        $this->assertSame(SituacaoAprovacao::Pendente, $despesa->fresh()->aprovacao);

        $this->postJson('/dados/regras-de-aprovacao', ['exigir' => false])
            ->assertOk()
            ->assertJsonPath('liberadas', 1)
            ->assertJsonPath('regras.exigir', false);

        $this->assertNotSame(SituacaoAprovacao::Pendente, $despesa->fresh()->aprovacao);
    }

    public function test_so_quem_gerencia_usuarios_mexe_em_perfis_e_regras(): void
    {
        $this->actingAs(User::factory()->aprovador()->create());

        $this->get('/perfis')->assertForbidden();
        $this->getJson('/dados/perfis')->assertForbidden();
        $this->postJson('/dados/perfis', ['nome' => 'X', 'permissoes' => []])->assertForbidden();
        $this->postJson('/dados/regras-de-aprovacao', ['exigir' => false])->assertForbidden();
    }

    public function test_tela_abre_e_endereco_antigo_redireciona(): void
    {
        $this->get('/perfis')
            ->assertOk()
            ->assertSee('js/perfis.js', false)
            ->assertSee('Aprovação de despesas');

        $this->get('/antigo/perfis')->assertRedirect('/perfis');
        $this->get('/antigo/perfis/novo')->assertRedirect('/perfis');
    }
}
