<?php

namespace Tests\Feature\Painel;

use App\Manual\Manual;
use App\Models\User;
use Tests\TestCase;

class ManualTest extends TestCase
{
    public function test_todo_capitulo_tem_titulo_e_imagens_que_existem(): void
    {
        $capitulos = Manual::capitulos();

        // Cada tela do sistema tem o seu capítulo; um recurso novo ganha capítulo (ou seção) e captura.
        foreach (['visao-geral', 'primeiro-acesso', 'painel', 'despesas', 'pagamentos', 'aprovacao', 'recorrencias', 'faturas',
            'cadastros', 'usuarios', 'integracoes', 'auditoria', 'rotinas-automaticas', 'duvidas-frequentes'] as $slug) {
            $this->assertTrue($capitulos->has($slug), "falta o capítulo {$slug}");
        }

        foreach ($capitulos as $slug => $capitulo) {
            $this->assertStringStartsWith('# ', $capitulo['markdown'], "{$slug} começa pelo título");
            preg_match_all('/!\[[^\]]*\]\(\/([^)\s]+)\)/', $capitulo['markdown'], $imagens);

            foreach ($imagens[1] as $imagem) {
                $this->assertFileExists(public_path($imagem), "{$slug} cita {$imagem}");
            }
        }

        // E nenhuma captura sobra sem capítulo (sobra de tela que mudou de nome ou saiu do manual).
        $citadas = $capitulos->pluck('markdown')->implode("\n");
        foreach (glob(public_path('ajuda/*.jpg')) as $arquivo) {
            $this->assertStringContainsString('/ajuda/'.basename($arquivo), $citadas, basename($arquivo).' não é citada');
        }
    }

    public function test_capturas_aparecem_no_tamanho_real(): void
    {
        $html = Manual::html('![Painel](/ajuda/painel.jpg)');

        $this->assertStringContainsString('srcset="/ajuda/painel.jpg 2x"', $html);
        $this->assertStringContainsString('alt="Painel"', $html);
    }

    public function test_qualquer_perfil_le_o_manual_e_navega_pelos_capitulos(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        [$primeiro, $segundo, $terceiro] = Manual::capitulos()->values()->take(3)->all();

        $this->get('/manual')
            ->assertOk()
            ->assertSee($primeiro['titulo'])
            ->assertSee(route('manual', $segundo['slug']), false);

        $this->get(route('manual', $segundo['slug']))
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee(route('manual', $primeiro['slug']).'" rel="prev"', false)
            ->assertSee(route('manual', $terceiro['slug']).'" rel="next"', false);

        // Capítulo que não existe cai no primeiro.
        $this->get('/manual/nao-existe')->assertOk()->assertSee($primeiro['titulo']);
    }

    public function test_endereco_antigo_do_manual_redireciona(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        $this->get('/antigo/manual?capitulo=usuarios')->assertRedirect('/manual/usuarios');
        $this->get('/antigo/manual')->assertRedirect('/manual');
        $this->get('/antigo/manual/completo')->assertRedirect('/manual/completo');
    }

    public function test_versao_para_imprimir_exige_login(): void
    {
        $this->get('/manual/completo')->assertRedirect('/entrar');

        $this->actingAs(User::factory()->consulta()->create())
            ->get('/manual/completo')
            ->assertOk()
            ->assertSee('Manual do CPO Flow')
            ->assertSee(Manual::capitulos()->first()['titulo']);
    }

    public function test_html_solto_no_texto_nao_passa(): void
    {
        $this->assertStringNotContainsString('<script>', Manual::html("# Título\n\n<script>alert(1)</script>"));
    }
}
