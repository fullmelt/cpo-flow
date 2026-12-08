<?php

namespace Tests\Feature\Faturas;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Exceptions\OperacaoInvalida;
use App\Faturas\FalhaNaLeitura;
use App\Faturas\LeitorDeFaturas;
use App\Faturas\LeituraDeFatura;
use App\Jobs\LerFatura;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\User;
use App\Support\Arquivos;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\LeitorFalso;
use Tests\TestCase;

class ConciliacaoDeFaturasTest extends TestCase
{
    private Fornecedor $operadora;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        Storage::fake('local');

        $this->operadora = Fornecedor::factory()->create(['nome' => 'Operadora Exemplo', 'documento' => '11.222.333/0001-81']);
    }

    private function fatura(): FaturaRecebida
    {
        Arquivos::disco()->put('faturas/2026/12/teste.pdf', '%PDF-1.7 conteúdo');

        return FaturaRecebida::factory()->create(['nome_arquivo' => 'operadora-novembro.pdf', 'caminho' => 'faturas/2026/12/teste.pdf']);
    }

    private function despesaEsperada(array $atributos = []): Despesa
    {
        return Despesa::factory()->create($atributos + [
            'descricao' => 'Linhas móveis (11/2026)',
            'fornecedor_id' => $this->operadora->id,
            'valor_centavos' => null,
            'competencia' => '2026-11-01',
            'vencimento' => '2026-12-01',
        ]);
    }

    private function ler(FaturaRecebida $fatura, array $dados = []): FaturaRecebida
    {
        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que($dados));
        LerFatura::dispatch($fatura);

        return $fatura->refresh();
    }

    public function test_lanca_sozinho_quando_ha_uma_despesa_esperada(): void
    {
        $despesa = $this->despesaEsperada();
        $fatura = $this->ler($this->fatura());

        $despesa->refresh();

        $this->assertSame(SituacaoFatura::Lancada, $fatura->situacao);
        $this->assertSame($despesa->id, $fatura->despesa_id);
        $this->assertNull($fatura->resolvida_por);
        $this->assertSame(48790, $despesa->valor_centavos);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
        // Vale o vencimento que está na fatura, não o previsto pela recorrência.
        $this->assertSame('2026-12-15', $despesa->vencimento->toDateString());
        $this->assertSame('FAT-123', $despesa->numero_documento);
        $this->assertCount(1, $despesa->anexos);
        $this->assertSame('operadora-novembro.pdf', $despesa->nomes_anexos[$despesa->anexos[0]]);
        Arquivos::disco()->assertExists($despesa->anexos[0]);
        // O anexo é uma cópia: o arquivo da fatura continua onde estava.
        $this->assertNotSame($fatura->caminho, $despesa->anexos[0]);
    }

    public function test_sem_mes_de_referencia_casa_pelo_mes_do_vencimento(): void
    {
        $despesa = $this->despesaEsperada();
        $fatura = $this->ler($this->fatura(), ['competencia' => null, 'vencimento' => '2026-12-20']);

        $this->assertSame(SituacaoFatura::Lancada, $fatura->situacao);
        $this->assertSame($despesa->id, $fatura->despesa_id);
    }

    public function test_cnpj_de_filial_casa_pela_raiz(): void
    {
        $this->despesaEsperada();
        $fatura = $this->ler($this->fatura(), ['fornecedor_documento' => '11222333000262']);

        $this->assertSame(SituacaoFatura::Lancada, $fatura->situacao);
        $this->assertSame($this->operadora->id, $fatura->fornecedor_id);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    #[DataProvider('duvidas')]
    public function test_duvida_vai_para_conferencia_sem_tocar_na_despesa(array $dados, string $trecho): void
    {
        $despesa = $this->despesaEsperada();
        $fatura = $this->ler($this->fatura(), $dados);

        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->situacao);
        $this->assertStringContainsString($trecho, $fatura->motivo);
        $this->assertNull($fatura->despesa_id);
        $this->assertNull($despesa->refresh()->valor_centavos);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function duvidas(): array
    {
        return [
            'não é cobrança' => [['eh_cobranca' => false], 'não parece uma fatura'],
            'sem valor' => [['valor_total' => null], 'ler o valor'],
            'valor fora do formato' => [['valor_total' => '1.234,56'], 'ler o valor'],
            'sem CNPJ' => [['fornecedor_documento' => null], 'ler o CNPJ'],
            'fornecedor desconhecido' => [['fornecedor_documento' => '99888777000166'], 'Nenhum fornecedor cadastrado'],
            'outro mês' => [['competencia' => '2026-10', 'vencimento' => '2026-11-15'], 'Nenhuma despesa aguardando valor'],
            'sem mês nem vencimento' => [['competencia' => null, 'vencimento' => null], 'mês de referência'],
        ];
    }

    public function test_fornecedor_novo_e_cadastrado_com_os_dados_da_fatura(): void
    {
        $fatura = $this->ler($this->fatura(), ['fornecedor_nome' => 'Nuvem Telecom Ltda', 'fornecedor_documento' => '02558157000162']);

        $fornecedor = Fornecedor::firstWhere('documento', '02.558.157/0001-62');
        $this->assertNotNull($fornecedor);
        $this->assertSame('Nuvem Telecom Ltda', $fornecedor->nome);
        $this->assertStringContainsString('operadora-novembro.pdf', $fornecedor->observacoes);
        $this->assertSame($fornecedor->id, $fatura->fornecedor_id);
        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->situacao);
        $this->assertStringContainsString('Fornecedor novo: Nuvem Telecom Ltda', $fatura->motivo);

        // A fatura seguinte do mesmo fornecedor não cadastra outro.
        $this->ler($this->fatura(), ['fornecedor_nome' => 'NUVEM TELECOM', 'fornecedor_documento' => '02.558.157/0001-62']);
        $this->assertSame(1, Fornecedor::where('documento', '02.558.157/0001-62')->count());
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    #[DataProvider('semCadastroAutomatico')]
    public function test_nao_cadastra_fornecedor_sem_dados_confiaveis(array $dados): void
    {
        $this->ler($this->fatura(), $dados);

        $this->assertSame(1, Fornecedor::count());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function semCadastroAutomatico(): array
    {
        return [
            'CNPJ com dígito errado' => [['fornecedor_documento' => '99888777000166']],
            'documento repetido' => [['fornecedor_documento' => '11111111111111']],
            'sem nome' => [['fornecedor_nome' => null, 'fornecedor_documento' => '02558157000162']],
            'não é cobrança' => [['eh_cobranca' => false, 'fornecedor_documento' => '02558157000162']],
        ];
    }

    public function test_duas_despesas_possiveis_vai_para_conferencia(): void
    {
        $this->despesaEsperada();
        $this->despesaEsperada(['descricao' => 'Internet (11/2026)']);

        $fatura = $this->ler($this->fatura());

        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->situacao);
        $this->assertStringContainsString('Há 2 despesas', $fatura->motivo);
    }

    public function test_despesa_que_ja_tem_valor_nao_e_sobrescrita_sozinha(): void
    {
        $despesa = $this->despesaEsperada(['valor_centavos' => 40000]);
        $fatura = $this->ler($this->fatura());

        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->situacao);
        $this->assertSame(40000, $despesa->refresh()->valor_centavos);
    }

    public function test_falha_definitiva_marca_falha_e_ler_de_novo_resolve(): void
    {
        $this->despesaEsperada();
        $fatura = $this->fatura();

        $this->app->instance(LeitorDeFaturas::class, new LeitorFalso(new FalhaNaLeitura('A Anthropic recusou a chave da API.', definitiva: true)));
        LerFatura::dispatch($fatura);

        $this->assertSame(SituacaoFatura::Falha, $fatura->refresh()->situacao);
        $this->assertStringContainsString('recusou a chave', $fatura->motivo);

        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que([]));
        $fatura->lerDeNovo();

        $this->assertSame(SituacaoFatura::Lancada, $fatura->refresh()->situacao);
    }

    public function test_quem_confere_pode_lancar_corrigindo_o_valor(): void
    {
        $financeiro = User::factory()->financeiro()->create();
        $despesa = $this->despesaEsperada(['valor_centavos' => 40000]);
        $fatura = $this->ler($this->fatura());

        $fatura->lancarEm($despesa, valorCentavos: 50000, por: $financeiro->id);

        $this->assertSame(50000, $despesa->refresh()->valor_centavos);
        $this->assertSame(SituacaoFatura::Lancada, $fatura->refresh()->situacao);
        $this->assertSame($financeiro->id, $fatura->resolvida_por);
        $this->assertNull($fatura->motivo);
    }

    public function test_nao_lanca_em_despesa_paga_nem_fatura_ja_resolvida(): void
    {
        $paga = $this->despesaEsperada(['valor_centavos' => 40000]);
        $paga->registrarPagamento(['pago_em' => '2026-12-01', 'valor_centavos' => 40000]);
        $fatura = $this->ler($this->fatura());

        try {
            $fatura->lancarEm($paga);
            $this->fail('Deveria recusar despesa paga.');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('já está paga', $erro->getMessage());
        }

        $fatura->descartar('Fatura em duplicidade');
        $this->assertSame(SituacaoFatura::Descartada, $fatura->refresh()->situacao);

        $this->expectException(OperacaoInvalida::class);
        $fatura->lancarEm($this->despesaEsperada());
    }

    public function test_cria_despesa_nova_a_partir_da_fatura(): void
    {
        $financeiro = User::factory()->financeiro()->create();
        $fatura = $this->ler($this->fatura());
        $this->assertSame(SituacaoFatura::ParaConferir, $fatura->situacao);

        $despesa = $fatura->criarDespesa([
            'descricao' => 'Linhas móveis novembro',
            'categoria_id' => Categoria::factory()->create()->id,
            'valor_centavos' => 48790,
            'vencimento' => '2026-12-15',
        ], $financeiro->id);

        $this->assertSame($this->operadora->id, $despesa->fornecedor_id);
        $this->assertSame('2026-11-01', $despesa->competencia->toDateString());
        $this->assertSame($financeiro->id, $despesa->criado_por);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
        $this->assertCount(1, $despesa->anexos);
        $this->assertSame($despesa->id, $fatura->refresh()->despesa_id);
    }

    public function test_leitura_descarta_o_que_vem_fora_do_formato(): void
    {
        $leitura = LeituraDeFatura::deResposta([
            'eh_cobranca' => true,
            'fornecedor_documento' => '123',
            'valor_total' => '1234.5',
            'vencimento' => '15/12/2026',
            'competencia' => '2026-13',
            'linha_digitavel' => '23790.12345 60000.123456 78901.234567 1 99990000048790',
        ]);

        $this->assertNull($leitura->fornecedorDocumento);
        $this->assertSame(123450, $leitura->valorCentavos);
        $this->assertNull($leitura->vencimento);
        $this->assertNull($leitura->competencia);
        $this->assertSame('23790123456000012345678901234567199990000048790', $leitura->linhaDigitavel);

        // Sequência de dígitos que não tem tamanho de linha digitável nem cabe na coluna.
        $this->assertNull(LeituraDeFatura::deResposta(['linha_digitavel' => str_repeat('1', 80)])->linhaDigitavel);
    }
}
