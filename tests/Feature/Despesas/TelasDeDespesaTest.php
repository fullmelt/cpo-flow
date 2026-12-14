<?php

namespace Tests\Feature\Despesas;

use App\Categorias\ClassificadorDeCategorias;
use App\Enums\SituacaoDespesa;
use App\Filament\Resources\Despesas\Pages\CreateDespesa;
use App\Filament\Resources\Despesas\Pages\EditDespesa;
use App\Filament\Resources\Despesas\Pages\ListDespesas;
use App\Filament\Resources\Despesas\Pages\ViewDespesa;
use App\Filament\Resources\Despesas\RelationManagers\PagamentosRelationManager;
use App\Models\Categoria;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ClassificadorFalso;
use Tests\TestCase;

class TelasDeDespesaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_lanca_despesa_com_valor_no_formato_brasileiro_e_anexo(): void
    {
        $fornecedor = Fornecedor::factory()->create();
        $categoria = Categoria::factory()->create();

        Livewire::test(CreateDespesa::class)
            ->fillForm([
                'descricao' => 'Aluguel da sede',
                'fornecedor_id' => $fornecedor->id,
                'categoria_id' => $categoria->id,
                'valor_centavos' => '12.345,67',
                'vencimento' => '2026-12-10',
                'anexos' => [UploadedFile::fake()->create('boleto dezembro.pdf', 100, 'application/pdf')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $despesa = Despesa::firstWhere('descricao', 'Aluguel da sede');

        $this->assertSame(1234567, $despesa->valor_centavos);
        $this->assertSame(SituacaoDespesa::APagar, $despesa->situacao);
        $this->assertSame('2026-12-01', $despesa->competencia->toDateString());
        $this->assertSame(auth()->id(), $despesa->criado_por);
        $this->assertCount(1, $despesa->anexos);
        Storage::disk('local')->assertExists($despesa->anexos[0]);
        $this->assertSame('boleto dezembro.pdf', $despesa->nomes_anexos[$despesa->anexos[0]]);
    }

    public function test_descricao_ja_usada_sugere_a_categoria_sem_passar_por_cima_da_escolha(): void
    {
        $this->app->instance(ClassificadorDeCategorias::class, new ClassificadorFalso);
        $telefonia = Categoria::factory()->create(['nome' => 'Telefonia']);
        $aluguel = Categoria::factory()->create(['nome' => 'Aluguel']);
        Despesa::factory()->create(['descricao' => 'Linhas móveis (11/2026)', 'categoria_id' => $telefonia->id]);

        Livewire::test(CreateDespesa::class)
            ->fillForm(['descricao' => 'Linhas móveis (12/2026)'])
            ->assertSchemaStateSet(['categoria_id' => $telefonia->id])
            ->assertSee('Sugerida: despesas com esta descrição')
            ->fillForm(['categoria_id' => $aluguel->id])
            ->fillForm(['descricao' => 'Linhas móveis - dezembro'])
            ->assertSchemaStateSet(['categoria_id' => $aluguel->id]);
    }

    public function test_despesa_sem_valor_fica_aguardando_valor(): void
    {
        Livewire::test(CreateDespesa::class)
            ->fillForm([
                'descricao' => 'CloudTalk dezembro',
                'categoria_id' => Categoria::factory()->create()->id,
                'valor_centavos' => '',
                'vencimento' => '2026-12-15',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(SituacaoDespesa::AguardandoValor, Despesa::firstWhere('descricao', 'CloudTalk dezembro')->situacao);
    }

    public function test_valor_invalido_e_recusado(): void
    {
        Livewire::test(CreateDespesa::class)
            ->fillForm([
                'descricao' => 'Teste',
                'categoria_id' => Categoria::factory()->create()->id,
                'valor_centavos' => 'doze',
                'vencimento' => '2026-12-15',
            ])
            ->call('create')
            ->assertHasFormErrors(['valor_centavos']);

        $this->assertSame(0, Despesa::count());
    }

    public function test_categoria_inativa_nao_aparece_para_nova_despesa(): void
    {
        $inativa = Categoria::factory()->create(['ativo' => false]);

        Livewire::test(CreateDespesa::class)
            ->fillForm([
                'descricao' => 'Teste',
                'categoria_id' => $inativa->id,
                'vencimento' => '2026-12-15',
            ])
            ->call('create')
            ->assertHasFormErrors(['categoria_id']);
    }

    public function test_edicao_mostra_o_valor_formatado(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 123456]);

        Livewire::test(EditDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertFormSet(['valor_centavos' => '1.234,56'])
            ->fillForm(['valor_centavos' => '1.500,00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(150000, $despesa->fresh()->valor_centavos);

        // A trilha registra só o que mudou: o campo de anexos vazio não vira "Anexos: — → []".
        $alteracao = Activity::query()->where('subject_id', $despesa->id)->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(['valor_centavos'], array_keys($alteracao->attribute_changes['attributes'] ?? $alteracao->properties['attributes']));
    }

    public function test_registra_pagamento_com_comprovante(): void
    {
        $despesa = Despesa::factory()->create(['valor_centavos' => 80000]);
        $conta = ContaPagamento::factory()->create();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertActionVisible('registrarPagamento')
            ->callAction('registrarPagamento', data: [
                'pago_em' => today()->toDateString(),
                'valor_centavos' => '812,40',
                'conta_pagamento_id' => $conta->id,
                'comprovante' => UploadedFile::fake()->create('pix.pdf', 50, 'application/pdf'),
            ])
            ->assertHasNoActionErrors()
            ->assertDispatched('pagamentos-alterados');

        $despesa->refresh();
        $pagamento = $despesa->pagamentoValido;

        $this->assertSame(SituacaoDespesa::Paga, $despesa->situacao);
        $this->assertSame(81240, $pagamento->valor_centavos);
        $this->assertSame($conta->id, $pagamento->conta_pagamento_id);
        $this->assertSame('pix.pdf', $pagamento->nome_comprovante);
        Storage::disk('local')->assertExists($pagamento->comprovante);
    }

    public function test_pagamento_exige_comprovante(): void
    {
        $despesa = Despesa::factory()->create();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->callAction('registrarPagamento', data: [
                'pago_em' => today()->toDateString(),
                'valor_centavos' => '100,00',
                'comprovante' => null,
            ])
            ->assertHasActionErrors(['comprovante']);

        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);
    }

    public function test_despesa_paga_nao_se_edita_e_pode_ser_estornada(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);

        $this->get("/antigo/despesas/{$despesa->id}/editar")->assertForbidden();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertActionHidden('registrarPagamento')
            ->assertActionHidden('cancelar')
            ->callAction('estornarPagamento', data: ['motivo' => 'Pago na conta errada'])
            ->assertHasNoActionErrors();

        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);
        $this->assertSame('Pago na conta errada', $despesa->pagamentos()->first()->motivo_estorno);
    }

    public function test_cancela_com_motivo(): void
    {
        $despesa = Despesa::factory()->create();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->callAction('cancelar', data: ['motivo' => ''])
            ->assertHasActionErrors(['motivo' => 'required']);

        $this->assertSame(SituacaoDespesa::APagar, $despesa->fresh()->situacao);

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->callAction('cancelar', data: ['motivo' => 'Lançada em duplicidade'])
            ->assertHasNoActionErrors();

        $despesa->refresh();
        $this->assertSame(SituacaoDespesa::Cancelada, $despesa->situacao);
        $this->assertSame('Lançada em duplicidade', $despesa->motivo_cancelamento);
    }

    public function test_perfil_consulta_ve_mas_nao_paga_nem_cancela(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $despesa = Despesa::factory()->create();

        $this->get('/antigo/despesas')->assertOk();
        $this->get("/antigo/despesas/{$despesa->id}")->assertOk();
        $this->get('/antigo/despesas/nova')->assertForbidden();

        Livewire::test(ViewDespesa::class, ['record' => $despesa->getRouteKey()])
            ->assertActionHidden('registrarPagamento')
            ->assertActionHidden('cancelar')
            ->assertActionHidden('edit');
    }

    public function test_abas_separam_por_situacao(): void
    {
        $aPagar = Despesa::factory()->create();
        $atrasada = Despesa::factory()->vencida()->create();
        $semValor = Despesa::factory()->semValor()->create();
        $paga = Despesa::factory()->create();
        $paga->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);
        $cancelada = Despesa::factory()->create();
        $cancelada->cancelar('Engano');

        Livewire::test(ListDespesas::class)
            ->assertCanSeeTableRecords([$aPagar, $atrasada, $semValor])
            ->assertCanNotSeeTableRecords([$paga, $cancelada])
            ->set('activeTab', 'atrasadas')
            ->assertCanSeeTableRecords([$atrasada])
            ->assertCanNotSeeTableRecords([$aPagar, $semValor])
            ->set('activeTab', 'pagas')
            ->assertCanSeeTableRecords([$paga])
            ->assertCanNotSeeTableRecords([$aPagar])
            ->set('activeTab', 'todas')
            ->assertCanSeeTableRecords([$aPagar, $atrasada, $semValor, $paga, $cancelada]);
    }

    public function test_filtro_de_categoria_principal_inclui_subcategorias(): void
    {
        $principal = Categoria::factory()->create(['nome' => 'Tecnologia']);
        $sub = Categoria::factory()->create(['nome' => 'Telefonia', 'categoria_pai_id' => $principal->id]);
        $neta = Categoria::factory()->create(['nome' => 'Linhas móveis', 'categoria_pai_id' => $sub->id]);
        $outra = Categoria::factory()->create(['nome' => 'Aluguel']);

        $naPrincipal = Despesa::factory()->create(['categoria_id' => $principal->id]);
        $naSub = Despesa::factory()->create(['categoria_id' => $sub->id]);
        $naNeta = Despesa::factory()->create(['categoria_id' => $neta->id]);
        $naOutra = Despesa::factory()->create(['categoria_id' => $outra->id]);

        Livewire::test(ListDespesas::class)
            ->filterTable('categoria', $principal->id)
            ->assertCanSeeTableRecords([$naPrincipal, $naSub, $naNeta])
            ->assertCanNotSeeTableRecords([$naOutra])
            ->assertSee('Tecnologia › Telefonia › Linhas móveis')
            ->filterTable('categoria', $sub->id)
            ->assertCanSeeTableRecords([$naSub, $naNeta])
            ->assertCanNotSeeTableRecords([$naPrincipal, $naOutra]);
    }

    public function test_historico_de_pagamentos_mostra_estornados(): void
    {
        $despesa = Despesa::factory()->create();
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);
        $despesa->estornarPagamento('Duplicado');
        $despesa->registrarPagamento(['pago_em' => today(), 'valor_centavos' => 100]);

        Livewire::test(PagamentosRelationManager::class, [
            'ownerRecord' => $despesa,
            'pageClass' => ViewDespesa::class,
        ])
            ->assertCanSeeTableRecords($despesa->pagamentos)
            ->assertSee('Estornado')
            ->assertSee('Duplicado');
    }

    public function test_detalhe_abre_com_anexo(): void
    {
        $despesa = Despesa::factory()->create([
            'anexos' => ['despesas/anexos/abc.pdf'],
            'nomes_anexos' => ['despesas/anexos/abc.pdf' => 'nota fiscal.pdf'],
        ]);
        Storage::disk('local')->put('despesas/anexos/abc.pdf', 'pdf');

        $this->get("/antigo/despesas/{$despesa->id}")
            ->assertOk()
            ->assertSee('nota fiscal.pdf');
    }
}
