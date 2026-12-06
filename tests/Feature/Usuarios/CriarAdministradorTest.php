<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Support\Perfis;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CriarAdministradorTest extends TestCase
{
    public function test_cria_administrador(): void
    {
        $this->artisan('cpo:criar-admin', [
            '--nome' => 'Primeira Pessoa',
            '--email' => 'Admin@Unicpo.test',
            '--senha' => 'SenhaForte12345',
        ])->assertSuccessful();

        $usuario = User::firstWhere('email', 'admin@unicpo.test');
        $this->assertTrue($usuario->hasRole(Perfis::ADMINISTRADOR));
        $this->assertTrue($usuario->ativo);
    }

    public function test_email_existente_tem_senha_e_perfil_redefinidos(): void
    {
        $usuario = User::factory()->consulta()->inativo()->create(['email' => 'admin@unicpo.test']);

        $this->artisan('cpo:criar-admin', [
            '--nome' => 'Primeira Pessoa',
            '--email' => 'admin@unicpo.test',
            '--senha' => 'NovaSenhaForte123',
        ])->assertSuccessful();

        $usuario->refresh();
        $this->assertTrue(Hash::check('NovaSenhaForte123', $usuario->password));
        $this->assertTrue($usuario->hasRole(Perfis::ADMINISTRADOR));
        $this->assertFalse($usuario->hasRole(Perfis::CONSULTA));
        $this->assertTrue($usuario->ativo);
        $this->assertSame(1, User::count());
    }

    public function test_senha_curta_e_recusada(): void
    {
        $this->artisan('cpo:criar-admin', [
            '--nome' => 'Primeira Pessoa',
            '--email' => 'admin@unicpo.test',
            '--senha' => 'curta',
        ])->assertFailed();

        $this->assertSame(0, User::count());
    }
}
