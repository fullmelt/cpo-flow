<?php

namespace Tests\Feature\Acesso;

use App\Enums\EventoAcesso;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EsqueciASenhaTest extends TestCase
{
    private const AVISO = 'Se o e-mail estiver cadastrado';

    public function test_envia_o_link_da_tela_nova_para_quem_esta_ativo(): void
    {
        Notification::fake();
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->get('/esqueci-a-senha')->assertOk();
        $this->post('/esqueci-a-senha', ['email' => 'pessoa@unicpo.test'])
            ->assertSessionHas('status', fn (string $aviso) => str_contains($aviso, self::AVISO));

        Notification::assertSentTo($usuario, ResetPassword::class, function (ResetPassword $aviso) use ($usuario) {
            return str_contains($aviso->toMail($usuario)->actionUrl, '/redefinir-senha/');
        });
    }

    public function test_email_desconhecido_ou_desativado_tem_a_mesma_resposta_e_nada_e_enviado(): void
    {
        Notification::fake();
        User::factory()->inativo()->create(['email' => 'saiu@unicpo.test']);

        foreach (['ninguem@unicpo.test', 'saiu@unicpo.test'] as $email) {
            $this->post('/esqueci-a-senha', ['email' => $email])
                ->assertSessionHas('status', fn (string $aviso) => str_contains($aviso, self::AVISO));
        }

        Notification::assertNothingSent();
    }

    public function test_pedidos_demais_sao_barrados(): void
    {
        Notification::fake();

        foreach (range(1, 3) as $pedido) {
            $this->post('/esqueci-a-senha', ['email' => "p{$pedido}@unicpo.test"])->assertSessionHasNoErrors();
        }

        $this->post('/esqueci-a-senha', ['email' => 'p4@unicpo.test'])->assertSessionHasErrors('email');
    }

    public function test_redefine_com_o_link_e_registra_na_trilha(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $token = Password::broker()->createToken($usuario);

        $this->get("/redefinir-senha/{$token}?email=pessoa@unicpo.test")->assertOk()->assertSee('pessoa@unicpo.test');

        $this->post('/redefinir-senha', [
            'token' => $token,
            'email' => 'pessoa@unicpo.test',
            'password' => 'SenhaNovaForte2027',
            'password_confirmation' => 'SenhaNovaForte2027',
        ])->assertRedirect('/entrar')->assertSessionHas('status');

        $this->assertTrue(Hash::check('SenhaNovaForte2027', $usuario->fresh()->password));
        $this->assertDatabaseHas('auditoria_acessos', ['user_id' => $usuario->id, 'evento' => EventoAcesso::SenhaRedefinida->value]);
        $this->assertGuest();
    }

    public function test_token_invalido_ou_senha_fraca_nao_trocam(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $hash = $usuario->password;

        $this->post('/redefinir-senha', [
            'token' => 'token-inventado',
            'email' => 'pessoa@unicpo.test',
            'password' => 'SenhaNovaForte2027',
            'password_confirmation' => 'SenhaNovaForte2027',
        ])->assertSessionHasErrors('email');

        $this->post('/redefinir-senha', [
            'token' => Password::broker()->createToken($usuario),
            'email' => 'pessoa@unicpo.test',
            'password' => 'curta',
            'password_confirmation' => 'curta',
        ])->assertSessionHasErrors('password');

        $this->assertSame($hash, $usuario->fresh()->password);
    }
}
