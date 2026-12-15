<?php

namespace Tests\Feature\Despesas;

use App\Filament\Resources\Despesas\Pages\ListDespesas;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\PlanilhaImportada;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TelaDeImportacaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->financeiro()->create());
    }

    private function arquivo(string $conteudo, string $nome = 'despesas.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, $conteudo);
    }

    /**
     * @return array<string, mixed>
     */
    private function enviar(string $conteudo, string $nome = 'despesas.csv'): array
    {
        return $this->post('/dados/planilhas/arquivo', ['planilha' => $this->arquivo($conteudo, $nome)], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();
    }

    public function test_envia_confere_e_importa(): void
    {
        $csv = "Data de vencimento;Histórico;Valor (R$);Tipo;Situação\n"
            ."10/01/2026;Internet;199,90;Telecom;ok\n"
            ."15/01/2026;Energia;;Utilidades;ok\n"
            .";Sem data;10;Telecom;ok\n";

        $this->get('/importar-planilha')->assertOk()->assertSee('Importar planilha');
        $this->getJson('/dados/planilhas')->assertOk()->assertJsonPath('campos.0.valor', 'descricao');

        $envio = $this->enviar($csv);
        $this->assertSame('despesas.csv', $envio['nomeArquivo']);
        $this->assertSame(3, $envio['linhas']);
        $this->assertSame('Internet', $envio['amostra'][0]['valores'][1]);
        $this->assertSame(0, $envio['sugestao']['vencimento']);
        $this->assertSame(1, $envio['sugestao']['descricao']);
        $this->assertSame(2, $envio['sugestao']['valor']);
        $this->assertSame(3, $envio['sugestao']['categoria']);
        $this->assertNull($envio['sugestao']['observacoes']);
        // O caminho no disco nunca vai para a tela.
        $this->assertStringNotContainsString('planilhas/', json_encode($envio));

        $escolha = ['token' => $envio['token'], 'colunas' => $envio['sugestao']];

        $previa = $this->postJson('/dados/planilhas/previa', $escolha)->assertOk();
        $previa->assertJsonPath('resumo.entram', 2)
            ->assertJsonPath('resumo.comErro', 1)
            ->assertJsonPath('deFora.0.motivo', 'Falta o vencimento.')
            ->assertJsonPath('novos.0.titulo', 'Categorias');
        $this->assertContains('Utilidades', $previa->json('novos.0.nomes'));
        $this->assertSame(0, Despesa::count());

        $this->postJson('/dados/planilhas', $escolha)
            ->assertOk()
            ->assertJsonPath('titulo', '2 despesas importadas')
            ->assertJsonPath('registro.criadas', 2)
            ->assertJsonPath('registro.ignoradas', 1);

        $registro = PlanilhaImportada::sole();
        $this->assertSame('despesas.csv', $registro->nome_arquivo);
        Storage::disk('local')->assertExists($registro->arquivo);
        $this->assertSame(2, Despesa::where('planilha_importada_id', $registro->id)->count());

        // Depois de importar, o mesmo envio não serve mais.
        $this->postJson('/dados/planilhas', $escolha)->assertUnprocessable();
        $this->getJson('/dados/planilhas')->assertJsonPath('historico.0.nomeArquivo', 'despesas.csv');
    }

    public function test_coluna_obrigatoria_sem_escolha_nao_avanca(): void
    {
        $envio = $this->enviar("Coisa;Outra\nInternet;10\n");

        $this->postJson('/dados/planilhas/previa', ['token' => $envio['token'], 'colunas' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['colunas.descricao', 'colunas.vencimento']);
    }

    public function test_arquivo_ilegivel_ou_de_outro_tipo_nao_fica_guardado(): void
    {
        $this->post('/dados/planilhas/arquivo', ['planilha' => $this->arquivo('isto não é excel', 'despesas.xlsx')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['planilha']);

        $this->post('/dados/planilhas/arquivo', ['planilha' => $this->arquivo('x', 'despesas.pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['planilha']);

        $this->assertSame([], Storage::disk('local')->allFiles('planilhas'));
    }

    public function test_novo_envio_substitui_o_anterior_e_codigo_errado_e_recusado(): void
    {
        $primeiro = $this->enviar("Descrição;Vencimento\nCafé;10/01/2026\n");
        $segundo = $this->enviar("Descrição;Vencimento\nChá;11/01/2026\n");

        $this->assertCount(1, Storage::disk('local')->allFiles('planilhas'));

        $this->postJson('/dados/planilhas/previa', ['token' => $primeiro['token'], 'colunas' => $primeiro['sugestao']])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A planilha enviada não está mais disponível. Envie o arquivo de novo.');

        $this->postJson('/dados/planilhas/previa', ['token' => $segundo['token'], 'colunas' => $segundo['sugestao']])->assertOk();
    }

    public function test_categoria_escolhida_para_as_linhas_sem_categoria(): void
    {
        $diversos = Categoria::factory()->create(['nome' => 'Diversos']);
        $desativada = Categoria::factory()->create(['ativo' => false]);
        $envio = $this->enviar("Descrição;Vencimento\nCafé;10/01/2026\n");
        $escolha = ['token' => $envio['token'], 'colunas' => $envio['sugestao']];

        $this->postJson('/dados/planilhas/previa', $escolha)->assertJsonPath('resumo.entram', 0);
        $this->postJson('/dados/planilhas', $escolha)->assertUnprocessable();

        $this->postJson('/dados/planilhas/previa', $escolha + ['categoriaPadraoId' => $desativada->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categoriaPadraoId']);

        $this->postJson('/dados/planilhas', $escolha + ['categoriaPadraoId' => $diversos->id])->assertOk();

        $this->assertSame($diversos->id, Despesa::sole()->categoria_id);
    }

    public function test_baixa_a_planilha_modelo(): void
    {
        $this->get('/dados/planilhas/modelo')->assertOk()->assertDownload('modelo-de-despesas.xlsx');
    }

    public function test_lista_de_despesas_leva_a_importacao_e_filtra_pela_planilha(): void
    {
        $planilha = PlanilhaImportada::create([
            'nome_arquivo' => 'historico.xlsx',
            'linhas' => 1,
            'despesas_criadas' => 1,
            'despesas_pagas' => 0,
            'linhas_ignoradas' => 0,
        ]);
        $importada = Despesa::factory()->create(['planilha_importada_id' => $planilha->id]);
        $lancada = Despesa::factory()->create();

        Livewire::test(ListDespesas::class)
            ->assertActionVisible('importar')
            ->assertActionHasUrl('importar', route('importar-planilha'))
            ->set('activeTab', 'todas')
            ->filterTable('planilha_importada_id', $planilha->id)
            ->assertCanSeeTableRecords([$importada])
            ->assertCanNotSeeTableRecords([$lancada]);

        $historico = $this->getJson('/dados/planilhas')->assertOk()->json('historico.0');
        $this->assertSame('historico.xlsx', $historico['nomeArquivo']);
        $this->assertSame(route('despesas', ['aba' => 'todas', 'planilha' => $planilha->id]), $historico['despesas']);
        $this->getJson('/dados/despesas?aba=todas&planilha='.$planilha->id)
            ->assertOk()
            ->assertJsonPath('quantidade', 1)
            ->assertJsonPath('despesas.0.id', $importada->id);

        $this->actingAs(User::factory()->consulta()->create());

        Livewire::test(ListDespesas::class)->assertActionHidden('importar');
        $this->get('/importar-planilha')->assertForbidden();
        $this->post('/dados/planilhas/arquivo', ['planilha' => $this->arquivo("a;b\n1;2\n")], ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/dados/planilhas/modelo')->assertForbidden();
    }
}
