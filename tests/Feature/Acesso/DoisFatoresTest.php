<?php

namespace Tests\Feature\Acesso;

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Configuração obrigatória do aplicativo autenticador (/configurar-2fa) e a tela
 * que mostra os códigos de recuperação uma vez só.
 */
class DoisFatoresTest extends TestCase
{
    public function test_quem_nao_tem_2fa_ve_o_qr_code_e_ele_nao_muda_ao_recarregar(): void
    {
        $this->actingAs(User::factory()->semDoisFatores()->create());

        $this->get('/configurar-2fa')->assertOk()->assertSee('data:image', escape: false)->assertSee('Ativar');
        $segredo = session('dois-fatores.segredo');

        $this->get('/configurar-2fa')->assertOk()->assertSee(trim(chunk_split($segredo, 4, ' ')));
        $this->assertSame($segredo, session('dois-fatores.segredo'));
    }

    public function test_codigo_ou_senha_errados_nao_ativam(): void
    {
        $usuario = User::factory()->semDoisFatores()->create();
        $this->actingAs($usuario)->get('/configurar-2fa');
        $codigo = app(Google2FA::class)->getCurrentOtp(session('dois-fatores.segredo'));

        $this->post('/configurar-2fa', ['codigo' => '000000', 'password' => 'SenhaForte12345'])->assertSessionHasErrors('codigo');
        $this->post('/configurar-2fa', ['codigo' => $codigo, 'password' => 'senha-errada'])->assertSessionHasErrors('password');

        $this->assertNull($usuario->fresh()->app_authentication_secret);
    }

    public function test_ativa_e_mostra_os_codigos_de_recuperacao_uma_vez(): void
    {
        $usuario = User::factory()->consulta()->semDoisFatores()->create();
        $this->actingAs($usuario)->get('/configurar-2fa');
        $segredo = session('dois-fatores.segredo');

        $this->post('/configurar-2fa', [
            'codigo' => app(Google2FA::class)->getCurrentOtp($segredo),
            'password' => 'SenhaForte12345',
        ])->assertRedirect('/codigos-de-recuperacao');

        $pagina = $this->get('/codigos-de-recuperacao')->assertOk()->assertSee('Guarde os códigos de recuperação');
        $this->assertSame(8, substr_count($pagina->getContent(), '<li><code>'));

        $usuario->refresh();
        $this->assertSame($segredo, $usuario->app_authentication_secret);
        $this->assertCount(8, $usuario->getAppAuthenticationRecoveryCodes());
        $this->assertNull(session('dois-fatores.segredo'));
        $this->assertDatabaseHas('activity_log', ['event' => '2fa_configurado', 'subject_id' => $usuario->id]);

        // Recarregar não mostra de novo; e o sistema já abre.
        $this->get('/codigos-de-recuperacao')->assertRedirect('/minha-conta');
        $this->get('/')->assertOk();
    }

    public function test_quem_ja_tem_2fa_nao_troca_o_segredo_por_esta_tela(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario);

        $this->get('/configurar-2fa')->assertRedirect('/');
        $this->post('/configurar-2fa', ['codigo' => '123456', 'password' => 'SenhaForte12345'])->assertRedirect('/');

        $this->assertSame('JBSWY3DPEHPK3PXP', $usuario->fresh()->app_authentication_secret);
    }

    public function test_sem_login_vai_para_o_login(): void
    {
        $this->get('/configurar-2fa')->assertRedirect('/entrar');
    }
}
