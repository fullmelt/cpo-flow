<?php

namespace Tests\Feature\Painel;

use App\Filament\Pages\Manual as PaginaDoManual;
use App\Manual\Manual;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class ManualTest extends TestCase
{
    public function test_todo_capitulo_tem_titulo_e_imagens_que_existem(): void
    {
        $capitulos = Manual::capitulos();

        $this->assertNotEmpty($capitulos);

        foreach ($capitulos as $slug => $capitulo) {
            $this->assertStringStartsWith('# ', $capitulo['markdown'], "{$slug} começa pelo título");
            preg_match_all('/!\[[^\]]*\]\(\/([^)\s]+)\)/', $capitulo['markdown'], $imagens);

            foreach ($imagens[1] as $imagem) {
                $this->assertFileExists(public_path($imagem), "{$slug} cita {$imagem}");
            }
        }
    }

    public function test_qualquer_perfil_le_o_manual_e_navega_pelos_capitulos(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        [$primeiro, $segundo] = Manual::capitulos()->values()->take(2)->all();

        $this->get(PaginaDoManual::getUrl())->assertOk()->assertSee($primeiro['titulo']);

        Livewire::withQueryParams(['capitulo' => $segundo['slug']])
            ->test(PaginaDoManual::class)
            ->assertSee($segundo['titulo'])
            ->assertSee($primeiro['titulo']);

        // Capítulo que não existe cai no primeiro.
        Livewire::withQueryParams(['capitulo' => 'nao-existe'])
            ->test(PaginaDoManual::class)
            ->assertOk();
    }

    public function test_versao_para_imprimir_exige_login(): void
    {
        $this->get('/manual/completo')->assertRedirect('/login');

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
