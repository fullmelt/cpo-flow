<?php

namespace Tests\Feature\Acesso;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class MinhaContaTest extends TestCase
{
    private const SENHA = 'SenhaForte12345';

    public function test_mostra_dados_perfil_e_2fa_e_o_menu_leva_ate_ela(): void
    {
        $usuario = User::factory()->financeiro()->create(['name' => 'Bruna Lima']);
        app(AppAuthentication::class)->saveRecoveryCodes($usuario, ['a-a', 'b-b', 'c-c']);

        $this->actingAs($usuario)->get('/minha-conta')
            ->assertOk()
            ->assertSee('Bruna Lima')
            ->assertSee('Perfil Financeiro')
            ->assertSee('3 códigos de recuperação restantes');

        $this->get('/')->assertSee('href="'.route('conta').'"', escape: false)->assertSee('action="'.route('sair').'"', escape: false);
    }

    public function test_troca_o_nome_sem_senha_e_o_email_so_com_a_senha_atual(): void
    {
        $usuario = User::factory()->create(['name' => 'Antigo', 'email' => 'antigo@unicpo.test']);
        $this->actingAs($usuario);

        $this->post('/minha-conta', ['name' => 'Nome Novo', 'email' => 'antigo@unicpo.test'])->assertRedirect('/minha-conta');
        $this->assertSame('Nome Novo', $usuario->fresh()->name);

        $this->post('/minha-conta', ['name' => 'Nome Novo', 'email' => 'novo@unicpo.test'])->assertSessionHasErrorsIn('dados', 'senha_atual');
        $this->post('/minha-conta', ['name' => 'Nome Novo', 'email' => 'novo@unicpo.test', 'senha_atual' => 'errada'])->assertSessionHasErrorsIn('dados', 'senha_atual');
        $this->assertSame('antigo@unicpo.test', $usuario->fresh()->email);

        $this->post('/minha-conta', ['name' => 'Nome Novo', 'email' => 'novo@unicpo.test', 'senha_atual' => self::SENHA])->assertSessionHasNoErrors();
        $this->assertSame('novo@unicpo.test', $usuario->fresh()->email);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $usuario->id, 'event' => 'updated', 'log_name' => 'usuarios']);
    }

    public function test_email_de_outra_pessoa_nao_pode(): void
    {
        User::factory()->create(['email' => 'ocupado@unicpo.test']);
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->post('/minha-conta', ['name' => 'X', 'email' => 'ocupado@unicpo.test', 'senha_atual' => self::SENHA])
            ->assertSessionHasErrorsIn('dados', 'email');
    }

    public function test_troca_a_senha_e_continua_conectado_neste_aparelho(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario);

        $this->post('/minha-conta/senha', ['senha_atual' => 'errada', 'password' => 'SenhaNovaForte2027', 'password_confirmation' => 'SenhaNovaForte2027'])
            ->assertSessionHasErrorsIn('senha', 'senha_atual');
        $this->post('/minha-conta/senha', ['senha_atual' => self::SENHA, 'password' => self::SENHA, 'password_confirmation' => self::SENHA])
            ->assertSessionHasErrorsIn('senha', 'password');

        $this->post('/minha-conta/senha', ['senha_atual' => self::SENHA, 'password' => 'SenhaNovaForte2027', 'password_confirmation' => 'SenhaNovaForte2027'])
            ->assertRedirect('/minha-conta')
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('SenhaNovaForte2027', $usuario->fresh()->password));
        $this->get('/minha-conta')->assertOk();
        $this->assertDatabaseHas('activity_log', ['subject_id' => $usuario->id, 'event' => 'senha_alterada']);
    }

    public function test_gera_novos_codigos_de_recuperacao_com_a_senha(): void
    {
        $usuario = User::factory()->create();
        app(AppAuthentication::class)->saveRecoveryCodes($usuario, ['codigo-antigo']);
        $this->actingAs($usuario);

        $this->post('/minha-conta/codigos-de-recuperacao', ['senha_atual' => 'errada'])->assertSessionHasErrorsIn('codigos', 'senha_atual');

        $this->post('/minha-conta/codigos-de-recuperacao', ['senha_atual' => self::SENHA])->assertRedirect('/codigos-de-recuperacao');
        $this->get('/codigos-de-recuperacao')->assertOk();

        $codigos = $usuario->fresh()->getAppAuthenticationRecoveryCodes();
        $this->assertCount(8, $codigos);
        $this->assertFalse(collect($codigos)->contains(fn ($hash) => Hash::check('codigo-antigo', $hash)));
        $this->assertDatabaseHas('activity_log', ['subject_id' => $usuario->id, 'event' => 'codigos_recuperacao_gerados']);
    }

    public function test_trocar_de_aplicativo_pede_senha_e_codigo_atual(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario);

        $this->post('/minha-conta/trocar-aplicativo', ['senha_atual' => self::SENHA, 'codigo' => '000000'])
            ->assertSessionHasErrorsIn('aplicativo', 'codigo');
        $this->assertNotNull($usuario->fresh()->app_authentication_secret);

        $this->post('/minha-conta/trocar-aplicativo', [
            'senha_atual' => self::SENHA,
            'codigo' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP'),
        ])->assertRedirect('/configurar-2fa');

        $this->assertNull($usuario->fresh()->app_authentication_secret);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $usuario->id, 'event' => '2fa_redefinido']);
        $this->get('/')->assertRedirect('/configurar-2fa');
    }

    public function test_sem_o_celular_troca_de_aplicativo_com_um_codigo_de_recuperacao(): void
    {
        $usuario = User::factory()->create();
        app(AppAuthentication::class)->saveRecoveryCodes($usuario, ['codigo-guardado', 'outro-codigo']);
        $this->actingAs($usuario);

        $this->post('/minha-conta/trocar-aplicativo', ['senha_atual' => self::SENHA, 'codigo' => 'codigo-errado'])
            ->assertSessionHasErrorsIn('aplicativo', 'codigo');

        $this->post('/minha-conta/trocar-aplicativo', ['senha_atual' => self::SENHA, 'codigo' => 'codigo-guardado'])
            ->assertRedirect('/configurar-2fa');

        $this->assertNull($usuario->fresh()->app_authentication_secret);
    }

    public function test_confirmacoes_de_senha_tem_limite(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 5) as $tentativa) {
            $this->post('/minha-conta/codigos-de-recuperacao', ['senha_atual' => 'chute-'.$tentativa]);
        }

        $this->post('/minha-conta/codigos-de-recuperacao', ['senha_atual' => self::SENHA])
            ->assertSessionHasErrorsIn('codigos', 'senha_atual');
    }

    public function test_sem_login_vai_para_o_login(): void
    {
        $this->get('/minha-conta')->assertRedirect('/entrar');
        $this->post('/minha-conta/senha')->assertRedirect('/entrar');
    }
}
