<?php

namespace Tests\Feature\Cadastros;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Categoria se exclui: o que usa ela vai para outra, e as subcategorias sobem um nível.
 */
class ExcluirCategoriaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->financeiro()->create());
    }

    private function excluir(Categoria $categoria): TestAction
    {
        return TestAction::make(DeleteAction::class)->table($categoria);
    }

    public function test_exclui_categoria_sem_uso_e_registra_na_trilha(): void
    {
        $vazia = Categoria::factory()->create(['nome' => 'Lançada por engano']);

        Livewire::test(ManageCategorias::class)
            ->callAction($this->excluir($vazia))
            ->assertHasNoActionErrors()
            ->assertNotified('Categoria excluída');

        $this->assertModelMissing($vazia);
        $this->assertTrue(Activity::query()
            ->where('subject_type', Categoria::class)
            ->where('subject_id', $vazia->id)
            ->where('event', 'deleted')
            ->exists());
    }

    public function test_despesas_e_recorrencias_passam_para_o_destino_sem_mexer_na_aprovacao(): void
    {
        (new RegrasDeAprovacao(true, 0, true))->salvar();
        $antiga = Categoria::factory()->create(['nome' => 'Software']);
        $destino = Categoria::factory()->create(['nome' => 'Tecnologia']);

        $aprovada = Despesa::factory()->create(['categoria_id' => $antiga->id]);
        $aprovada->forceFill(['aprovacao' => SituacaoAprovacao::Aprovada, 'aprovacao_por' => User::factory()->create()->id, 'aprovacao_em' => now()])->saveQuietly();
        $recusada = Despesa::factory()->create(['categoria_id' => $antiga->id]);
        $recusada->forceFill(['aprovacao' => SituacaoAprovacao::Recusada, 'motivo_recusa' => 'Sem nota'])->saveQuietly();
        $paga = Despesa::factory()->create(['categoria_id' => $antiga->id, 'aprovacao' => null]);
        $paga->forceFill(['situacao' => SituacaoDespesa::Paga, 'aprovacao' => null])->saveQuietly();
        $recorrencia = Recorrencia::factory()->create(['categoria_id' => $antiga->id]);

        Livewire::test(ManageCategorias::class)
            ->mountAction($this->excluir($antiga))
            ->assertMountedActionModalSee('Ela tem 3 despesas e 1 recorrência')
            ->callMountedAction()
            ->assertHasActionErrors(['destino' => 'required'])
            ->setActionData(['destino' => $destino->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertModelMissing($antiga);
        $this->assertSame($destino->id, $aprovada->fresh()->categoria_id);
        $this->assertSame(SituacaoAprovacao::Aprovada, $aprovada->fresh()->aprovacao);
        $this->assertSame(SituacaoAprovacao::Recusada, $recusada->fresh()->aprovacao, 'Reclassificar não devolve para a fila.');
        $this->assertSame('Sem nota', $recusada->fresh()->motivo_recusa);
        $this->assertSame($destino->id, $paga->fresh()->categoria_id);
        $this->assertSame(SituacaoDespesa::Paga, $paga->fresh()->situacao);
        $this->assertNull($paga->fresh()->aprovacao, 'A regra nova não pega a despesa só por ela mudar de categoria.');
        $this->assertSame($destino->id, $recorrencia->fresh()->categoria_id);

        // Cada despesa movida fica na trilha, com a categoria de antes e a de depois.
        $mudanca = Activity::query()->where('subject_type', Despesa::class)->where('subject_id', $aprovada->id)->where('event', 'updated')->latest('id')->first();
        $this->assertSame($antiga->id, $mudanca->properties['old']['categoria_id']);
        $this->assertSame($destino->id, $mudanca->properties['attributes']['categoria_id']);
    }

    public function test_subcategorias_sobem_um_nivel(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $solta = Categoria::factory()->create(['nome' => 'Solta']);
        $filhaDaSolta = Categoria::factory()->create(['nome' => 'Filha', 'categoria_pai_id' => $solta->id]);

        Livewire::test(ManageCategorias::class)
            ->mountAction($this->excluir($software))
            ->assertMountedActionModalSee('A subcategoria dela passa para dentro de "Setor de Tecnologia"')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->mountAction($this->excluir($solta))
            ->assertMountedActionModalSee('A subcategoria dela vira categoria principal')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($setor->id, $nuvem->fresh()->categoria_pai_id);
        $this->assertNull($filhaDaSolta->fresh()->categoria_pai_id);
    }

    public function test_destino_tem_de_ser_outra_categoria_ativa(): void
    {
        $antiga = Categoria::factory()->create();
        $inativa = Categoria::factory()->create(['ativo' => false]);
        Despesa::factory()->create(['categoria_id' => $antiga->id]);

        foreach ([null, $antiga, $inativa] as $destino) {
            try {
                $antiga->excluir($destino);
                $this->fail('Deveria recusar.');
            } catch (OperacaoInvalida) {
                $this->assertModelExists($antiga);
            }
        }

        // Na tela, a própria e as inativas nem aparecem como destino.
        Livewire::test(ManageCategorias::class)
            ->mountAction($this->excluir($antiga))
            ->setActionData(['destino' => $inativa->id])
            ->callMountedAction()
            ->assertHasActionErrors(['destino']);
    }

    public function test_quem_nao_edita_despesas_so_exclui_categoria_sem_uso(): void
    {
        $perfil = Perfil::create(['name' => 'Cadastrador', 'guard_name' => 'web']);
        $perfil->definirPermissoes(['despesas.ver', 'cadastros.editar']);
        $cadastrador = User::factory()->create();
        $cadastrador->assignRole($perfil);

        $emUso = Categoria::factory()->create();
        Despesa::factory()->create(['categoria_id' => $emUso->id]);
        $vazia = Categoria::factory()->create();

        $this->actingAs($cadastrador);
        Livewire::test(ManageCategorias::class)
            ->assertActionHidden($this->excluir($emUso))
            ->assertActionVisible($this->excluir($vazia));

        $this->actingAs(User::factory()->consulta()->create());
        Livewire::test(ManageCategorias::class)
            ->assertActionHidden($this->excluir($vazia));
    }

    public function test_nome_repetido_no_mesmo_lugar_e_recusado(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $outra = Categoria::factory()->create(['nome' => 'Software']);

        $tela = fn () => Livewire::test(ManageCategorias::class);

        $tela()->callAction(CreateAction::class, data: ['nome' => 'SOFTWARE', 'categoria_pai_id' => $setor->id])
            ->assertHasActionErrors(['nome']);
        $tela()->callAction(CreateAction::class, data: ['nome' => 'Software', 'categoria_pai_id' => null])
            ->assertHasActionErrors(['nome']);
        // Em outro lugar pode, e a própria categoria salva com o nome dela.
        $tela()->callAction(CreateAction::class, data: ['nome' => 'Software', 'categoria_pai_id' => $outra->id])
            ->assertHasNoActionErrors();
        $tela()->callAction(TestAction::make(EditAction::class)->table($software), data: ['nome' => 'Software', 'ativo' => false])
            ->assertHasNoActionErrors();
        // Pôr a "Software" solta dentro do setor esbarraria na que já está lá.
        $tela()->callAction(TestAction::make(EditAction::class)->table($outra), data: ['categoria_pai_id' => $setor->id])
            ->assertHasActionErrors(['nome']);
    }

    public function test_busca_pelo_caminho_traz_as_de_dentro(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $nuvem = Categoria::factory()->create(['nome' => 'Nuvem', 'categoria_pai_id' => $software->id]);
        $aluguel = Categoria::factory()->create(['nome' => 'Aluguel']);

        Livewire::test(ManageCategorias::class)
            ->searchTable('tecnologia')
            ->assertCanSeeTableRecords([$setor, $software, $nuvem])
            ->assertCanNotSeeTableRecords([$aluguel]);
    }
}
