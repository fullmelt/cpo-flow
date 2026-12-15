<?php

namespace Tests\Feature\Relatorios;

use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use App\Relatorios\Relatorio;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class RelatoriosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
    }

    private function despesa(string $competencia, int $centavos, array $dados = []): Despesa
    {
        return Despesa::factory()->create([
            'competencia' => "{$competencia}-01",
            'vencimento' => "{$competencia}-10",
            'valor_centavos' => $centavos,
        ] + $dados);
    }

    /**
     * @return list<list<mixed>>
     */
    private function lerXlsx(string $conteudo): array
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($arquivo, $conteudo);
        $leitor = new Reader;
        $leitor->open($arquivo);
        $linhas = [];

        foreach ($leitor->getSheetIterator() as $aba) {
            foreach ($aba->getRowIterator() as $linha) {
                $linhas[] = $linha->toArray();
            }
        }

        $leitor->close();
        unlink($arquivo);

        return $linhas;
    }

    public function test_gasto_por_categoria_de_cima_mes_a_mes(): void
    {
        $telefonia = Categoria::factory()->create(['nome' => 'Telefonia']);
        $moveis = Categoria::factory()->create(['nome' => 'Linhas móveis', 'categoria_pai_id' => $telefonia->id]);
        $aluguel = Categoria::factory()->create(['nome' => 'Aluguel']);

        $this->despesa('2026-11', 10_000, ['categoria_id' => $telefonia->id]);
        $this->despesa('2026-12', 2_500, ['categoria_id' => $moveis->id]);
        $this->despesa('2026-12', 50_000, ['categoria_id' => $aluguel->id]);
        $this->despesa('2026-12', 9_999, ['categoria_id' => $aluguel->id])->cancelar('duplicada');
        $this->despesa('2026-12', 0, ['categoria_id' => $aluguel->id])->forceFill(['valor_centavos' => null, 'situacao' => 'aguardando_valor'])->saveQuietly();
        $this->despesa('2025-10', 77_700, ['categoria_id' => $aluguel->id]); // fora do período

        $relatorio = Relatorio::dosParametros(['de' => '2026-11', 'ate' => '2026-12']);

        $this->assertSame([
            ['nome' => 'Aluguel', 'valores' => [0, 50_000], 'total' => 50_000],
            ['nome' => 'Telefonia', 'valores' => [10_000, 2_500], 'total' => 12_500],
        ], $relatorio->linhas());
        $this->assertSame([10_000, 52_500], $relatorio->totaisPorMes());
        $this->assertSame(62_500, $relatorio->total());
        $this->assertSame(1, $relatorio->semValor());

        $detalhado = Relatorio::dosParametros(['de' => '2026-11', 'ate' => '2026-12', 'agrupar' => 'subcategoria']);
        $this->assertSame(['Aluguel', 'Telefonia', 'Telefonia › Linhas móveis'], array_column($detalhado->linhas(), 'nome'));
    }

    public function test_pago_pela_data_do_pagamento_por_conta_sem_estornados(): void
    {
        $banco = ContaPagamento::factory()->create(['nome' => 'Banco A']);
        $paga = $this->despesa('2026-10', 30_000);
        $paga->registrarPagamento(['pago_em' => '2026-11-05', 'valor_centavos' => 30_000, 'conta_pagamento_id' => $banco->id]);
        $semConta = $this->despesa('2026-11', 1_000);
        $semConta->registrarPagamento(['pago_em' => '2026-12-01', 'valor_centavos' => 1_000]);
        $estornada = $this->despesa('2026-11', 5_000);
        $estornada->registrarPagamento(['pago_em' => '2026-12-02', 'valor_centavos' => 5_000, 'conta_pagamento_id' => $banco->id]);
        $estornada->estornarPagamento('pago em duplicidade');
        $this->despesa('2026-12', 8_000); // em aberto: não entra no pago

        $relatorio = Relatorio::dosParametros(['de' => '2026-11', 'ate' => '2026-12', 'agrupar' => 'conta', 'base' => 'competencia']);

        $this->assertSame('pagamento', $relatorio->base, 'conta só existe no pago');
        $this->assertSame([
            ['nome' => 'Banco A', 'valores' => [30_000, 0], 'total' => 30_000],
            ['nome' => 'Sem conta informada', 'valores' => [0, 1_000], 'total' => 1_000],
        ], $relatorio->linhas());
        $this->assertSame(0, $relatorio->semValor());
    }

    public function test_periodo_invertido_ou_longo_demais_e_corrigido(): void
    {
        $invertido = Relatorio::dosParametros(['de' => '2026-12', 'ate' => '2026-06']);
        $this->assertSame(['2026-06', '2026-12'], [$invertido->de->format('Y-m'), $invertido->ate->format('Y-m')]);

        $longo = Relatorio::dosParametros(['de' => '2020-01', 'ate' => '2026-12']);
        $this->assertCount(Relatorio::MAXIMO_DE_MESES, $longo->meses());
        $this->assertSame('2025-01', $longo->de->format('Y-m'));

        $padrao = Relatorio::dosParametros(['agrupar' => 'x', 'base' => 'y', 'de' => 'abc']);
        $this->assertSame(['categoria', 'competencia', '2026-01', '2026-12'], [$padrao->agrupar, $padrao->base, $padrao->de->format('Y-m'), $padrao->ate->format('Y-m')]);
    }

    public function test_dados_do_relatorio_para_a_tela(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Nuvem Telecom']);
        $this->despesa('2026-12', 12_345, ['fornecedor_id' => $fornecedor->id]);

        $this->actingAs(User::factory()->consulta()->create())
            ->getJson('/dados/relatorios?agrupar=fornecedor&de=2026-10&ate=2026-12')
            ->assertOk()
            ->assertJsonPath('filtros.agrupar', 'fornecedor')
            ->assertJsonPath('meses.2.rotulo', 'dez/26')
            ->assertJsonPath('linhas.0.nome', 'Nuvem Telecom')
            ->assertJsonPath('linhas.0.valores', [0, 0, 12_345])
            ->assertJsonPath('total', 12_345)
            ->assertJsonPath('media', 4_115)
            ->assertJsonPath('titulo', 'Gasto por competência por fornecedor, out/26 a dez/26');
    }

    public function test_relatorio_em_excel_com_numeros_e_linha_de_total(): void
    {
        $centro = CentroCusto::factory()->create(['nome' => 'Comercial', 'codigo' => null]);
        $this->despesa('2026-11', 100_050, ['centro_custo_id' => $centro->id]);
        $this->despesa('2026-12', 25, ['centro_custo_id' => null]);
        $usuario = User::factory()->financeiro()->create();

        $resposta = $this->actingAs($usuario)->get('/relatorios/exportar?agrupar=centro&de=2026-11&ate=2026-12&formato=xlsx');

        $resposta->assertOk()->assertDownload('relatorio-competencia-centro-2026-11-a-2026-12.xlsx');
        $linhas = $this->lerXlsx($resposta->streamedContent());

        $this->assertSame(['Centro de custo', '11/2026', '12/2026', 'Total'], $linhas[0]);
        $this->assertSame(['Comercial', 1000.5, 0, 1000.5], $linhas[1]);
        $this->assertSame(['Sem centro de custo', 0, 0.25, 0.25], $linhas[2]);
        $this->assertSame(['Total', 1000.5, 0.25, 1000.75], $linhas[3]);

        $atividade = Activity::query()->where('event', 'exportacao')->sole();
        $this->assertSame($usuario->id, $atividade->causer_id);
        $this->assertSame('Relatório', $atividade->description);
        $this->assertSame('XLSX', $atividade->properties['attributes']['formato']);
        $this->assertStringContainsString('agrupado por: Centro de custo', $atividade->properties['attributes']['recorte']);
    }

    public function test_lista_de_despesas_em_csv_com_filtros_e_texto_seguro(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => '=HYPERLINK("https://golpe.test")', 'documento' => '12.345.678/0001-90']);
        $paga = $this->despesa('2026-11', 123_456, ['descricao' => 'Internet; fibra', 'fornecedor_id' => $fornecedor->id]);
        $paga->registrarPagamento(['pago_em' => '2026-11-12', 'valor_centavos' => 123_456]);
        $this->despesa('2026-12', 500, ['descricao' => 'Outra paga?']);
        $usuario = User::factory()->consulta()->create();

        $resposta = $this->actingAs($usuario)->get('/despesas/exportar?aba=pagas&formato=csv');

        $resposta->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $resposta->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $linhas = array_map(fn (string $l) => str_getcsv($l, ';', '"', ''), explode("\n", trim(substr($csv, 3))));

        $this->assertCount(2, $linhas, 'cabeçalho e a única paga');
        $this->assertSame('Descrição', $linhas[0][1]);
        $linha = array_combine($linhas[0], $linhas[1]);
        $this->assertSame('Internet; fibra', $linha['Descrição']);
        $this->assertSame('\'=HYPERLINK("https://golpe.test")', $linha['Fornecedor']);
        $this->assertSame('11/2026', $linha['Competência']);
        $this->assertSame('10/11/2026', $linha['Vencimento']);
        $this->assertSame('1234,56', $linha['Valor (R$)']);
        $this->assertSame('Paga', $linha['Situação']);
        $this->assertSame('12/11/2026', $linha['Pago em']);
        $this->assertSame('1234,56', $linha['Valor pago (R$)']);

        $atividade = Activity::query()->where('event', 'exportacao')->sole();
        $this->assertSame('Lista de despesas', $atividade->description);
        $this->assertSame(1, $atividade->properties['attributes']['linhas']);
        $this->assertSame('aba: Pagas', $atividade->properties['attributes']['recorte']);
    }

    public function test_lista_em_excel_nao_vira_formula(): void
    {
        $this->despesa('2026-12', 1_000, ['descricao' => '=1+1']);

        $resposta = $this->actingAs(User::factory()->consulta()->create())->get('/despesas/exportar?aba=todas');

        $resposta->assertOk()->assertDownload('despesas-2026-12-15.xlsx');
        $linhas = $this->lerXlsx($resposta->streamedContent());
        $this->assertSame('=1+1', $linhas[1][1]);
        $this->assertEquals(10, $linhas[1][8]);
        $this->assertSame('2026-12-01', $linhas[1][6]->format('Y-m-d'));
    }

    public function test_trilha_de_acoes_mostra_a_exportacao(): void
    {
        $admin = User::factory()->administrador()->create();
        $this->actingAs($admin)->get('/despesas/exportar?formato=csv')->assertOk();

        $this->getJson('/dados/auditoria/acoes?evento=exportacao')
            ->assertOk()
            ->assertJsonPath('itens.0.eventoRotulo', 'Exportação')
            ->assertJsonPath('itens.0.registro', 'Lista de despesas')
            ->assertJsonPath('itens.0.quem', $admin->name);
    }

    public function test_tela_de_relatorios_e_menu(): void
    {
        $this->actingAs(User::factory()->consulta()->create())
            ->get('/relatorios')
            ->assertOk()
            ->assertSee('Relatórios');
    }
}
