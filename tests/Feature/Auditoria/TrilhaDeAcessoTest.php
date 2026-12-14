<?php

namespace Tests\Feature\Auditoria;

use App\Enums\EventoAcesso;
use App\Exceptions\AuditoriaImutavel;
use App\Filament\Pages\Auth\Login;
use App\Models\AuditoriaAcesso;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class TrilhaDeAcessoTest extends TestCase
{
    public function test_login_fica_registrado_e_atualiza_ultimo_acesso(): void
    {
        $usuario = User::factory()->create();

        Auth::login($usuario);

        $this->assertDatabaseHas('auditoria_acessos', [
            'user_id' => $usuario->id,
            'evento' => EventoAcesso::Login->value,
        ]);
        $this->assertNotNull($usuario->fresh()->ultimo_acesso_em);
    }

    public function test_senha_errada_registra_falha_com_o_email_digitado(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'pessoa@unicpo.test', 'password' => 'errada-errada'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $registro = AuditoriaAcesso::sole();
        $this->assertSame(EventoAcesso::LoginFalhou, $registro->evento);
        $this->assertNotNull($registro->user_id);
    }

    public function test_email_inexistente_registra_falha_sem_usuario(): void
    {
        Livewire::test(Login::class)
            ->fillForm(['email' => 'ninguem@unicpo.test', 'password' => 'qualquer-coisa'])
            ->call('authenticate');

        $this->assertDatabaseHas('auditoria_acessos', [
            'user_id' => null,
            'email_tentado' => 'ninguem@unicpo.test',
            'evento' => EventoAcesso::LoginFalhou->value,
        ]);
    }

    public function test_excesso_de_tentativas_registra_bloqueio(): void
    {
        $tela = Livewire::test(Login::class)
            ->fillForm(['email' => 'alvo@unicpo.test', 'password' => 'chute-errado']);

        foreach (range(1, 6) as $tentativa) {
            $tela->call('authenticate');
        }

        $this->assertDatabaseHas('auditoria_acessos', [
            'evento' => EventoAcesso::Bloqueio->value,
            'email_tentado' => 'alvo@unicpo.test',
        ]);
    }

    public function test_logout_registra_o_ip_real_vindo_do_proxy(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.9')
            ->post('/antigo/logout')
            ->assertRedirect();

        $this->assertDatabaseHas('auditoria_acessos', [
            'user_id' => $usuario->id,
            'evento' => EventoAcesso::Logout->value,
            'ip' => '203.0.113.9',
        ]);
    }

    public function test_registro_de_acesso_nao_pode_ser_alterado(): void
    {
        $registro = AuditoriaAcesso::registrar(EventoAcesso::Login, User::factory()->create());

        $this->expectException(AuditoriaImutavel::class);

        $registro->update(['ip' => '1.2.3.4']);
    }

    public function test_registro_de_acesso_nao_pode_ser_apagado(): void
    {
        $registro = AuditoriaAcesso::registrar(EventoAcesso::Login, User::factory()->create());

        $this->expectException(AuditoriaImutavel::class);

        $registro->delete();
    }
}
