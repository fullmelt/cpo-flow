<?php

namespace Tests\Feature\Recorrencias;

use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\Recorrencia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class RecorrenciasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
    }

    public function test_gera_o_mes_corrente_e_o_seguinte_sem_duplicar(): void
    {
        $recorrencia = Recorrencia::factory()->create(['descricao' => 'Aluguel', 'valor_centavos' => 850000, 'dia_vencimento' => 10]);

        $this->assertSame(2, $recorrencia->gerarDespesas());
        $this->assertSame(0, $recorrencia->gerarDespesas());

        $despesas = $recorrencia->despesas()->orderBy('competencia')->get();

        $this->assertSame(['Aluguel (12/2026)', 'Aluguel (01/2027)'], $despesas->pluck('descricao')->all());
        $this->assertSame(['2026-12-10', '2027-01-10'], $despesas->map(fn ($d) => $d->vencimento->toDateString())->all());
        $this->assertSame([850000, 850000], $despesas->pluck('valor_centavos')->all());
        $this->assertSame(SituacaoDespesa::APagar, $despesas[0]->situacao);
    }

    public function test_variavel_nasce_aguardando_valor_e_vence_no_mes_seguinte(): void
    {
        $recorrencia = Recorrencia::factory()->variavel()->create([
            'valor_centavos' => 999,
            'dia_vencimento' => 31,
            'meses_apos_competencia' => 1,
            'inicio' => '2026-12-01',
        ]);

        $recorrencia->gerarDespesas(CarbonImmutable::parse('2026-12-01'));
        $despesa = $recorrencia->despesas()->sole();

        $this->assertNull($recorrencia->valor_centavos);
        $this->assertSame(SituacaoDespesa::AguardandoValor, $despesa->situacao);
        // Dia 31 em janeiro existe; competência de janeiro venceria em 28/02.
        $this->assertSame('2027-01-31', $despesa->vencimento->toDateString());
        $this->assertSame('2027-02-28', $recorrencia->vencimentoPara(CarbonImmutable::parse('2027-01-01'))->toDateString());
    }

    public function test_respeita_inicio_fim_e_inativa(): void
    {
        $comFim = Recorrencia::factory()->create(['inicio' => '2026-10-15', 'fim' => '2026-11-20']);
        $inativa = Recorrencia::factory()->create(['ativa' => false]);

        $this->assertSame(2, $comFim->gerarDespesas());
        $this->assertSame(['2026-10-01', '2026-11-01'], $comFim->despesas()->orderBy('competencia')->get()->map(fn ($d) => $d->competencia->toDateString())->all());
        $this->assertSame(0, $inativa->gerarDespesas());
    }

    public function test_comando_gera_para_todas_as_ativas(): void
    {
        Recorrencia::factory()->count(2)->create();
        Recorrencia::factory()->create(['ativa' => false]);

        Artisan::call('cpo:gerar-recorrencias');

        $this->assertSame(4, Despesa::count());
    }

    public function test_despesa_gerada_nao_some_se_a_recorrencia_mudar(): void
    {
        $recorrencia = Recorrencia::factory()->create(['valor_centavos' => 1000]);
        $recorrencia->gerarDespesas();

        $recorrencia->update(['valor_centavos' => 2000]);

        $this->assertSame([1000, 1000], $recorrencia->despesas()->pluck('valor_centavos')->all());
    }
}
