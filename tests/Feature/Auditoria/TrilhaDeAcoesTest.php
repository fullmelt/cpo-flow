<?php

namespace Tests\Feature\Auditoria;

use App\Models\User;
use App\Support\Perfis;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TrilhaDeAcoesTest extends TestCase
{
    public function test_alteracao_guarda_valor_anterior_novo_e_autor(): void
    {
        $admin = User::factory()->administrador()->create();
        $usuario = User::factory()->create(['name' => 'Nome Antigo']);

        $this->actingAs($admin);
        $usuario->update(['name' => 'Nome Novo']);

        $atividade = Activity::query()->where('event', 'updated')->sole();

        $this->assertSame('Nome Antigo', $atividade->properties['old']['name']);
        $this->assertSame('Nome Novo', $atividade->properties['attributes']['name']);
        $this->assertTrue($atividade->causer->is($admin));
        $this->assertTrue($atividade->subject->is($usuario));
    }

    public function test_senha_e_segredo_do_2fa_nunca_entram_na_trilha(): void
    {
        $usuario = User::factory()->create();

        $usuario->update(['password' => 'OutraSenhaForte123']);
        $usuario->saveAppAuthenticationSecret('NOVOSEGREDO234567');

        $conteudo = Activity::all()->toJson();

        $this->assertStringNotContainsString('password', $conteudo);
        $this->assertStringNotContainsString('app_authentication', $conteudo);
        $this->assertStringNotContainsString('NOVOSEGREDO', $conteudo);
    }

    public function test_troca_de_perfil_fica_registrada(): void
    {
        $usuario = User::factory()->consulta()->create();

        $usuario->definirPerfil(Perfis::FINANCEIRO);

        $atividade = Activity::query()->where('event', 'perfil_alterado')->sole();
        $this->assertSame(Perfis::CONSULTA, $atividade->properties['old']['perfil']);
        $this->assertSame(Perfis::FINANCEIRO, $atividade->properties['attributes']['perfil']);
    }

    public function test_definir_o_mesmo_perfil_nao_gera_registro(): void
    {
        $usuario = User::factory()->financeiro()->create();

        $usuario->definirPerfil(Perfis::FINANCEIRO);

        $this->assertSame(0, Activity::query()->where('event', 'perfil_alterado')->count());
    }
}
