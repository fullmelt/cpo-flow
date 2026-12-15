<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Support\Perfis;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GestaoDeUsuariosTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->administrador()->create(['name' => 'Ana Admin']);
        $this->actingAs($this->admin);
    }

    /**
     * @return array<string, mixed>
     */
    private function dados(array $mudancas = []): array
    {
        return [
            'nome' => 'Nova Pessoa',
            'email' => 'Nova.Pessoa@Unicpo.TEST',
            'senha' => 'SenhaInicial2026',
            'perfil' => Perfis::FINANCEIRO,
            'ativo' => true,
            ...$mudancas,
        ];
    }

    public function test_lista_usuarios_com_perfil_2fa_e_ultimo_acesso(): void
    {
        $pendente = User::factory()->semDoisFatores()->consulta()->create(['name' => 'Bruno Pendente']);

        $resposta = $this->getJson('/dados/usuarios')->assertOk();

        $usuarios = collect($resposta->json('usuarios'))->keyBy('id');
        $this->assertSame(['Ana Admin', 'Bruno Pendente'], $usuarios->pluck('nome')->values()->all());
        $this->assertTrue($usuarios[$this->admin->id]['eu']);
        $this->assertSame(Perfis::ADMINISTRADOR, $usuarios[$this->admin->id]['perfil']);
        $this->assertTrue($usuarios[$this->admin->id]['doisFatores']);
        $this->assertFalse($usuarios[$pendente->id]['doisFatores']);
        $this->assertNull($usuarios[$pendente->id]['ultimoAcesso']);
        $this->assertSame(Perfis::ADMINISTRADOR, $resposta->json('perfis.0.id'));
        $this->assertArrayNotHasKey('password', $usuarios[$pendente->id]);
    }

    public function test_administrador_cria_usuario_com_perfil(): void
    {
        $this->postJson('/dados/usuarios', $this->dados())
            ->assertCreated()
            ->assertJsonPath('email', 'nova.pessoa@unicpo.test')
            ->assertJsonPath('perfil', Perfis::FINANCEIRO)
            ->assertJsonPath('doisFatores', false);

        $usuario = User::firstWhere('email', 'nova.pessoa@unicpo.test');

        $this->assertTrue($usuario->hasRole(Perfis::FINANCEIRO));
        $this->assertTrue(Hash::check('SenhaInicial2026', $usuario->password));
        $this->assertNull($usuario->app_authentication_secret);
    }

    public function test_senha_fraca_email_repetido_e_perfil_inexistente_sao_recusados(): void
    {
        $this->postJson('/dados/usuarios', $this->dados(['senha' => 'curta']))
            ->assertUnprocessable()->assertJsonValidationErrors('senha');

        $this->postJson('/dados/usuarios', $this->dados(['senha' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('senha');

        $this->postJson('/dados/usuarios', $this->dados(['email' => mb_strtoupper($this->admin->email)]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/dados/usuarios', $this->dados(['perfil' => 'Inventado']))
            ->assertUnprocessable()->assertJsonValidationErrors('perfil');
    }

    public function test_editar_sem_senha_mantem_a_atual_e_troca_o_perfil(): void
    {
        $usuario = User::factory()->consulta()->create();
        $hashAnterior = $usuario->password;

        $this->postJson("/dados/usuarios/{$usuario->id}", $this->dados([
            'email' => $usuario->email,
            'senha' => null,
            'perfil' => Perfis::FINANCEIRO,
        ]))->assertOk()->assertJsonPath('perfil', Perfis::FINANCEIRO);

        $usuario->refresh();
        $this->assertSame($hashAnterior, $usuario->password);
        $this->assertTrue($usuario->hasRole(Perfis::FINANCEIRO));
        $this->assertDatabaseHas('activity_log', ['event' => 'perfil_alterado', 'subject_id' => $usuario->id]);
    }

    public function test_editar_com_senha_troca_e_desativar_vale(): void
    {
        $usuario = User::factory()->consulta()->create();

        $this->postJson("/dados/usuarios/{$usuario->id}", $this->dados([
            'email' => $usuario->email,
            'senha' => 'OutraSenhaForte2027',
            'perfil' => Perfis::CONSULTA,
            'ativo' => false,
        ]))->assertOk()->assertJsonPath('ativo', false);

        $usuario->refresh();
        $this->assertTrue(Hash::check('OutraSenhaForte2027', $usuario->password));
        $this->assertFalse($usuario->ativo);
    }

    public function test_administrador_nao_tira_o_proprio_perfil_nem_se_desativa(): void
    {
        $this->postJson("/dados/usuarios/{$this->admin->id}", $this->dados([
            'nome' => 'Ana Renomeada',
            'email' => $this->admin->email,
            'senha' => null,
            'perfil' => Perfis::CONSULTA,
            'ativo' => false,
        ]))->assertOk()->assertJsonPath('nome', 'Ana Renomeada');

        $this->admin->refresh();
        $this->assertTrue($this->admin->ativo);
        $this->assertTrue($this->admin->hasRole(Perfis::ADMINISTRADOR));
    }

    public function test_redefinir_2fa_limpa_segredo_e_codigos(): void
    {
        $usuario = User::factory()->create();
        $usuario->saveAppAuthenticationRecoveryCodes(['codigo-1', 'codigo-2']);

        $this->postJson("/dados/usuarios/{$usuario->id}/redefinicao-2fa")
            ->assertOk()
            ->assertJsonPath('doisFatores', false);

        $usuario->refresh();
        $this->assertNull($usuario->app_authentication_secret);
        $this->assertNull($usuario->app_authentication_recovery_codes);
        $this->assertDatabaseHas('activity_log', ['event' => '2fa_redefinido', 'subject_id' => $usuario->id]);

        $this->postJson("/dados/usuarios/{$usuario->id}/redefinicao-2fa")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este usuário ainda não configurou o 2FA.');
    }

    public function test_nao_existe_exclusao_de_usuario(): void
    {
        $usuario = User::factory()->create();

        $this->assertFalse($this->admin->can('delete', $usuario));
        $this->deleteJson("/dados/usuarios/{$usuario->id}")->assertStatus(405);
    }

    public function test_so_quem_gerencia_usuarios_mexe_neles(): void
    {
        $alvo = User::factory()->consulta()->create();
        $this->actingAs(User::factory()->financeiro()->create());

        $this->get('/usuarios')->assertForbidden();
        $this->getJson('/dados/usuarios')->assertForbidden();
        $this->postJson('/dados/usuarios', $this->dados())->assertForbidden();
        $this->postJson("/dados/usuarios/{$alvo->id}", $this->dados(['email' => $alvo->email]))->assertForbidden();
        $this->postJson("/dados/usuarios/{$alvo->id}/redefinicao-2fa")->assertForbidden();
    }

    public function test_tela_abre_e_endereco_antigo_redireciona(): void
    {
        $this->get('/usuarios')
            ->assertOk()
            ->assertSee('js/usuarios.js', false)
            ->assertSee(route('perfis'), false);

        $this->get('/antigo/usuarios')->assertRedirect('/usuarios');
        $this->get("/antigo/usuarios/{$this->admin->id}/editar")->assertRedirect('/usuarios');
    }
}
