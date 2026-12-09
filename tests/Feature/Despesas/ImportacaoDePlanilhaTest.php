<?php

namespace Tests\Feature\Despesas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Perfil;
use App\Models\PlanilhaImportada;
use App\Models\User;
use App\Planilhas\Campo;
use App\Planilhas\ImportadorDePlanilha;
use App\Planilhas\LeitorDePlanilha;
use App\Planilhas\ModeloDePlanilha;
use App\Planilhas\Planilha;
use App\Planilhas\Previa;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ImportacaoDePlanilhaTest extends TestCase
{
    private User $financeiro;

    /** @var list<string> */
    private array $temporarios = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->financeiro = User::factory()->financeiro()->create();
        $this->actingAs($this->financeiro);
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->temporarios, 'file_exists'));
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  list<list<string>>  $linhas  a primeira é o cabeçalho
     */
    private function csv(array $linhas, string $separador = ';', string $codificacao = 'UTF-8'): Planilha
    {
        $conteudo = implode("\r\n", array_map(fn (array $linha): string => implode($separador, $linha), $linhas))."\r\n";

        if ($codificacao !== 'UTF-8') {
            $conteudo = mb_convert_encoding($conteudo, $codificacao, 'UTF-8');
        }

        $caminho = tempnam(sys_get_temp_dir(), 'teste');
        file_put_contents($caminho, $conteudo);
        $this->temporarios[] = $caminho;

        return (new LeitorDePlanilha)->ler($caminho, 'despesas.csv');
    }

    private function previa(Planilha $planilha, ?int $categoriaPadrao = null, ?User $usuario = null): Previa
    {
        return app(ImportadorDePlanilha::class)->analisar(
            $planilha,
            Campo::sugerirMapeamento($planilha->cabecalhos),
            $categoriaPadrao,
            $usuario ?? $this->financeiro,
        );
    }

    private function importar(Planilha $planilha, ?int $categoriaPadrao = null): PlanilhaImportada
    {
        return app(ImportadorDePlanilha::class)->importar(
            $planilha,
            Campo::sugerirMapeamento($planilha->cabecalhos),
            $categoriaPadrao,
            $this->financeiro,
            'despesas.csv',
        );
    }

    public function test_reconhece_cabecalhos_comuns(): void
    {
        $mapeamento = Campo::sugerirMapeamento(['Data de vencimento', 'Histórico', 'Favorecido', 'Valor (R$)', 'Tipo', 'CNPJ', 'NF', 'Conta', 'Obs.', 'Coluna estranha']);

        $this->assertSame(0, $mapeamento['vencimento']);
        $this->assertSame(1, $mapeamento['descricao']);
        $this->assertSame(2, $mapeamento['fornecedor']);
        $this->assertSame(3, $mapeamento['valor']);
        $this->assertSame(4, $mapeamento['categoria']);
        $this->assertSame(5, $mapeamento['documento']);
        $this->assertSame(6, $mapeamento['numero_documento']);
        $this->assertSame(7, $mapeamento['conta']);
        $this->assertSame(8, $mapeamento['observacoes']);
        $this->assertNull($mapeamento['pago_em']);
    }

    public function test_previa_nao_grava_nada(): void
    {
        $previa = $this->previa($this->csv([
            ['Descrição', 'Fornecedor', 'Categoria', 'Valor', 'Vencimento'],
            ['Internet', 'Provedor Novo', 'Telecom', '199,90', '10/01/2026'],
        ]));

        $this->assertSame(1, $previa->quantasEntram());
        $this->assertSame(['Provedor Novo'], $previa->novos['fornecedores']);
        $this->assertSame(['Telecom'], $previa->novos['categorias']);
        $this->assertSame(0, Despesa::count());
        $this->assertSame(0, Fornecedor::count());
        $this->assertSame(0, Categoria::count());
    }

    public function test_importa_csv_brasileiro_e_cadastra_o_que_falta_uma_vez_so(): void
    {
        $registro = $this->importar($this->csv([
            ['Descrição', 'Fornecedor', 'Categoria', 'Centro de custo', 'Valor', 'Vencimento', 'Competência', 'Nº do documento'],
            ['Internet (jan)', 'Provedor Novo', 'Telecom', 'Administrativo', 'R$ 1.199,90', '10/01/2026', '12/2025', 'NF 10'],
            ['Internet (fev)', 'PROVEDOR NOVO', 'telecom', 'administrativo', '1199,90', '10/02/2026', '', 'NF 11'],
            ['Telefone', 'Operadora', 'Telecom', '', '', '2026-02-15', '', ''],
        ]));

        $this->assertSame(3, $registro->despesas_criadas);
        $this->assertSame(0, $registro->linhas_ignoradas);
        $this->assertSame(['fornecedores' => 2, 'categorias' => 1, 'centros_custo' => 1], $registro->cadastros_criados);
        $this->assertSame(2, Fornecedor::count());
        $this->assertSame(1, Categoria::count());
        $this->assertSame(1, CentroCusto::count());

        $janeiro = Despesa::firstWhere('descricao', 'Internet (jan)');
        $this->assertSame(119_990, $janeiro->valor_centavos);
        $this->assertSame('2026-01-10', $janeiro->vencimento->toDateString());
        $this->assertSame('2025-12-01', $janeiro->competencia->toDateString());
        $this->assertSame('NF 10', $janeiro->numero_documento);
        $this->assertSame(SituacaoDespesa::APagar, $janeiro->situacao);
        $this->assertSame($registro->id, $janeiro->planilha_importada_id);
        $this->assertSame($this->financeiro->id, $janeiro->criado_por);

        $this->assertSame('2026-02-01', Despesa::firstWhere('descricao', 'Internet (fev)')->competencia->toDateString());
        $this->assertSame(SituacaoDespesa::AguardandoValor, Despesa::firstWhere('descricao', 'Telefone')->situacao);

        // Tudo na trilha de ações, inclusive o registro da importação.
        $this->assertSame(3, Activity::query()->where('subject_type', Despesa::class)->where('event', 'created')->count());
        $this->assertTrue(Activity::query()->where('subject_type', PlanilhaImportada::class)->exists());
    }

    public function test_usa_os_cadastros_que_ja_existem_sem_diferenciar_acentos(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Imobiliária Central']);
        $ocupacao = Categoria::factory()->create(['nome' => 'Ocupação']);
        $aluguel = Categoria::factory()->create(['nome' => 'Aluguel', 'categoria_pai_id' => $ocupacao->id]);
        $centro = CentroCusto::factory()->create(['codigo' => 'ADM', 'nome' => 'Administrativo']);

        $this->importar($this->csv([
            ['Descrição', 'Fornecedor', 'Categoria', 'Centro de custo', 'Valor', 'Vencimento'],
            ['Aluguel janeiro', 'imobiliaria central', 'Ocupacao > Aluguel', 'adm', '8500', '10/01/2026'],
            ['Aluguel fevereiro', 'Imobiliária  Central', 'Aluguel', 'Administrativo', '8500', '10/02/2026'],
        ]));

        $this->assertSame(1, Fornecedor::count());
        $this->assertSame(2, Categoria::count());
        $this->assertSame(1, CentroCusto::count());

        foreach (Despesa::all() as $despesa) {
            $this->assertSame($fornecedor->id, $despesa->fornecedor_id);
            $this->assertSame($aluguel->id, $despesa->categoria_id);
            $this->assertSame($centro->id, $despesa->centro_custo_id);
        }
    }

    public function test_acha_o_fornecedor_pelo_cnpj_mesmo_com_outro_nome(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Fornecedor Exemplo Ltda', 'documento' => '11.222.333/0001-81']);
        $categoria = Categoria::factory()->create(['nome' => 'Tecnologia']);

        $previa = $this->previa($this->csv([
            ['Descrição', 'Fornecedor', 'CNPJ', 'Valor', 'Vencimento', 'Categoria'],
            ['Licenças', 'Exemplo', '11222333000181', '100', '10/01/2026', 'Tecnologia'],
            ['Suporte', 'Outro Nome', '12.345.678/0001-00', '100', '10/01/2026', 'Tecnologia'],
        ]));

        $this->assertSame(['Outro Nome'], $previa->novos['fornecedores']);
        $this->assertStringContainsString('inválido', $previa->linhas[1]->avisos[0]);

        $this->importar($this->csv([
            ['Descrição', 'Fornecedor', 'CNPJ', 'Valor', 'Vencimento', 'Categoria'],
            ['Licenças', 'Exemplo', '11222333000181', '100', '10/01/2026', 'Tecnologia'],
        ]));

        $this->assertSame($fornecedor->id, Despesa::sole()->fornecedor_id);
        $this->assertSame($categoria->id, Despesa::sole()->categoria_id);
    }

    public function test_cria_categoria_filha_dentro_da_pai(): void
    {
        $this->importar($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Energia', 'Utilidades › Energia', '300', '10/01/2026'],
            ['Água', 'Utilidades › Água', '80', '10/01/2026'],
        ]));

        $utilidades = Categoria::firstWhere('nome', 'Utilidades');
        $this->assertNull($utilidades->categoria_pai_id);
        $this->assertSame(2, $utilidades->subcategorias()->count());
        $this->assertSame('Utilidades › Energia', Despesa::firstWhere('descricao', 'Energia')->categoria->nomeCompleto());
    }

    public function test_categoria_em_varios_niveis(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);

        $this->importar($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Servidores', 'Setor de Tecnologia › Software › Nuvem', '520', '10/01/2026'],
            ['Backup', 'Software > Nuvem', '80', '10/01/2026'],
            ['CRM', 'Setor de Tecnologia › Software › CRM', '640', '10/01/2026'],
        ]));

        $this->assertSame($nuvem->id, Despesa::firstWhere('descricao', 'Servidores')->categoria_id);
        $this->assertSame($nuvem->id, Despesa::firstWhere('descricao', 'Backup')->categoria_id, 'Software foi posta dentro do Setor e continua sendo achada.');
        $crm = Despesa::firstWhere('descricao', 'CRM')->categoria;
        $this->assertSame($software->id, $crm->categoria_pai_id);
        $this->assertSame('Setor de Tecnologia › Software › CRM', $crm->nomeCompleto());
        $this->assertSame(4, Categoria::count());
    }

    public function test_linhas_com_erro_ficam_de_fora_com_o_motivo(): void
    {
        $pai1 = Categoria::factory()->create(['nome' => 'Escritório']);
        $pai2 = Categoria::factory()->create(['nome' => 'Fábrica']);
        Categoria::factory()->create(['nome' => 'Limpeza', 'categoria_pai_id' => $pai1->id]);
        Categoria::factory()->create(['nome' => 'Limpeza', 'categoria_pai_id' => $pai2->id]);

        $registro = $this->importar($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento', 'Pago em'],
            ['Certa', 'Material', '10', '10/01/2026', ''],
            ['', 'Material', '10', '10/01/2026', ''],
            ['Sem vencimento', 'Material', '10', '', ''],
            ['Data errada', 'Material', '10', '31/02/2026', ''],
            ['Valor errado', 'Material', 'dez reais', '10/01/2026', ''],
            ['Valor negativo', 'Material', '-10', '10/01/2026', ''],
            ['Sem categoria', '', '10', '10/01/2026', ''],
            ['Categoria ambígua', 'Limpeza', '10', '10/01/2026', ''],
            ['Paga no futuro', 'Material', '10', '10/01/2026', '20/12/2026'],
            ['Paga sem valor', 'Material', '', '10/01/2026', '05/01/2026'],
        ]));

        $this->assertSame(1, $registro->despesas_criadas);
        $this->assertSame(9, $registro->linhas_ignoradas);

        $motivos = collect($registro->ignoradas)->pluck('motivo', 'linha');
        $this->assertSame('Falta a descrição.', $motivos[3]);
        $this->assertSame('Falta o vencimento.', $motivos[4]);
        $this->assertSame('Vencimento: não é uma data: "31/02/2026".', $motivos[5]);
        $this->assertSame('Valor: não é um valor: "dez reais".', $motivos[6]);
        $this->assertSame('O valor precisa ser maior que zero.', $motivos[7]);
        $this->assertSame('Falta a categoria.', $motivos[8]);
        $this->assertStringContainsString('há mais de uma categoria "Limpeza"', $motivos[9]);
        $this->assertSame('A data de pagamento está no futuro.', $motivos[10]);
        $this->assertSame('Despesa paga precisa de valor.', $motivos[11]);

        // Linha com erro não cadastra nada.
        $this->assertSame(['categorias' => 1], $registro->cadastros_criados);
    }

    public function test_categoria_escolhida_cobre_as_linhas_sem_categoria(): void
    {
        $diversos = Categoria::factory()->create(['nome' => 'Diversos']);

        $this->importar($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Café', '', '50', '10/01/2026'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
        ]), categoriaPadrao: $diversos->id);

        $this->assertSame($diversos->id, Despesa::firstWhere('descricao', 'Café')->categoria_id);
        $this->assertSame('Telecom', Despesa::firstWhere('descricao', 'Internet')->categoria->nome);
    }

    public function test_linha_paga_entra_paga_sem_aprovacao_e_a_aberta_segue_a_regra(): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 0, incluirRecorrencias: true))->salvar();

        $this->importar($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento', 'Pago em', 'Valor pago', 'Conta de pagamento'],
            ['Aluguel novembro', 'Aluguel', '8.500,00', '10/11/2026', '09/11/2026', '8.520,00', 'Conta corrente'],
            ['Aluguel dezembro', 'Aluguel', '8.500,00', '10/12/2026', '', '', ''],
        ]));

        $paga = Despesa::firstWhere('descricao', 'Aluguel novembro');
        $this->assertSame(SituacaoDespesa::Paga, $paga->situacao);
        $this->assertNull($paga->aprovacao);
        $this->assertSame(852_000, $paga->pagamentoValido->valor_centavos);
        $this->assertSame('2026-11-09', $paga->pagamentoValido->pago_em->toDateString());
        $this->assertSame('Conta corrente', $paga->pagamentoValido->conta->nome);
        $this->assertSame(1, ContaPagamento::count());

        $aberta = Despesa::firstWhere('descricao', 'Aluguel dezembro');
        $this->assertSame(SituacaoAprovacao::Pendente, $aberta->aprovacao);
    }

    public function test_quem_nao_registra_pagamentos_nao_importa_linha_paga(): void
    {
        $perfil = Perfil::create(['name' => 'Lançador', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['despesas.ver', 'despesas.editar', 'despesas.importar']);
        $lancador = User::factory()->create();
        $lancador->assignRole($perfil);

        $previa = $this->previa($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento', 'Pago em'],
            ['Paga', 'Aluguel', '10', '10/01/2026', '10/01/2026'],
            ['Aberta', 'Aluguel', '10', '10/01/2026', ''],
        ]), usuario: $lancador);

        $this->assertSame(1, $previa->quantasEntram());
        $this->assertStringContainsString('não registra pagamentos', $previa->linhas[0]->motivo());
    }

    public function test_importar_de_novo_nao_duplica(): void
    {
        $linhas = [
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
            ['Energia', 'Utilidades', '300', '10/01/2026'],
        ];

        $primeira = $this->importar($this->csv($linhas));
        $this->assertSame(3, $primeira->despesas_criadas);

        $previa = $this->previa($this->csv($linhas));
        $this->assertSame(0, $previa->quantasEntram());
        $this->assertSame(3, $previa->quantasDuplicadas());

        $this->expectException(OperacaoInvalida::class);
        $this->importar($this->csv($linhas));
    }

    public function test_linhas_iguais_na_mesma_planilha_entram_com_aviso(): void
    {
        $previa = $this->previa($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
        ]));

        $this->assertSame(2, $previa->quantasEntram());
        $this->assertSame(['Igual à linha 2. As duas entram.'], $previa->linhas[1]->avisos);
    }

    public function test_despesa_cancelada_nao_conta_como_repetida(): void
    {
        $despesa = Despesa::factory()->create(['descricao' => 'Internet', 'valor_centavos' => 10_000, 'vencimento' => '2026-01-10']);
        $despesa->cancelar('Lançada errada');

        $previa = $this->previa($this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['Internet', 'Telecom', '100', '10/01/2026'],
        ]));

        $this->assertSame(1, $previa->quantasEntram());
    }

    public function test_le_csv_com_virgula_e_no_formato_antigo_do_excel(): void
    {
        $planilha = $this->csv([
            ['Descrição', 'Categoria', 'Valor', 'Vencimento'],
            ['"Manutenção, ar-condicionado"', 'Serviços', '"1.234,56"', '10/01/2026'],
        ], separador: ',', codificacao: 'Windows-1252');

        $this->assertSame(['Descrição', 'Categoria', 'Valor', 'Vencimento'], $planilha->cabecalhos);

        $previa = $this->previa($planilha);
        $this->assertSame('Manutenção, ar-condicionado', $previa->linhas[0]->descricao);
        $this->assertSame(123_456, $previa->linhas[0]->valorCentavos);
    }

    public function test_importa_a_planilha_modelo_em_excel(): void
    {
        $caminho = (new ModeloDePlanilha)->gerar();
        $this->temporarios[] = $caminho;
        $planilha = (new LeitorDePlanilha)->ler($caminho, ModeloDePlanilha::NOME);

        $previa = $this->previa($planilha);

        $this->assertSame(2, $previa->quantasEntram(), (string) $previa->linhas[0]->motivo());
        $this->assertSame(1, $previa->quantasPagas());
        $this->assertSame(970_050, $previa->totalCentavos());
        $this->assertSame('2026-01-10', $previa->linhas[0]->vencimento->toDateString());
        $this->assertSame(['Ocupação', 'Ocupação › Aluguel', 'Tecnologia'], $previa->novos['categorias']);
    }

    public function test_recusa_arquivo_vazio_grande_ou_de_outro_tipo(): void
    {
        $leitor = new LeitorDePlanilha;

        try {
            $leitor->ler(__FILE__, 'despesas.xls');
            $this->fail('Aceitou .xls');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('salve como .xlsx', $erro->getMessage());
        }

        try {
            $this->csv([['Descrição', 'Valor']]);
            $this->fail('Aceitou planilha sem linhas');
        } catch (OperacaoInvalida $erro) {
            $this->assertStringContainsString('vazia', $erro->getMessage());
        }

        $linhas = [['Descrição', 'Vencimento']];

        for ($i = 0; $i <= LeitorDePlanilha::MAXIMO_DE_LINHAS; $i++) {
            $linhas[] = ["Despesa {$i}", '10/01/2026'];
        }

        $this->expectExceptionMessage('passa de 2000 linhas');
        $this->csv($linhas);
    }

    public function test_exige_as_colunas_obrigatorias(): void
    {
        $planilha = $this->csv([
            ['Descrição', 'Valor'],
            ['Internet', '100'],
        ]);

        $this->expectExceptionMessage('Escolha a coluna de "Vencimento".');
        $this->previa($planilha);
    }
}
