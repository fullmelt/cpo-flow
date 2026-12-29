<?php

namespace Tests\Feature\Aprovacao;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AprovacaoAutomaticaTest extends TestCase
{
    private Recorrencia $recorrencia;

    private User $financeiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->financeiro = User::factory()->financeiro()->create();
        $this->actingAs($this->financeiro);
        $this->recorrencia = Recorrencia::factory()->create(['fornecedor_id' => Fornecedor::factory()]);

        // Novembro foi pago antes de a aprovação existir: é a referência do valor.
        $this->mes('2026-11', 100_000)->registrarPagamento(['pago_em' => '2026-11-10', 'valor_centavos' => 100_000]);
    }

    private function ligar(int $tolerancia = 5, int $teto = 500_000, bool $automatica = true): void
    {
        (new RegrasDeAprovacao(
            exigir: true,
            aPartirDeCentavos: 0,
            incluirRecorrencias: true,
            aprovarAutomaticamente: $automatica,
            toleranciaPercentual: $tolerancia,
            tetoAutomaticoCentavos: $teto,
        ))->salvar();
    }

    private function mes(string $mes, ?int $centavos): Despesa
    {
        return Despesa::factory()->create([
            'recorrencia_id' => $this->recorrencia->id,
            'fornecedor_id' => $this->recorrencia->fornecedor_id,
            'categoria_id' => $this->recorrencia->categoria_id,
            'valor_centavos' => $centavos,
            'vencimento' => "{$mes}-10",
            'competencia' => "{$mes}-01",
        ]);
    }

    public function test_valor_perto_do_mes_anterior_e_aprovado_pelo_sistema(): void
    {
        $this->ligar();

        $dezembro = $this->mes('2026-12', 104_000);

        $this->assertSame(SituacaoAprovacao::Aprovada, $dezembro->aprovacao);
        $this->assertTrue($dezembro->fresh()->aprovacao_automatica);
        $this->assertNull($dezembro->aprovacao_por);
        $this->assertNotNull($dezembro->aprovacao_em);

        $dezembro->registrarPagamento(['pago_em' => '2026-12-10', 'valor_centavos' => 104_000]);
        $this->assertSame(SituacaoDespesa::Paga, $dezembro->situacao);

        $log = Activity::query()->where('subject_type', $dezembro->getMorphClass())->where('subject_id', $dezembro->id)->oldest('id')->first();
        $this->assertTrue($log->properties['attributes']['aprovacao_automatica']);
    }

    public function test_diferenca_acima_da_tolerancia_vai_para_a_fila(): void
    {
        $this->ligar(tolerancia: 5);

        $this->assertSame(SituacaoAprovacao::Pendente, $this->mes('2026-12', 94_000)->aprovacao);
    }

    public function test_acima_do_teto_vai_para_a_fila(): void
    {
        $this->ligar(teto: 100_000);

        $this->assertSame(SituacaoAprovacao::Pendente, $this->mes('2026-12', 101_000)->aprovacao);
        $this->assertSame(SituacaoAprovacao::Aprovada, $this->mes('2027-01', 100_000)->aprovacao);
    }

    public function test_sem_mes_anterior_aprovado_ou_pago_vai_para_a_fila(): void
    {
        $this->ligar();
        $outra = Recorrencia::factory()->create();

        $primeira = Despesa::factory()->create(['recorrencia_id' => $outra->id, 'valor_centavos' => 10_000]);

        $this->assertSame(SituacaoAprovacao::Pendente, $primeira->aprovacao);
    }

    public function test_despesa_avulsa_nunca_e_aprovada_pelo_sistema(): void
    {
        $this->ligar();

        $this->assertSame(SituacaoAprovacao::Pendente, Despesa::factory()->create(['valor_centavos' => 1_000])->aprovacao);
    }

    public function test_com_alerta_vai_para_a_fila(): void
    {
        $this->ligar();
        // Uma avulsa do mesmo fornecedor, mesmo valor, vencendo perto: parece repetida.
        Despesa::factory()->create([
            'fornecedor_id' => $this->recorrencia->fornecedor_id,
            'valor_centavos' => 101_000,
            'vencimento' => '2026-12-12',
        ]);

        $this->assertSame(SituacaoAprovacao::Pendente, $this->mes('2026-12', 101_000)->aprovacao);
    }

    public function test_desligada_tudo_vai_para_a_fila(): void
    {
        $this->ligar(automatica: false);

        $this->assertSame(SituacaoAprovacao::Pendente, $this->mes('2026-12', 100_000)->aprovacao);
    }

    public function test_mudar_o_valor_para_fora_da_tolerancia_devolve_para_a_fila(): void
    {
        $this->ligar();
        $dezembro = $this->mes('2026-12', 100_000);

        $dezembro->update(['valor_centavos' => 130_000]);

        $this->assertSame(SituacaoAprovacao::Pendente, $dezembro->aprovacao);
        $this->assertFalse($dezembro->fresh()->aprovacao_automatica);
        $this->assertNotNull($dezembro->fresh()->aprovacao_pedida_em);
    }

    public function test_aprovacao_por_pessoa_nao_fica_marcada_como_automatica(): void
    {
        $this->ligar();
        $dezembro = $this->mes('2026-12', 150_000);

        $this->actingAs(User::factory()->aprovador()->create());
        $dezembro->aprovar();

        $this->assertFalse($dezembro->fresh()->aprovacao_automatica);
    }

    public function test_ligar_a_regra_aprova_as_que_ja_esperavam(): void
    {
        $this->ligar(automatica: false);
        $dezembro = $this->mes('2026-12', 100_000);
        $longe = $this->mes('2027-01', 300_000);

        $resultado = (new RegrasDeAprovacao(true, 0, true, true, 5, 500_000))->salvar();

        $this->assertSame(['liberadas' => 0, 'aprovadas' => 1], $resultado);
        $this->assertSame(SituacaoAprovacao::Aprovada, $dezembro->fresh()->aprovacao);
        $this->assertSame(SituacaoAprovacao::Pendente, $longe->fresh()->aprovacao);
    }

    public function test_configurar_pela_tela(): void
    {
        $this->actingAs(User::factory()->administrador()->create());

        $this->postJson('/dados/regras-de-aprovacao', [
            'exigir' => true,
            'aPartirDeCentavos' => 0,
            'incluirRecorrencias' => true,
            'aprovarAutomaticamente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['toleranciaPercentual', 'tetoAutomaticoCentavos']);

        $this->postJson('/dados/regras-de-aprovacao', [
            'exigir' => true,
            'aPartirDeCentavos' => 0,
            'incluirRecorrencias' => true,
            'aprovarAutomaticamente' => true,
            'toleranciaPercentual' => 51,
            'tetoAutomaticoCentavos' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors(['toleranciaPercentual']);

        $this->postJson('/dados/regras-de-aprovacao', [
            'exigir' => true,
            'aPartirDeCentavos' => 0,
            'incluirRecorrencias' => true,
            'aprovarAutomaticamente' => true,
            'toleranciaPercentual' => 10,
            'tetoAutomaticoCentavos' => 250_000,
        ])->assertOk()
            ->assertJsonPath('regras.aprovarAutomaticamente', true)
            ->assertJsonPath('regras.toleranciaPercentual', 10)
            ->assertJsonPath('regras.tetoAutomaticoCentavos', 250_000);

        $regras = RegrasDeAprovacao::atuais();
        $this->assertTrue($regras->aprovacaoAutomaticaValendo());
        $this->assertSame(10, $regras->toleranciaPercentual);

        // Tirar as recorrências da aprovação guarda a configuração, mas ela deixa de valer.
        $this->postJson('/dados/regras-de-aprovacao', ['exigir' => true, 'aPartirDeCentavos' => 0, 'incluirRecorrencias' => false])
            ->assertOk()
            ->assertJsonPath('regras.toleranciaPercentual', 10);
        $this->assertFalse(RegrasDeAprovacao::atuais()->aprovacaoAutomaticaValendo());
    }

    public function test_detalhe_mostra_que_o_sistema_aprovou(): void
    {
        $this->ligar();
        $dezembro = $this->mes('2026-12', 100_000);

        $this->getJson("/dados/despesas/{$dezembro->id}")
            ->assertOk()
            ->assertJsonPath('despesa.aprovacaoAutomatica', true)
            ->assertJsonPath('despesa.aprovacaoDetalhe.por', 'Sistema (valor perto do mês anterior)');
    }
}
