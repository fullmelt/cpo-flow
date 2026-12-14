<?php

namespace Tests\Feature\Telas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * GET /dados/mes/{AAAA-MM}: o que public/js/contas.js e ui.js recebem para montar
 * a tela do mês. Os campos daqui são os que o JavaScript lê.
 */
class DadosDoMesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/Sao_Paulo'));
    }

    public function test_entrega_as_despesas_do_mes_com_situacao_e_permissoes(): void
    {
        $this->actingAs(User::factory()->financeiro()->create());
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Google']);

        $aberta = Despesa::factory()->create([
            'descricao' => 'Workspace', 'vencimento' => '2026-12-20', 'competencia' => '2026-12-01', 'valor_centavos' => 12_345,
            'categoria_id' => $software->id, 'fornecedor_id' => $fornecedor->id,
        ]);
        $atrasada = Despesa::factory()->create(['descricao' => 'Energia', 'vencimento' => '2026-12-05', 'valor_centavos' => 50_000, 'categoria_id' => $setor->id]);
        $semValor = Despesa::factory()->semValor()->create(['descricao' => 'Telefone', 'vencimento' => '2026-12-25', 'categoria_id' => $setor->id]);
        $paga = Despesa::factory()->create(['descricao' => 'Internet', 'vencimento' => '2026-12-02', 'valor_centavos' => 10_000, 'categoria_id' => $setor->id]);
        $paga->registrarPagamento(['pago_em' => '2026-12-02', 'valor_centavos' => 10_500]);
        $cancelada = Despesa::factory()->create(['descricao' => 'Cancelada', 'vencimento' => '2026-12-03', 'categoria_id' => $setor->id]);
        $cancelada->cancelar('Lançada em dobro');
        Despesa::factory()->create(['descricao' => 'Janeiro', 'vencimento' => '2027-01-05', 'categoria_id' => $setor->id]);

        $resposta = $this->getJson('/dados/mes/2026-12')->assertOk();

        $resposta->assertJsonPath('mes', '2026-12');
        $despesas = collect($resposta->json('despesas'))->keyBy('descricao');
        $this->assertEqualsCanonicalizing(['Workspace', 'Energia', 'Telefone', 'Internet'], $despesas->keys()->all());

        $this->assertSame([
            'id' => $aberta->id,
            'descricao' => 'Workspace',
            'fornecedorId' => $fornecedor->id,
            'fornecedor' => 'Google',
            'categoriaId' => $software->id,
            'valor' => 12_345,
            'valorExibido' => 12_345,
            'vencimento' => '2026-12-20',
            'competencia' => '2026-12',
            'situacao' => 'pendente',
            'pode' => ['editar' => true, 'pagar' => true, 'estornar' => false, 'cancelar' => true, 'aprovar' => false, 'importarValor' => false],
        ], collect($despesas['Workspace'])->only(['id', 'descricao', 'fornecedorId', 'fornecedor', 'categoriaId', 'valor', 'valorExibido', 'vencimento', 'competencia', 'situacao', 'pode'])->all());

        $this->assertSame('atrasada', $despesas['Energia']['situacao']);
        $this->assertSame('sem-valor', $despesas['Telefone']['situacao']);
        $this->assertFalse($despesas['Telefone']['pode']['pagar']);
        $this->assertSame('Falta o valor para pagar', $despesas['Telefone']['motivoSemPagar']);
        $this->assertSame('paga', $despesas['Internet']['situacao']);
        $this->assertSame(10_500, $despesas['Internet']['valorExibido'], 'Paga mostra o valor pago, com juros ou desconto.');
        $this->assertSame('2026-12-02', $despesas['Internet']['pagoEm']);
        $this->assertTrue($despesas['Internet']['pode']['estornar']);
        $this->assertFalse($despesas['Internet']['pode']['editar']);

        $categorias = collect($resposta->json('categorias'))->keyBy('nome');
        $this->assertSame($setor->id, $categorias['Software']['paiId']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $categorias['Software']['cor']);
        $this->assertNotSame($categorias['Software']['cor'], $categorias['Software']['corAlternativa']);
    }

    public function test_avisa_das_atrasadas_de_meses_anteriores(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        Despesa::factory()->create(['vencimento' => '2026-11-10', 'valor_centavos' => 20_000]);
        Despesa::factory()->create(['vencimento' => '2026-10-10', 'valor_centavos' => 5_000]);

        $this->getJson('/dados/mes/2026-12')
            ->assertOk()
            ->assertJsonPath('despesas', [])
            ->assertJsonPath('atrasadasAnteriores', ['quantidade' => 2, 'centavos' => 25_000]);
    }

    public function test_consulta_ve_mas_nao_tem_acoes(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        Despesa::factory()->create(['vencimento' => '2026-12-20', 'valor_centavos' => 1_000]);

        $this->getJson('/dados/mes/2026-12')
            ->assertOk()
            ->assertJsonPath('despesas.0.pode', ['editar' => false, 'pagar' => false, 'estornar' => false, 'cancelar' => false, 'aprovar' => false, 'importarValor' => false])
            ->assertJsonPath('despesas.0.motivoSemPagar', 'Seu perfil não registra pagamentos');
    }

    public function test_despesa_esperando_aprovacao_mostra_quem_pode_aprovar(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 1, incluirRecorrencias: false))->salvar();
        $this->actingAs(User::factory()->financeiro()->create());
        Despesa::factory()->create(['vencimento' => '2026-12-20', 'valor_centavos' => 1_000]);

        $this->getJson('/dados/mes/2026-12')
            ->assertJsonPath('despesas.0.situacao', 'aprovacao')
            ->assertJsonPath('despesas.0.pode.aprovar', false)
            ->assertJsonPath('despesas.0.motivoSemPagar', 'Esperando aprovação');

        $this->actingAs(User::factory()->aprovador()->create());
        $this->getJson('/dados/mes/2026-12')->assertJsonPath('despesas.0.pode.aprovar', true);
    }

    public function test_mes_invalido_nao_existe(): void
    {
        $this->actingAs(User::factory()->consulta()->create());

        $this->getJson('/dados/mes/2026-13')->assertNotFound();
        $this->getJson('/dados/mes/dezembro')->assertNotFound();
    }

    public function test_sem_login_nao_entrega_nada(): void
    {
        $this->getJson('/dados/mes/2026-12')->assertUnauthorized();
    }
}
