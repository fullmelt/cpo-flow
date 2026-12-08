<?php

namespace Tests\Feature\Painel;

use App\Enums\EventoAcesso;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Painel;
use App\Filament\Widgets\GastoPorMes;
use App\Filament\Widgets\IndicadoresDoPainel;
use App\Filament\Widgets\ProximosVencimentos;
use App\Models\Recorrencia;
use App\Models\User;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcessoAoPainelTest extends TestCase
{
    public function test_usuario_ativo_com_2fa_entra_no_painel(): void
    {
        $this->actingAs(User::factory()->consulta()->create())
            ->get('/')
            ->assertOk();
    }

    public function test_usuario_sem_2fa_e_levado_a_configurar(): void
    {
        $this->actingAs(User::factory()->consulta()->semDoisFatores()->create())
            ->get('/')
            ->assertRedirect('/multi-factor-authentication/set-up');
    }

    public function test_senha_certa_ainda_pede_o_codigo_do_2fa(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'pessoa@unicpo.test', 'password' => 'SenhaForte12345'])
            ->call('authenticate')
            ->assertNoRedirect();

        $this->assertGuest();
    }

    public function test_usuario_desativado_perde_a_sessao_na_hora(): void
    {
        $usuario = User::factory()->consulta()->create();

        $this->actingAs($usuario)->get('/')->assertOk();

        $usuario->update(['ativo' => false]);

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('auditoria_acessos', [
            'user_id' => $usuario->id,
            'evento' => EventoAcesso::SessaoEncerradaUsuarioInativo->value,
        ]);
    }

    public function test_usuario_desativado_nao_consegue_entrar(): void
    {
        User::factory()->inativo()->create(['email' => 'saiu@unicpo.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'saiu@unicpo.test', 'password' => 'SenhaForte12345'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function rotasRestritas(): array
    {
        return [
            'usuários para consulta' => ['consulta', '/usuarios', 403],
            'usuários para financeiro' => ['financeiro', '/usuarios', 403],
            'usuários para administrador' => ['administrador', '/usuarios', 200],
            'acessos para financeiro' => ['financeiro', '/auditoria/acessos', 403],
            'acessos para administrador' => ['administrador', '/auditoria/acessos', 200],
            'ações para consulta' => ['consulta', '/auditoria/acoes', 403],
            'ações para administrador' => ['administrador', '/auditoria/acoes', 200],
            'despesas para consulta' => ['consulta', '/despesas', 200],
            'nova despesa para consulta' => ['consulta', '/despesas/nova', 403],
            'nova despesa para financeiro' => ['financeiro', '/despesas/nova', 200],
            'fornecedores para consulta' => ['consulta', '/fornecedores', 200],
            'categorias para financeiro' => ['financeiro', '/categorias', 200],
            'centros de custo para administrador' => ['administrador', '/centros-de-custo', 200],
            'contas de pagamento para consulta' => ['consulta', '/contas-de-pagamento', 200],
            'recorrências para consulta' => ['consulta', '/recorrencias', 200],
            'nova recorrência para consulta' => ['consulta', '/recorrencias/nova', 403],
            'nova recorrência para financeiro' => ['financeiro', '/recorrencias/nova', 200],
            'faturas para consulta' => ['consulta', '/faturas', 200],
            'integrações para financeiro' => ['financeiro', '/integracoes', 403],
            'integrações para administrador' => ['administrador', '/integracoes', 200],
        ];
    }

    public function test_painel_so_mostra_numeros_para_quem_ve_despesas(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        Livewire::test(Painel::class)
            ->assertSeeLivewire(IndicadoresDoPainel::class)
            ->assertSeeLivewire(ProximosVencimentos::class);

        $this->actingAs(User::factory()->create());

        Livewire::test(Painel::class)
            ->assertDontSeeLivewire(IndicadoresDoPainel::class)
            ->assertDontSeeLivewire(GastoPorMes::class)
            ->assertDontSeeLivewire(ProximosVencimentos::class);
    }

    public function test_link_da_recorrencia_na_despesa_so_para_quem_pode_editar(): void
    {
        $recorrencia = Recorrencia::factory()->create(['descricao' => 'Aluguel da sede']);
        $recorrencia->gerarDespesas();
        $despesa = $recorrencia->despesas()->firstOrFail();
        $edicao = '/recorrencias/'.$recorrencia->id.'/editar';

        $this->actingAs(User::factory()->financeiro()->create())
            ->get('/despesas/'.$despesa->id)
            ->assertOk()
            ->assertSee($edicao);

        $this->actingAs(User::factory()->consulta()->create())
            ->get('/despesas/'.$despesa->id)
            ->assertOk()
            ->assertSee('Aluguel da sede')
            ->assertDontSee($edicao);
    }

    #[DataProvider('rotasRestritas')]
    public function test_telas_restritas_respeitam_o_perfil(string $perfil, string $rota, int $status): void
    {
        $this->actingAs(User::factory()->{$perfil}()->create())
            ->get($rota)
            ->assertStatus($status);
    }
}
