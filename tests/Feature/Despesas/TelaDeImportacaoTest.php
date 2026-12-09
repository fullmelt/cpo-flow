<?php

namespace Tests\Feature\Despesas;

use App\Filament\Resources\Despesas\Pages\ImportarDespesas;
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

    public function test_envia_confere_e_importa(): void
    {
        $csv = "Data de vencimento;Histórico;Valor (R$);Tipo;Situação\n"
            ."10/01/2026;Internet;199,90;Telecom;ok\n"
            ."15/01/2026;Energia;;Utilidades;ok\n"
            .";Sem data;10;Telecom;ok\n";

        $pagina = Livewire::test(ImportarDespesas::class)
            ->fillForm(['planilha' => $this->arquivo($csv)])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertWizardCurrentStep(2)
            ->assertSee('Primeiras linhas da planilha')
            ->assertSchemaStateSet([
                'colunas.vencimento' => 0,
                'colunas.descricao' => 1,
                'colunas.valor' => 2,
                'colunas.categoria' => 3,
                'colunas.observacoes' => null,
            ])
            ->goToNextWizardStep()
            ->assertWizardCurrentStep(3)
            ->assertSee('Despesas que entram')
            ->assertSee('Falta o vencimento.')
            ->assertSee('Utilidades');

        $this->assertSame(0, Despesa::count());

        $pagina->call('importar')->assertHasNoErrors()->assertNotified('2 despesas importadas');

        $registro = PlanilhaImportada::sole();
        $this->assertSame('despesas.csv', $registro->nome_arquivo);
        $this->assertSame(2, $registro->despesas_criadas);
        $this->assertSame(1, $registro->linhas_ignoradas);
        Storage::disk('local')->assertExists($registro->arquivo);
        $this->assertSame(2, Despesa::where('planilha_importada_id', $registro->id)->count());

        $pagina->assertRedirect();
    }

    public function test_coluna_obrigatoria_sem_escolha_nao_avanca(): void
    {
        Livewire::test(ImportarDespesas::class)
            ->fillForm(['planilha' => $this->arquivo("Coisa;Outra\nInternet;10\n")])
            ->goToNextWizardStep()
            ->assertWizardCurrentStep(2)
            ->goToNextWizardStep()
            ->assertHasFormErrors(['colunas.descricao' => 'required', 'colunas.vencimento' => 'required'])
            ->assertWizardCurrentStep(2);
    }

    public function test_arquivo_ilegivel_nao_avanca_e_nao_fica_guardado(): void
    {
        Livewire::test(ImportarDespesas::class)
            ->fillForm(['planilha' => $this->arquivo('isto não é excel', 'despesas.xlsx')])
            ->goToNextWizardStep()
            ->assertNotified('Não deu para usar esta planilha')
            ->assertWizardCurrentStep(1);

        $this->assertSame([], Storage::disk('local')->allFiles('planilhas'));
    }

    public function test_categoria_escolhida_para_as_linhas_sem_categoria(): void
    {
        $diversos = Categoria::factory()->create(['nome' => 'Diversos']);

        Livewire::test(ImportarDespesas::class)
            ->fillForm(['planilha' => $this->arquivo("Descrição;Vencimento\nCafé;10/01/2026\n")])
            ->goToNextWizardStep()
            ->fillForm(['categoria_padrao' => $diversos->id])
            ->goToWizardStep(3)
            ->assertWizardCurrentStep(3)
            ->call('importar');

        $this->assertSame($diversos->id, Despesa::sole()->categoria_id);
    }

    public function test_baixa_a_planilha_modelo(): void
    {
        Livewire::test(ImportarDespesas::class)
            ->callAction('modelo')
            ->assertFileDownloaded('modelo-de-despesas.xlsx');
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
            ->set('activeTab', 'todas')
            ->filterTable('planilha_importada_id', $planilha->id)
            ->assertCanSeeTableRecords([$importada])
            ->assertCanNotSeeTableRecords([$lancada]);

        Livewire::test(ImportarDespesas::class)
            ->assertSee('Planilhas já importadas')
            ->assertSee('historico.xlsx');

        $this->actingAs(User::factory()->consulta()->create());

        Livewire::test(ListDespesas::class)
            ->assertActionHidden('importar');

        $this->get(ImportarDespesas::getUrl())->assertForbidden();
    }
}
