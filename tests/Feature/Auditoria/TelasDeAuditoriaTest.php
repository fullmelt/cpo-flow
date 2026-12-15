<?php

namespace Tests\Feature\Auditoria;

use App\Enums\EventoAcesso;
use App\Http\Controllers\Dados\AuditoriaController;
use App\Models\AuditoriaAcesso;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TelasDeAuditoriaTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
        $this->admin = User::factory()->administrador()->create(['name' => 'Ana Admin']);
        $this->actingAs($this->admin);
    }

    public function test_trilha_de_acoes_mostra_quem_o_que_e_antes_e_depois(): void
    {
        $despesa = Despesa::factory()->create(['descricao' => 'Aluguel', 'valor_centavos' => 100_000]);
        $despesa->update(['valor_centavos' => 120_000]);

        $resposta = $this->getJson('/dados/auditoria/acoes?opcoes=1')->assertOk();

        $alteracao = collect($resposta->json('itens'))->firstWhere('evento', 'updated');
        $this->assertSame('Ana Admin', $alteracao['quem']);
        $this->assertSame('Alteração', $alteracao['eventoRotulo']);
        $this->assertSame("Despesa #{$despesa->id}", $alteracao['registro']);
        $this->assertSame(route('despesas.detalhe', $despesa->id), $alteracao['link']);
        $this->assertSame('15/12/2026 10:00:00', $alteracao['quando']);
        $this->assertContains(['campo' => 'Valor', 'antes' => 'R$ 1.000,00', 'depois' => 'R$ 1.200,00'], $alteracao['alteracoes']);

        // O mais novo primeiro, e as opções dos filtros na primeira carga.
        $this->assertSame('updated', $resposta->json('itens.0.evento'));
        $this->assertContains(['id' => 'sistema', 'nome' => 'Sistema (ações automáticas)'], $resposta->json('opcoes.usuarios'));
        $this->assertContains(['id' => 'perfil_alterado', 'nome' => 'Troca de perfil'], $resposta->json('opcoes.eventos'));
        $this->assertNull($this->getJson('/dados/auditoria/acoes')->json('opcoes'));
    }

    public function test_detalhe_mostra_cadastros_pelo_nome_datas_no_formato_brasileiro_e_pula_campo_vazio(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Imobiliária Central']);
        $despesa = Despesa::factory()->create([
            'fornecedor_id' => $fornecedor->id,
            'vencimento' => '2026-12-28',
            'observacoes' => null,
        ]);

        $criacao = collect($this->getJson('/dados/auditoria/acoes?tipo='.urlencode(Despesa::class).'&evento=created')->json('itens'))
            ->firstWhere('registro', "Despesa #{$despesa->id}");
        $campos = collect($criacao['alteracoes'])->keyBy('campo');

        $this->assertSame('Imobiliária Central', $campos['Fornecedor']['depois']);
        $this->assertSame('28/12/2026', $campos['Vencimento']['depois']);
        $this->assertArrayNotHasKey('Observações', $campos->all());
    }

    public function test_filtros_da_trilha_de_acoes(): void
    {
        Fornecedor::factory()->create();
        $despesa = Despesa::factory()->create();
        auth()->logout();
        // Ação automática (sem ninguém logado): "Sistema".
        $despesa->update(['observacoes' => 'gerada pelo sistema']);
        $this->actingAs($this->admin);

        $this->travelTo(Carbon::parse('2026-12-20 09:00', 'America/Sao_Paulo'));
        $despesa->update(['observacoes' => 'mudada depois']);

        $tipos = fn (string $consulta) => collect($this->getJson("/dados/auditoria/acoes?{$consulta}")->assertOk()->json('itens'));

        $this->assertTrue($tipos('tipo='.urlencode(Fornecedor::class))->every(fn ($i) => str_starts_with($i['registro'], 'Fornecedor')));
        $this->assertTrue($tipos('evento=updated')->every(fn ($i) => $i['evento'] === 'updated'));
        $this->assertSame([null], $tipos('quem=sistema')->pluck('quem')->unique()->values()->all());
        $this->assertSame(['Ana Admin'], $tipos("quem={$this->admin->id}")->pluck('quem')->unique()->values()->all());
        $this->assertCount(1, $tipos('de=2026-12-20&ate=2026-12-20'));
        $this->assertSame(0, $tipos('de=2026-12-21')->count());

        // Filtro inválido é ignorado, não quebra.
        $this->getJson('/dados/auditoria/acoes?evento=inventado&tipo=Qualquer&de=2026-13-45')
            ->assertOk()
            ->assertJsonPath('filtros', []);
    }

    public function test_paginas_de_50(): void
    {
        foreach (range(1, AuditoriaController::POR_PAGINA + 5) as $n) {
            activity('teste')->event('created')->log("registro {$n}");
        }

        $primeira = $this->getJson('/dados/auditoria/acoes')->assertOk();
        $this->assertCount(AuditoriaController::POR_PAGINA, $primeira->json('itens'));
        $this->assertSame(2, $primeira->json('paginas'));

        $segunda = $this->getJson('/dados/auditoria/acoes?pagina=2')->assertOk();
        $this->assertSame(2, $segunda->json('pagina'));
        $this->assertNotEmpty($segunda->json('itens'));
        $this->assertSame(2, $this->getJson('/dados/auditoria/acoes?pagina=99')->json('pagina'));
    }

    public function test_trilha_de_acessos_com_filtros(): void
    {
        $bruno = User::factory()->financeiro()->create(['name' => 'Bruno']);
        AuditoriaAcesso::registrar(EventoAcesso::Login, $bruno);
        AuditoriaAcesso::registrar(EventoAcesso::LoginFalhou, null, 'intruso@exemplo.com');
        AuditoriaAcesso::registrar(EventoAcesso::Bloqueio, null, 'intruso@exemplo.com');

        $resposta = $this->getJson('/dados/auditoria/acessos?opcoes=1')->assertOk();
        $this->assertSame(3, $resposta->json('quantidade'));
        $falha = collect($resposta->json('itens'))->firstWhere('evento', 'login_falhou');
        $this->assertSame('Falha de login', $falha['eventoRotulo']);
        $this->assertSame('warning', $falha['tom']);
        $this->assertSame('intruso@exemplo.com', $falha['emailTentado']);
        $this->assertNull($falha['usuario']);
        $this->assertSame('127.0.0.1', $falha['ip']);
        $this->assertCount(count(EventoAcesso::cases()), $resposta->json('opcoes.eventos'));

        $this->assertSame(1, $this->getJson('/dados/auditoria/acessos?evento=bloqueio')->json('quantidade'));
        $this->assertSame('Bruno', $this->getJson("/dados/auditoria/acessos?usuario={$bruno->id}")->json('itens.0.usuario'));
        $this->assertSame(2, $this->getJson('/dados/auditoria/acessos?busca=INTRUSO')->json('quantidade'));
        $this->assertSame(3, $this->getJson('/dados/auditoria/acessos?busca=127.0')->json('quantidade'));
        $this->assertSame(0, $this->getJson('/dados/auditoria/acessos?busca=100%25')->json('quantidade'));
    }

    public function test_so_quem_ve_auditoria_abre_as_trilhas(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());

        $this->get('/auditoria/acoes')->assertForbidden();
        $this->get('/auditoria/acessos')->assertForbidden();
        $this->getJson('/dados/auditoria/acoes')->assertForbidden();
        $this->getJson('/dados/auditoria/acessos')->assertForbidden();
    }

    public function test_telas_abrem_e_enderecos_antigos_redirecionam(): void
    {
        $this->get('/auditoria/acoes')->assertOk()->assertSee('js/auditoria.js', false)->assertSee('dlg-acao', false);
        $this->get('/auditoria/acessos')->assertOk()->assertSee('E-mail digitado ou IP')->assertDontSee('dlg-acao', false);

        $this->get('/antigo/auditoria/acoes')->assertRedirect('/auditoria/acoes');
        $this->get('/antigo/auditoria/acoes/12')->assertRedirect('/auditoria/acoes');
        $this->get('/antigo/auditoria/acessos')->assertRedirect('/auditoria/acessos');
    }

    public function test_as_trilhas_continuam_so_de_leitura(): void
    {
        $this->assertFalse($this->admin->can('update', new Activity));
        $this->assertFalse($this->admin->can('delete', new AuditoriaAcesso));
        $this->postJson('/dados/auditoria/acoes')->assertStatus(405);
        $this->deleteJson('/dados/auditoria/acessos')->assertStatus(405);
    }
}
