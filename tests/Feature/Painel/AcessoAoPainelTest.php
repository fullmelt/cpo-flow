<?php

namespace Tests\Feature\Painel;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\EventoAcesso;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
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
            ->assertRedirect('/configurar-2fa');

        // As outras telas e os dados delas também exigem o 2FA.
        $this->get('/despesas')->assertRedirect('/configurar-2fa');
        $this->getJson('/dados/despesas')->assertForbidden();
    }

    public function test_senha_certa_ainda_pede_o_codigo_do_2fa(): void
    {
        User::factory()->create(['email' => 'pessoa@unicpo.test']);

        $this->post('/entrar', ['email' => 'pessoa@unicpo.test', 'password' => 'SenhaForte12345'])
            ->assertRedirect('/entrar/codigo');

        $this->assertGuest();
        $this->get('/')->assertRedirect('/entrar');
    }

    public function test_usuario_desativado_perde_a_sessao_na_hora(): void
    {
        $usuario = User::factory()->consulta()->create();

        $this->actingAs($usuario)->get('/')->assertOk();

        $usuario->update(['ativo' => false]);

        $this->get('/')->assertRedirect('/entrar');
        $this->assertGuest();
        $this->assertDatabaseHas('auditoria_acessos', [
            'user_id' => $usuario->id,
            'evento' => EventoAcesso::SessaoEncerradaUsuarioInativo->value,
        ]);
    }

    public function test_usuario_desativado_nao_consegue_entrar(): void
    {
        User::factory()->inativo()->create(['email' => 'saiu@unicpo.test']);

        $this->post('/entrar', ['email' => 'saiu@unicpo.test', 'password' => 'SenhaForte12345'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
        $this->assertNull(session('login.pendente'));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function rotasRestritas(): array
    {
        return [
            'minha conta para consulta' => ['consulta', '/minha-conta', 200],
            'minha conta para aprovador' => ['aprovador', '/minha-conta', 200],
            'usuários para consulta' => ['consulta', '/usuarios', 403],
            'usuários para financeiro' => ['financeiro', '/usuarios', 403],
            'usuários para administrador' => ['administrador', '/usuarios', 200],
            'dados dos usuários para financeiro' => ['financeiro', '/dados/usuarios', 403],
            'dados dos usuários para administrador' => ['administrador', '/dados/usuarios', 200],
            'acessos para financeiro' => ['financeiro', '/auditoria/acessos', 403],
            'dados dos acessos para financeiro' => ['financeiro', '/dados/auditoria/acessos', 403],
            'acessos para administrador' => ['administrador', '/auditoria/acessos', 200],
            'dados dos acessos para administrador' => ['administrador', '/dados/auditoria/acessos', 200],
            'ações para consulta' => ['consulta', '/auditoria/acoes', 403],
            'dados das ações para aprovador' => ['aprovador', '/dados/auditoria/acoes', 403],
            'ações para administrador' => ['administrador', '/auditoria/acoes', 200],
            'dados das ações para administrador' => ['administrador', '/dados/auditoria/acoes', 200],
            'manual para consulta' => ['consulta', '/manual', 200],
            'manual para aprovador' => ['aprovador', '/manual/usuarios', 200],
            // Sugestão de categoria: só para quem lança despesa.
            'sugestão de categoria para consulta' => ['consulta', '/dados/sugestao-de-categoria', 403],
            'sugestão de categoria para financeiro' => ['financeiro', '/dados/sugestao-de-categoria', 200],
            'fornecedores para consulta' => ['consulta', '/cadastros/fornecedores', 200],
            'categorias para financeiro' => ['financeiro', '/cadastros/categorias', 200],
            'centros de custo para administrador' => ['administrador', '/cadastros/centros-de-custo', 200],
            'contas de pagamento para consulta' => ['consulta', '/dados/cadastros/contas-de-pagamento', 200],
            'faturas para consulta' => ['consulta', '/faturas', 200],
            'faturas para aprovador' => ['aprovador', '/faturas', 200],
            'dados das faturas para consulta' => ['consulta', '/dados/faturas', 200],
            'integrações para financeiro' => ['financeiro', '/integracoes', 403],
            'integrações para administrador' => ['administrador', '/integracoes', 200],
            'dados das integrações para aprovador' => ['aprovador', '/dados/integracoes', 403],
            'dados das integrações para administrador' => ['administrador', '/dados/integracoes', 200],
            'perfis para financeiro' => ['financeiro', '/perfis', 403],
            'perfis para aprovador' => ['aprovador', '/perfis', 403],
            'perfis para administrador' => ['administrador', '/perfis', 200],
            'dados dos perfis para consulta' => ['consulta', '/dados/perfis', 403],
            'dados dos perfis para administrador' => ['administrador', '/dados/perfis', 200],
            'sugestão de categoria para aprovador' => ['aprovador', '/dados/sugestao-de-categoria', 403],
            'dados da lista de despesas para aprovador' => ['aprovador', '/dados/despesas', 200],
            'importar planilha para financeiro' => ['financeiro', '/importar-planilha', 200],
            'importar planilha para consulta' => ['consulta', '/importar-planilha', 403],
            'importar planilha para aprovador' => ['aprovador', '/importar-planilha', 403],
            'importar planilha para administrador' => ['administrador', '/importar-planilha', 200],
            'dados da importação para aprovador' => ['aprovador', '/dados/planilhas', 403],
            'dados da importação para financeiro' => ['financeiro', '/dados/planilhas', 200],
            'usuários para aprovador' => ['aprovador', '/usuarios', 403],
            'contas do mês (tela nova) para consulta' => ['consulta', '/', 200],
            'dados do mês para consulta' => ['consulta', '/dados/mes/2026-12', 200],
            'cadastros da tela para consulta' => ['consulta', '/dados/cadastros', 200],
            'dados do mês para aprovador' => ['aprovador', '/dados/mes/2026-12', 200],
            'recorrências (tela nova) para consulta' => ['consulta', '/recorrencias', 200],
            'dados das recorrências para aprovador' => ['aprovador', '/dados/recorrencias', 200],
            'cadastros (tela nova) para consulta' => ['consulta', '/cadastros/categorias', 200],
            'lista de cadastros para aprovador' => ['aprovador', '/dados/cadastros/fornecedores', 200],
            'painel para aprovador' => ['aprovador', '/painel', 200],
            'números do painel para financeiro' => ['financeiro', '/dados/painel', 200],
            'lista de despesas (tela nova) para consulta' => ['consulta', '/despesas', 200],
            'lista de despesas (tela nova) para aprovador' => ['aprovador', '/despesas', 200],
            'dados da lista de despesas para consulta' => ['consulta', '/dados/despesas', 200],
            'aprovações para consulta' => ['consulta', '/aprovacoes', 403],
            'aprovações para financeiro' => ['financeiro', '/aprovacoes', 403],
            'aprovações para aprovador' => ['aprovador', '/aprovacoes', 200],
            'aprovações para administrador' => ['administrador', '/aprovacoes', 200],
            'dados das aprovações para financeiro' => ['financeiro', '/dados/aprovacoes', 403],
            'dados das aprovações para aprovador' => ['aprovador', '/dados/aprovacoes', 200],
        ];
    }

    public function test_detalhe_da_despesa_so_para_quem_ve_despesas(): void
    {
        $despesa = Despesa::factory()->create();

        foreach (['consulta', 'aprovador', 'financeiro'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());
            $this->get("/despesas/{$despesa->id}")->assertOk();
            $this->getJson("/dados/despesas/{$despesa->id}")->assertOk();
        }

        $this->actingAs(User::factory()->create());
        $this->get('/despesas')->assertForbidden();
        $this->get("/despesas/{$despesa->id}")->assertForbidden();
        $this->getJson("/dados/despesas/{$despesa->id}")->assertForbidden();
    }

    public function test_painel_so_para_quem_ve_despesas(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $this->get('/painel')->assertOk();
        $this->getJson('/dados/painel')->assertOk();

        // Sem perfil: não vê despesas, então nem o painel nem os números.
        $this->actingAs(User::factory()->create());
        $this->get('/painel')->assertForbidden();
        $this->getJson('/dados/painel')->assertForbidden();
    }

    public function test_link_da_recorrencia_na_despesa_so_para_quem_pode_editar(): void
    {
        $recorrencia = Recorrencia::factory()->create(['descricao' => 'Aluguel da sede']);
        $recorrencia->gerarDespesas();
        $despesa = $recorrencia->despesas()->firstOrFail();

        $this->actingAs(User::factory()->financeiro()->create())
            ->getJson('/dados/despesas/'.$despesa->id)
            ->assertOk()
            ->assertJsonPath('despesa.recorrencia', ['descricao' => 'Aluguel da sede', 'url' => route('recorrencias', ['editar' => $recorrencia->id])]);

        $this->actingAs(User::factory()->consulta()->create())
            ->getJson('/dados/despesas/'.$despesa->id)
            ->assertOk()
            ->assertJsonPath('despesa.recorrencia', ['descricao' => 'Aluguel da sede', 'url' => null]);
    }

    public function test_aprovar_so_quem_tem_a_permissao_e_nao_lancou_a_despesa(): void
    {
        (new RegrasDeAprovacao(exigir: true))->salvar();
        $financeiro = User::factory()->financeiro()->create();
        $this->actingAs($financeiro);
        $despesa = Despesa::factory()->create(['valor_centavos' => 10_000]);

        $this->assertFalse($financeiro->can('aprovar', $despesa));
        $this->assertFalse(User::factory()->consulta()->create()->can('aprovar', $despesa));
        $this->assertTrue(User::factory()->aprovador()->create()->can('aprovar', $despesa));
        $this->assertTrue(User::factory()->administrador()->create()->can('aprovar', $despesa));

        $aprovador = User::factory()->aprovador()->create();
        $this->assertFalse($aprovador->can('registrarPagamento', $despesa));
        $this->assertFalse($aprovador->can('update', $despesa));
    }

    public function test_exclusao_de_categoria_respeita_o_perfil(): void
    {
        $vazia = Categoria::factory()->create();
        $emUso = Categoria::factory()->create();
        Despesa::factory()->create(['categoria_id' => $emUso->id]);

        foreach (['consulta' => false, 'aprovador' => false, 'financeiro' => true, 'administrador' => true] as $perfil => $pode) {
            $usuario = User::factory()->{$perfil}()->create();
            $this->assertSame($pode, $usuario->can('delete', $vazia), $perfil);
            $this->assertSame($pode, $usuario->can('delete', $emUso), $perfil);
        }

        // Os outros cadastros continuam só se desativando.
        $this->assertFalse(User::factory()->administrador()->create()->can('delete', Fornecedor::factory()->create()));
    }

    #[DataProvider('rotasRestritas')]
    public function test_telas_restritas_respeitam_o_perfil(string $perfil, string $rota, int $status): void
    {
        $this->actingAs(User::factory()->{$perfil}()->create())
            ->get($rota)
            ->assertStatus($status);
    }

    public function test_acoes_da_tela_nova_respeitam_o_perfil(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 1_000]);
        $nova = ['descricao' => 'X', 'categoriaId' => $despesa->categoria_id, 'vencimento' => '2026-12-10'];

        foreach (['consulta', 'aprovador'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());
            $this->postJson('/dados/despesas', $nova)->assertForbidden();
            $this->postJson("/dados/despesas/{$despesa->id}", $nova)->assertForbidden();
            $this->postJson("/dados/despesas/{$despesa->id}/cancelamento", ['motivo' => 'x'])->assertForbidden();
            $this->postJson('/dados/mover', ['mes' => '2027-01', 'despesas' => [$despesa->id]])->assertForbidden();
            $this->postJson('/dados/cadastros/fornecedores', ['nome' => 'Y'])->assertForbidden();
        }

        foreach (['consulta', 'financeiro'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());
            $this->postJson('/dados/aprovacoes/lote', ['despesas' => [$despesa->id]])->assertForbidden();
        }

        foreach (['consulta', 'financeiro', 'aprovador'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());
            $this->postJson('/dados/lembretes-de-aprovacao', ['lembrarDepoisDeHoras' => 24, 'avisarAdministradoresDepoisDeHoras' => 0])->assertForbidden();
        }

        $this->actingAs(User::factory()->financeiro()->create());
        $this->postJson('/dados/despesas', $nova)->assertCreated();
    }

    public function test_cadastros_e_recorrencias_da_tela_nova_respeitam_o_perfil(): void
    {
        $categoria = Categoria::factory()->create();
        $recorrencia = Recorrencia::factory()->create(['categoria_id' => $categoria->id]);
        $recorrenciaNova = [
            'descricao' => 'Aluguel', 'categoriaId' => $categoria->id, 'tipoValor' => 'variavel',
            'diaVencimento' => 5, 'mesesAposCompetencia' => 0, 'inicio' => '2026-12',
        ];

        foreach (['consulta', 'aprovador'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());

            $this->postJson('/dados/cadastros/categorias', ['nome' => 'Nova'])->assertForbidden();
            $this->postJson("/dados/cadastros/categorias/{$categoria->id}", ['nome' => 'Outra'])->assertForbidden();
            $this->postJson("/dados/categorias/{$categoria->id}/exclusao")->assertForbidden();
            $this->postJson('/dados/recorrencias', $recorrenciaNova)->assertForbidden();
            $this->postJson("/dados/recorrencias/{$recorrencia->id}", $recorrenciaNova)->assertForbidden();
        }

        $this->actingAs(User::factory()->financeiro()->create());
        $this->postJson('/dados/cadastros/categorias', ['nome' => 'Nova'])->assertCreated();
        $this->postJson('/dados/recorrencias', $recorrenciaNova)->assertCreated();
    }

    public function test_aviso_de_vencimento_so_para_quem_ve_despesas(): void
    {
        foreach (['consulta', 'aprovador', 'financeiro', 'administrador'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create())
                ->post('/minha-conta/avisos', ['aviso_vencimento_dias' => '3'])
                ->assertRedirect('/minha-conta');
        }

        $this->actingAs(User::factory()->create())
            ->post('/minha-conta/avisos', ['aviso_vencimento_dias' => '3'])
            ->assertForbidden();
    }

    public function test_relatorios_e_exportacoes_so_para_quem_ve_despesas(): void
    {
        $rotas = ['/relatorios', '/dados/relatorios', '/relatorios/exportar?formato=csv', '/despesas/exportar?formato=csv'];

        foreach (['consulta', 'aprovador', 'financeiro', 'administrador'] as $perfil) {
            $this->actingAs(User::factory()->{$perfil}()->create());

            foreach ($rotas as $rota) {
                $this->get($rota)->assertOk();
            }
        }

        $this->actingAs(User::factory()->create());

        foreach ($rotas as $rota) {
            $this->get($rota)->assertForbidden();
        }
    }
}
