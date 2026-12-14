<?php

namespace Tests\Feature\Usuarios;

use App\Aprovacao\RegrasDeAprovacao;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Perfis\Pages\CreatePerfil;
use App\Filament\Resources\Perfis\Pages\EditPerfil;
use App\Filament\Resources\Perfis\Pages\ListPerfis;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Perfil;
use App\Models\User;
use App\Support\Perfis;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;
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

        $this->expectException(OperacaoInvalida::class);
        $administrador->definirPermissoes(['despesas.ver']);
    }

    public function test_perfis_prontos_ganham_descricao_e_aparecem_no_cadastro_de_usuario(): void
    {
        $opcoes = Perfis::opcoes();

        $this->assertSame(Perfis::ADMINISTRADOR, array_key_first($opcoes));
        $this->assertSame('Aprovador: aprova ou recusa despesas', $opcoes[Perfis::APROVADOR]);
    }

    public function test_cria_perfil_com_permissoes_e_ele_vai_para_o_cadastro_de_usuario(): void
    {
        Livewire::test(CreatePerfil::class)
            ->fillForm([
                'name' => 'Financeiro aprovador',
                'descricao' => 'lança, paga e aprova o que outros lançaram',
                'permissoes' => ['despesas.ver', 'despesas.editar', 'pagamentos.registrar', 'despesas.aprovar'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $perfil = $this->perfil('Financeiro aprovador');
        $this->assertSame(
            ['despesas.aprovar', 'despesas.editar', 'despesas.ver', 'pagamentos.registrar'],
            $perfil->nomesDasPermissoes(),
        );

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Pessoa Nova',
                'email' => 'pessoa.nova@unicpo.test',
                'password' => 'SenhaInicial2026',
                'perfil' => 'Financeiro aprovador',
                'ativo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $usuario = User::firstWhere('email', 'pessoa.nova@unicpo.test');
        $this->assertTrue($usuario->can('despesas.aprovar'));
        $this->assertFalse($usuario->can('usuarios.gerenciar'));
    }

    public function test_nome_repetido_e_recusado(): void
    {
        Livewire::test(CreatePerfil::class)
            ->fillForm(['name' => Perfis::FINANCEIRO])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);
    }

    public function test_editar_permissoes_vale_na_hora_e_fica_na_trilha(): void
    {
        $financeiro = User::factory()->financeiro()->create();
        $perfil = $this->perfil(Perfis::FINANCEIRO);

        $this->assertTrue($financeiro->can('pagamentos.registrar'));

        Livewire::test(EditPerfil::class, ['record' => $perfil->getRouteKey()])
            ->assertFormSet(['permissoes' => $perfil->nomesDasPermissoes()])
            ->assertFormFieldIsDisabled('name')
            ->fillForm(['permissoes' => ['despesas.ver', 'despesas.editar', 'despesas.aprovar']])
            ->call('save')
            ->assertHasNoFormErrors();

        $financeiro = $financeiro->fresh();
        $this->assertFalse($financeiro->can('pagamentos.registrar'));
        $this->assertTrue($financeiro->can('despesas.aprovar'));

        $atividade = Activity::query()->where('event', 'permissoes_alteradas')->sole();
        $this->assertTrue($atividade->causer->is($this->admin));
        $this->assertContains('Registrar pagamentos', $atividade->properties['old']['permissoes']);
        $this->assertNotContains('Registrar pagamentos', $atividade->properties['attributes']['permissoes']);
        $this->assertContains(Perfis::PERMISSOES['despesas.aprovar'], $atividade->properties['attributes']['permissoes']);
    }

    public function test_salvar_sem_mudar_permissoes_nao_suja_a_trilha(): void
    {
        $perfil = $this->perfil(Perfis::CONSULTA);

        Livewire::test(EditPerfil::class, ['record' => $perfil->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(Activity::query()->where('event', 'permissoes_alteradas')->exists());
    }

    public function test_ninguem_tira_de_si_o_acesso_a_esta_tela(): void
    {
        $perfil = Perfil::create(['name' => 'Gestor', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['usuarios.gerenciar', 'despesas.ver']);
        $gestor = User::factory()->create();
        $gestor->definirPerfil('Gestor');
        $this->actingAs($gestor);

        Livewire::test(EditPerfil::class, ['record' => $perfil->getRouteKey()])
            ->fillForm(['permissoes' => ['despesas.ver']])
            ->call('save');

        $this->assertTrue($perfil->fresh()->hasPermissionTo('usuarios.gerenciar'));
    }

    public function test_administrador_nao_abre_para_edicao(): void
    {
        $this->get('/antigo/perfis/'.$this->perfil(Perfis::ADMINISTRADOR)->id.'/editar')->assertForbidden();
    }

    public function test_exclusao_so_de_perfil_criado_na_tela_e_sem_usuarios(): void
    {
        $vazio = Perfil::create(['name' => 'Temporário', 'guard_name' => 'web']);
        $emUso = Perfil::create(['name' => 'Em uso', 'guard_name' => 'web']);
        User::factory()->create()->definirPerfil('Em uso');

        $this->assertFalse($this->admin->can('delete', $this->perfil(Perfis::CONSULTA)));
        $this->assertFalse($this->admin->can('delete', $emUso));
        $this->assertTrue($this->admin->can('delete', $vazio));

        Livewire::test(EditPerfil::class, ['record' => $vazio->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertNull(Perfil::query()->find($vazio->id));
        $this->assertTrue(Activity::query()->where('event', 'deleted')->where('subject_type', Perfil::class)->exists());
    }

    public function test_regras_de_aprovacao_se_configuram_na_lista_de_perfis(): void
    {
        Livewire::test(ListPerfis::class)
            ->assertActionVisible('regrasDeAprovacao')
            ->callAction('regrasDeAprovacao', data: [
                'exigir' => true,
                'a_partir_de_centavos' => '1.500,00',
                'incluir_recorrencias' => false,
            ])
            ->assertHasNoActionErrors();

        $regras = RegrasDeAprovacao::atuais();
        $this->assertTrue($regras->exigir);
        $this->assertSame(150_000, $regras->aPartirDeCentavos);
        $this->assertFalse($regras->incluirRecorrencias);
        $this->assertTrue(Activity::query()->where('subject_type', 'App\Models\Configuracao')->exists());
    }
}
