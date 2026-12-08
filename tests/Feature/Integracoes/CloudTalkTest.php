<?php

namespace Tests\Feature\Integracoes;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoImportacao;
use App\Exceptions\AuditoriaImutavel;
use App\Exceptions\OperacaoInvalida;
use App\Integracoes\Cambio\BancoCentral;
use App\Integracoes\CloudTalk\CloudTalk;
use App\Integracoes\ImportadorDeValor;
use App\Models\Despesa;
use App\Models\Importacao;
use App\Models\Integracao;
use App\Models\Recorrencia;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudTalkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
    }

    private function integracaoAtiva(array $configuracao = []): Integracao
    {
        $integracao = Integracao::para('cloudtalk');
        $integracao->fill([
            'ativa' => true,
            'configuracao' => $configuracao + ['moeda' => 'USD', 'licencas_centavos' => 15000, 'acrescimo_percentual' => '0'],
        ]);
        $integracao->atualizarCredenciais(['api_key_id' => 'id-teste', 'api_key_secret' => 'segredo-teste']);
        $integracao->save();

        return $integracao;
    }

    private function despesaDeNovembro(): Despesa
    {
        $recorrencia = Recorrencia::factory()->cloudTalk()->create(['inicio' => '2026-11-01']);
        $recorrencia->gerarDespesas(CarbonImmutable::parse('2026-11-01'));

        return $recorrencia->despesas()->sole();
    }

    /**
     * Duas páginas de ligações: 0,5 + 0,034500 + 1,2 = 1,7345 dólar (173 centavos).
     */
    private function fingirApis(): void
    {
        Http::fake([
            'my.cloudtalk.io/api/calls/index.json*' => function (Request $request) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

                $paginas = [
                    1 => [['BillingCall' => ['price' => '0.500000']], ['BillingCall' => ['price' => '0.034500']]],
                    2 => [['BillingCall' => ['price' => '1.200000']]],
                ];

                return Http::response(['responseData' => [
                    'itemsCount' => 3,
                    'pageCount' => 2,
                    'pageNumber' => (int) $query['page'],
                    'data' => $paginas[(int) $query['page']],
                ]]);
            },
            'olinda.bcb.gov.br/*' => Http::response(['value' => [
                ['cotacaoVenda' => 5.4321, 'dataHoraCotacao' => '2026-11-27 13:09:00.000', 'tipoBoletim' => 'Fechamento PTAX'],
                ['cotacaoVenda' => 5.5000, 'dataHoraCotacao' => '2026-11-30 10:08:00.000', 'tipoBoletim' => 'Abertura'],
                ['cotacaoVenda' => 5.4987, 'dataHoraCotacao' => '2026-11-30 13:05:00.000', 'tipoBoletim' => 'Fechamento PTAX'],
            ]]),
        ]);
    }

    public function test_importa_licencas_mais_ligacoes_convertidas_pela_ptax(): void
    {
        $this->integracaoAtiva(['acrescimo_percentual' => '3.5']);
        $despesa = $this->despesaDeNovembro();
        $this->fingirApis();

        $importacao = app(ImportadorDeValor::class)->importar($despesa, executadoPor: null);

        // 150,00 + 1,73 = 151,73 USD × 5,4987 × 1,035 = 863,52 BRL
        $this->assertSame(15173, $importacao->valor_original_centavos);
        $this->assertSame('5.4987', $importacao->cotacao);
        $this->assertSame('2026-11-30', $importacao->data_cotacao->toDateString());
        $this->assertSame(86352, $importacao->valor_centavos);
        $this->assertSame(['licencas_centavos' => 15000, 'ligacoes' => 3, 'custo_ligacoes_centavos' => 173], $importacao->detalhes);

        $despesa->refresh();
        $this->assertSame(86352, $despesa->valor_centavos);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);

        // Mês em horário de São Paulo, convertido para UTC; autenticação básica.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'calls/index.json')
            && str_contains(urldecode($r->url()), 'date_from=2026-11-01 03:00:00')
            && str_contains(urldecode($r->url()), 'date_to=2026-12-01 02:59:59')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('id-teste:segredo-teste')));
    }

    public function test_credencial_recusada_vira_falha_registrada(): void
    {
        $this->integracaoAtiva();
        $despesa = $this->despesaDeNovembro();
        Http::fake(['my.cloudtalk.io/*' => Http::response(['error' => 'Unauthorized'], 401)]);

        try {
            app(ImportadorDeValor::class)->importar($despesa);
            $this->fail('Deveria falhar.');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('recusou as credenciais', $erro->getMessage());
        }

        $this->assertSame(SituacaoDespesa::AguardandoValor, $despesa->fresh()->situacao);
        $this->assertSame(SituacaoImportacao::Falha, Importacao::sole()->situacao);
    }

    public function test_nao_importa_mes_que_nao_terminou(): void
    {
        $recorrencia = Recorrencia::factory()->cloudTalk()->create();
        $recorrencia->gerarDespesas();
        $dezembro = $recorrencia->despesas()->orderBy('competencia')->first();

        $this->integracaoAtiva();
        $this->expectExceptionMessage('ainda não terminou');
        app(ImportadorDeValor::class)->importar($dezembro);
    }

    public function test_integracao_sem_credenciais_nao_chama_a_api(): void
    {
        Integracao::para('cloudtalk')->update(['ativa' => true]);
        $despesa = $this->despesaDeNovembro();
        Http::fake();

        try {
            app(ImportadorDeValor::class)->importar($despesa);
            $this->fail('Deveria recusar.');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('não está ativa ou faltam as credenciais', $erro->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame(0, Importacao::count());
    }

    public function test_comando_importa_pendentes_de_meses_encerrados(): void
    {
        $this->integracaoAtiva();
        $novembro = $this->despesaDeNovembro();
        $this->fingirApis();

        Artisan::call('cpo:importar-valores');

        $this->assertNotNull($novembro->fresh()->valor_centavos);
        $this->assertSame(1, Importacao::count());
    }

    public function test_credenciais_ficam_criptografadas_e_fora_da_trilha(): void
    {
        $this->actingAs(User::factory()->administrador()->create());
        $integracao = $this->integracaoAtiva();

        $bruto = \DB::table('integracoes')->where('id', $integracao->id)->value('credenciais');
        $this->assertStringNotContainsString('segredo-teste', $bruto);
        $this->assertSame('segredo-teste', $integracao->fresh()->credencial('api_key_secret'));

        $this->assertStringNotContainsString('segredo-teste', \DB::table('activity_log')->pluck('properties')->implode(' '));

        // Campo em branco mantém o segredo salvo.
        $integracao->atualizarCredenciais(['api_key_id' => 'novo-id', 'api_key_secret' => '']);
        $integracao->save();
        $this->assertSame('segredo-teste', $integracao->fresh()->credencial('api_key_secret'));
        $this->assertSame('novo-id', $integracao->fresh()->credencial('api_key_id'));
    }

    public function test_conversao_e_precos_sem_float(): void
    {
        $this->assertSame(34500, CloudTalk::paraMicro('0.0345'));
        $this->assertSame(1_200_000, CloudTalk::paraMicro('1.2'));
        $this->assertSame(0, CloudTalk::paraMicro(null));
        $this->assertSame(54987, BancoCentral::converter(10000, '5.4987'));
        $this->assertSame(100, BancoCentral::converter(100, '1.0000'));
    }

    public function test_importacao_nao_se_altera(): void
    {
        $this->integracaoAtiva();
        $despesa = $this->despesaDeNovembro();
        $this->fingirApis();
        $importacao = app(ImportadorDeValor::class)->importar($despesa);

        $this->expectException(AuditoriaImutavel::class);
        $importacao->update(['valor_centavos' => 1]);
    }
}
