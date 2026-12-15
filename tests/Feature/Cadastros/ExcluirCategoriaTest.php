<?php

namespace Tests\Feature\Cadastros;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Recorrencia;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Categoria se exclui: o que usa ela vai para outra, e as subcategorias sobem um nível.
 * A tela pergunta o que vai acontecer em GET /dados/categorias/{id}/exclusao e exclui no POST.
 */
class ExcluirCategoriaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->financeiro()->create());
    }

    public function test_exclui_categoria_sem_uso_e_registra_na_trilha(): void
    {
        $vazia = Categoria::factory()->create(['nome' => 'Lançada por engano']);

        $this->getJson("/dados/categorias/{$vazia->id}/exclusao")
            ->assertOk()
            ->assertJsonPath('precisaDestino', false)
            ->assertJsonPath('texto', fn (string $texto): bool => str_starts_with($texto, 'Ela não tem despesas nem recorrências.'));
        $this->postJson("/dados/categorias/{$vazia->id}/exclusao")->assertNoContent();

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

        $this->getJson("/dados/categorias/{$antiga->id}/exclusao")
            ->assertOk()
            ->assertJsonPath('precisaDestino', true)
            ->assertJsonPath('texto', fn (string $texto): bool => str_contains($texto, 'Ela tem 3 despesas e 1 recorrência'));
        $this->postJson("/dados/categorias/{$antiga->id}/exclusao")->assertUnprocessable();
        $this->assertModelExists($antiga);

        $this->postJson("/dados/categorias/{$antiga->id}/exclusao", ['destinoId' => $destino->id])->assertNoContent();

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

        $this->getJson("/dados/categorias/{$software->id}/exclusao")
            ->assertJsonPath('texto', fn (string $texto): bool => str_contains($texto, 'A subcategoria dela passa para dentro de "Setor de Tecnologia"'));
        $this->postJson("/dados/categorias/{$software->id}/exclusao")->assertNoContent();
        $this->getJson("/dados/categorias/{$solta->id}/exclusao")
            ->assertJsonPath('texto', fn (string $texto): bool => str_contains($texto, 'A subcategoria dela vira categoria principal'));
        $this->postJson("/dados/categorias/{$solta->id}/exclusao")->assertNoContent();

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

        // Pela tela também: nem a própria, nem inativa.
        foreach ([$antiga, $inativa] as $destino) {
            $this->postJson("/dados/categorias/{$antiga->id}/exclusao", ['destinoId' => $destino->id])->assertUnprocessable();
        }
        $this->assertModelExists($antiga);
    }

    public function test_nome_repetido_no_mesmo_lugar_e_recusado(): void
    {
        $setor = Categoria::factory()->create(['nome' => 'Setor de Tecnologia']);
        $software = Categoria::factory()->create(['nome' => 'Software', 'categoria_pai_id' => $setor->id]);
        $outra = Categoria::factory()->create(['nome' => 'Software']);

        $salvar = fn (?Categoria $categoria, array $dados) => $this->postJson(
            '/dados/cadastros/categorias'.($categoria ? "/{$categoria->id}" : ''),
            $dados + ['ativo' => true],
        );

        $salvar(null, ['nome' => 'SOFTWARE', 'paiId' => $setor->id])->assertUnprocessable()->assertJsonValidationErrors('nome');
        $salvar(null, ['nome' => 'Software', 'paiId' => null])->assertUnprocessable()->assertJsonValidationErrors('nome');
        // Em outro lugar pode, e a própria categoria salva com o nome dela.
        $salvar(null, ['nome' => 'Software', 'paiId' => $outra->id])->assertCreated();
        $salvar($software, ['nome' => 'Software', 'paiId' => $setor->id, 'ativo' => false])->assertOk();
        // Pôr a "Software" solta dentro do setor esbarraria na que já está lá.
        $salvar($outra, ['nome' => 'Software', 'paiId' => $setor->id])->assertUnprocessable()->assertJsonValidationErrors('nome');
        $this->assertNull($outra->fresh()->categoria_pai_id);
    }
}
