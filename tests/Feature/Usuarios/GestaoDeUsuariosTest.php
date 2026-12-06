<?php

namespace Tests\Feature\Usuarios;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use App\Support\Perfis;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class GestaoDeUsuariosTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->administrador()->create();
        $this->actingAs($this->admin);
    }

    public function test_administrador_cria_usuario_com_perfil(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Nova Pessoa',
                'email' => 'Nova.Pessoa@Unicpo.TEST',
                'password' => 'SenhaInicial2026',
                'perfil' => Perfis::FINANCEIRO,
                'ativo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $usuario = User::firstWhere('email', 'nova.pessoa@unicpo.test');

        $this->assertNotNull($usuario);
        $this->assertTrue($usuario->hasRole(Perfis::FINANCEIRO));
        $this->assertTrue(Hash::check('SenhaInicial2026', $usuario->password));
        $this->assertNull($usuario->app_authentication_secret);
    }

    public function test_senha_fraca_e_recusada(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Nova Pessoa',
                'email' => 'nova@unicpo.test',
                'password' => 'curta',
                'perfil' => Perfis::CONSULTA,
            ])
            ->call('create')
            ->assertHasFormErrors(['password']);
    }

    public function test_editar_sem_senha_mantem_a_atual_e_troca_o_perfil(): void
    {
        $usuario = User::factory()->consulta()->create();
        $hashAnterior = $usuario->password;

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->assertFormSet(['perfil' => Perfis::CONSULTA])
            ->fillForm(['perfil' => Perfis::FINANCEIRO, 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $usuario->refresh();
        $this->assertSame($hashAnterior, $usuario->password);
        $this->assertTrue($usuario->hasRole(Perfis::FINANCEIRO));
    }

    public function test_administrador_nao_tira_o_proprio_perfil_nem_se_desativa(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->assertFormFieldDisabled('perfil')
            ->assertFormFieldDisabled('ativo');
    }

    public function test_nao_existe_exclusao_de_usuario(): void
    {
        $usuario = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->assertActionDoesNotExist(DeleteAction::class);
    }

    public function test_redefinir_2fa_limpa_segredo_e_codigos(): void
    {
        $usuario = User::factory()->create();
        $usuario->saveAppAuthenticationRecoveryCodes(['codigo-1', 'codigo-2']);

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->callAction('redefinir2fa');

        $usuario->refresh();
        $this->assertNull($usuario->app_authentication_secret);
        $this->assertNull($usuario->app_authentication_recovery_codes);
        $this->assertDatabaseHas('activity_log', ['event' => '2fa_redefinido', 'subject_id' => $usuario->id]);
    }
}
