<?php

namespace Tests\Feature\Acesso;

use App\Enums\EventoAcesso;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Login novo (/entrar): senha, depois o código do aplicativo autenticador ou um
 * código de recuperação. Ver App\Http\Controllers\Acesso\EntrarController.
 */
class LoginTest extends TestCase
{
    private const SENHA = 'SenhaForte12345';

    private function codigoAtual(): string
    {
        return app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');
    }

    private function senha(string $email, array $extra = [])
    {
        return $this->post('/entrar', ['email' => $email, 'password' => self::SENHA, ...$extra]);
    }

    public function test_senha_e_codigo_entram_e_vao_para_as_contas_do_mes(): void
    {
        $usuario = User::factory()->consulta()->create(['email' => 'pessoa@unicpo.test']);

        $this->get('/entrar')->assertOk()->assertSee('Esqueci a senha');

        $this->senha('pessoa@unicpo.test')->assertRedirect('/entrar/codigo');
        $this->assertGuest();

        $this->get('/entrar/codigo')->assertOk()->assertSee('Verificação em duas etapas');

        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])->assertRedirect('/');

        $this->assertAuthenticatedAs($usuario);
        $this->assertDatabaseHas('auditoria_acessos', ['user_id' => $usuario->id, 'evento' => EventoAcesso::Login->value]);
        $this->get('/')->assertOk();
    }

    public function test_depois_do_login_volta_para_onde_tentava_ir(): void
    {
        User::factory()->consulta()->create(['email' => 'pessoa@unicpo.test']);

        $this->get('/recorrencias')->assertRedirect('/entrar');

        $this->senha('pessoa@unicpo.test');
        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])->assertRedirect('/recorrencias');
    }

    public function test_email_inexistente_e_senha_errada_tem_a_mesma_resposta(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->post('/entrar', ['email' => 'pessoa@unicpo.test', 'password' => 'errada-errada'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post('/entrar', ['email' => 'ninguem@unicpo.test', 'password' => 'errada-errada'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertNull(session('login.pendente'));
    }

    public function test_codigo_errado_nao_entra_e_registra_a_falha(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->senha('pessoa@unicpo.test');
        $this->post('/entrar/codigo', ['codigo' => '000000'])->assertSessionHasErrors('codigo');

        $this->assertGuest();
        $this->assertDatabaseHas('auditoria_acessos', ['user_id' => $usuario->id, 'evento' => EventoAcesso::LoginFalhou->value]);
    }

    public function test_o_mesmo_codigo_nao_vale_duas_vezes(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $codigo = $this->codigoAtual();

        $this->senha('pessoa@unicpo.test');
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertRedirect('/');
        $this->post('/sair');

        $this->senha('pessoa@unicpo.test');
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_excesso_de_codigos_errados_bloqueia_e_registra(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $this->senha('pessoa@unicpo.test');

        foreach (range(1, 5) as $tentativa) {
            $this->post('/entrar/codigo', ['codigo' => '000000']);
        }

        // Nem o código certo passa enquanto durar o bloqueio.
        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])
            ->assertSessionHasErrors(['codigo']);

        $this->assertGuest();
        $this->assertDatabaseHas('auditoria_acessos', ['user_id' => $usuario->id, 'evento' => EventoAcesso::Bloqueio->value]);
    }

    public function test_codigo_de_recuperacao_entra_uma_vez_so(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        app(AppAuthentication::class)->saveRecoveryCodes($usuario, ['primeiro-codigo', 'segundo-codigo']);

        $this->senha('pessoa@unicpo.test');
        $this->get('/entrar/codigo?recuperacao=1')->assertOk()->assertSee('Código de recuperação');
        $this->post('/entrar/codigo', ['codigo' => 'primeiro-codigo', 'recuperacao' => 1])->assertRedirect('/');
        $this->assertAuthenticatedAs($usuario);
        $this->assertCount(1, $usuario->fresh()->getAppAuthenticationRecoveryCodes());

        $this->post('/sair');
        $this->senha('pessoa@unicpo.test');
        $this->post('/entrar/codigo', ['codigo' => 'primeiro-codigo', 'recuperacao' => 1])->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_senha_trocada_durante_o_codigo_cancela_o_login(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $this->senha('pessoa@unicpo.test');

        $usuario->update(['password' => 'OutraSenhaForte987']);

        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])
            ->assertRedirect('/entrar')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_usuario_desativado_durante_o_codigo_nao_entra(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $this->senha('pessoa@unicpo.test');

        $usuario->update(['ativo' => false]);

        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])->assertRedirect('/entrar');
        $this->assertGuest();
    }

    public function test_codigo_sem_passar_pela_senha_ou_depois_do_prazo_volta_ao_login(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->get('/entrar/codigo')->assertRedirect('/entrar');
        $this->post('/entrar/codigo', ['codigo' => '123456'])->assertRedirect('/entrar');

        $this->senha('pessoa@unicpo.test');
        $this->travel(6)->minutes();

        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])->assertRedirect('/entrar');
        $this->assertGuest();
    }

    public function test_sem_2fa_entra_com_a_senha_e_vai_configurar(): void
    {
        $usuario = User::factory()->semDoisFatores()->create(['email' => 'novo@unicpo.test']);

        $this->senha('novo@unicpo.test')->assertRedirect('/');

        $this->assertAuthenticatedAs($usuario);
        $this->get('/')->assertRedirect('/configurar-2fa');
        $this->getJson('/dados/cadastros')->assertForbidden();
    }

    public function test_manter_conectado_grava_o_cookie(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->senha('pessoa@unicpo.test', ['lembrar' => '1']);

        $this->post('/entrar/codigo', ['codigo' => $this->codigoAtual()])
            ->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_sair_encerra_a_sessao_e_registra(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->post('/sair')->assertRedirect('/entrar');

        $this->assertGuest();
        $this->assertDatabaseHas('auditoria_acessos', ['user_id' => $usuario->id, 'evento' => EventoAcesso::Logout->value]);
    }

    public function test_sair_pelas_telas_antigas_volta_ao_login_novo(): void
    {
        $this->actingAs(User::factory()->create())->post('/antigo/logout')->assertRedirect('/entrar');
        $this->assertGuest();
    }

    public function test_quem_ja_entrou_nao_ve_o_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/entrar')->assertRedirect('/');
    }

    public function test_enderecos_do_login_antigo_levam_ao_novo(): void
    {
        $this->get('/antigo/login')->assertRedirect('/entrar');
        $this->get('/antigo/password-reset/request')->assertRedirect('/esqueci-a-senha');
        $this->get('/antigo/password-reset/reset?token=abc&email=pessoa%40unicpo.test')
            ->assertRedirect('/redefinir-senha/abc?email=pessoa%40unicpo.test');
    }
}
