<?php

namespace Tests\Feature\Categorias;

use App\Categorias\ClassificadorClaude;
use App\Categorias\ClassificadorDeCategorias;
use App\Categorias\SugestaoDeCategoria;
use App\Categorias\SugestorDeCategoria;
use App\Integracoes\Claude\Claude;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Models\Recorrencia;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ClassificadorFalso;
use Tests\TestCase;

class SugestaoDeCategoriaTest extends TestCase
{
    private Categoria $telefonia;

    private Categoria $linhas;

    private Categoria $aluguel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telefonia = Categoria::factory()->create(['nome' => 'Telefonia']);
        $this->linhas = Categoria::factory()->create(['nome' => 'Linhas móveis', 'categoria_pai_id' => $this->telefonia->id]);
        $this->aluguel = Categoria::factory()->create(['nome' => 'Aluguel']);
    }

    private function sugestor(?int $respostaDoClaude = null): array
    {
        $this->app->instance(ClassificadorDeCategorias::class, $falso = new ClassificadorFalso($respostaDoClaude));

        return [app(SugestorDeCategoria::class), $falso];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function descricoes(): array
    {
        return [
            'mês entre parênteses' => ['Linhas móveis (12/2026)', 'linhas moveis'],
            'mês por extenso' => ['LINHAS MÓVEIS - Dezembro', 'linhas moveis'],
            'mês abreviado e ano' => ['Aluguel da sede dez/2026', 'aluguel da sede'],
            'pontuação' => ['Licenças: CloudTalk!', 'licencas cloudtalk'],
            'só números' => ['12/2026', ''],
        ];
    }

    #[DataProvider('descricoes')]
    public function test_normaliza_a_descricao(string $descricao, string $esperado): void
    {
        $this->assertSame($esperado, SugestorDeCategoria::normalizar($descricao));
    }

    public function test_mesma_descricao_usa_a_categoria_ja_escolhida_sem_chamar_o_claude(): void
    {
        [$sugestor, $claude] = $this->sugestor();
        Despesa::factory()->create(['descricao' => 'Linhas móveis (11/2026)', 'categoria_id' => $this->linhas->id]);

        $sugestao = $sugestor->sugerir('linhas moveis - dezembro');

        $this->assertEquals(new SugestaoDeCategoria($this->linhas->id, SugestaoDeCategoria::HISTORICO), $sugestao);
        $this->assertSame(0, $claude->chamadas);
    }

    public function test_recorrencia_tambem_conta_como_historico(): void
    {
        [$sugestor] = $this->sugestor();
        Recorrencia::factory()->create(['descricao' => 'Aluguel da sede', 'categoria_id' => $this->aluguel->id]);

        $this->assertSame($this->aluguel->id, $sugestor->sugerir('Aluguel da sede (01/2027)')->categoriaId);
    }

    public function test_vale_a_escolha_mais_recente_e_ignora_categoria_desativada(): void
    {
        [$sugestor] = $this->sugestor();
        Despesa::factory()->create(['descricao' => 'Internet', 'categoria_id' => $this->aluguel->id]);
        Despesa::factory()->create(['descricao' => 'Internet', 'categoria_id' => $this->telefonia->id]);

        $this->assertSame($this->telefonia->id, $sugestor->sugerir('Internet')->categoriaId);

        $this->telefonia->update(['ativo' => false]);

        $this->assertSame($this->aluguel->id, $sugestor->sugerir('Internet')->categoriaId);
    }

    public function test_fornecedor_com_categoria_constante_sugere_essa_categoria(): void
    {
        [$sugestor, $claude] = $this->sugestor();
        $operadora = Fornecedor::factory()->create();
        Despesa::factory()->create(['descricao' => 'Chip novo', 'fornecedor_id' => $operadora->id, 'categoria_id' => $this->linhas->id]);

        // Uma despesa só não basta para dizer que é a categoria do fornecedor.
        $this->assertNull($sugestor->sugerir('Aparelho celular', $operadora->id));
        $this->assertSame(1, $claude->chamadas);

        Despesa::factory()->create(['descricao' => 'Roaming', 'fornecedor_id' => $operadora->id, 'categoria_id' => $this->linhas->id]);

        $this->assertEquals(
            new SugestaoDeCategoria($this->linhas->id, SugestaoDeCategoria::FORNECEDOR),
            $sugestor->sugerir('Aparelho celular', $operadora->id),
        );
    }

    public function test_sem_historico_pergunta_ao_claude_com_categorias_e_exemplos_e_guarda_a_resposta(): void
    {
        [$sugestor, $claude] = $this->sugestor($this->linhas->id);
        $operadora = Fornecedor::factory()->create(['nome' => 'Vivo Empresas']);
        Despesa::factory()->create(['descricao' => 'Aluguel da sede (11/2026)', 'categoria_id' => $this->aluguel->id]);

        $sugestao = $sugestor->sugerir('Plano corporativo de celular', $operadora->id);

        $this->assertEquals(new SugestaoDeCategoria($this->linhas->id, SugestaoDeCategoria::CLAUDE), $sugestao);
        $this->assertSame('Plano corporativo de celular', $claude->ultimoPedido['descricao']);
        $this->assertSame('Vivo Empresas', $claude->ultimoPedido['fornecedor']);
        $this->assertSame('Telefonia › Linhas móveis', $claude->ultimoPedido['categorias'][$this->linhas->id]);
        $this->assertSame([['descricao' => 'Aluguel da sede', 'categoria' => 'Aluguel']], $claude->ultimoPedido['exemplos']);

        // A mesma pergunta não é paga duas vezes.
        $sugestor->sugerir('Plano corporativo de celular', $operadora->id);
        $this->assertSame(1, $claude->chamadas);
    }

    public function test_sem_resposta_do_claude_nao_ha_sugestao(): void
    {
        [$sugestor, $claude] = $this->sugestor(null);

        $this->assertNull($sugestor->sugerir('Despesa misteriosa'));
        $this->assertNull($sugestor->sugerir('   '));
        $this->assertSame(1, $claude->chamadas);
    }

    /**
     * Monta o classificador de verdade com respostas HTTP combinadas, sem sair para a internet.
     *
     * @param  list<Response|\Throwable>  $respostas
     */
    private function claude(array $respostas, array &$pedidos = []): ClassificadorClaude
    {
        $claude = Integracao::para('claude');
        $claude->ativa = true;
        $claude->atualizarCredenciais(['api_key' => 'sk-ant-teste']);
        $claude->save();

        $pilha = HandlerStack::create(new MockHandler($respostas));
        $pilha->push(Middleware::history($pedidos));

        return new ClassificadorClaude(new Claude(new Guzzle(['handler' => $pilha])));
    }

    private function resposta(string $texto, string $motivoDeParada = 'end_turn'): Response
    {
        return new Response(200, ['content-type' => 'application/json'], json_encode([
            'id' => 'msg_01',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $texto]],
            'stop_reason' => $motivoDeParada,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 400, 'output_tokens' => 12],
        ]));
    }

    public function test_classificador_claude_pede_uma_das_categorias_e_confere_a_resposta(): void
    {
        $categorias = [$this->linhas->id => 'Telefonia › Linhas móveis', $this->aluguel->id => 'Aluguel'];
        $exemplos = [['descricao' => 'Aluguel da sede', 'categoria' => 'Aluguel']];

        $pedidos = [];
        $classificador = $this->claude([
            $this->resposta(json_encode(['categoria_id' => $this->linhas->id])),
            $this->resposta(json_encode(['categoria_id' => 999])),
            $this->resposta(json_encode(['categoria_id' => null])),
            $this->resposta('', 'refusal'),
        ], $pedidos);

        $this->assertSame($this->linhas->id, $classificador->classificar('Plano de celular', 'Vivo Empresas', $categorias, $exemplos));

        $corpo = json_decode((string) $pedidos[0]['request']->getBody(), true);
        $this->assertSame('claude-opus-5-5', $corpo['model']);
        $this->assertSame('low', $corpo['output_config']['effort']);
        $this->assertSame(['categoria_id'], $corpo['output_config']['format']['schema']['required']);
        $this->assertStringContainsString("{$this->linhas->id}: Telefonia › Linhas móveis", $corpo['messages'][0]['content']);
        $this->assertStringContainsString('- Aluguel da sede → Aluguel', $corpo['messages'][0]['content']);
        $this->assertStringContainsString("Descrição: Plano de celular\nFornecedor: Vivo Empresas", $corpo['messages'][0]['content']);

        // Categoria fora da lista, nenhuma ou recusa: sem sugestão.
        $this->assertNull($classificador->classificar('Plano de celular', null, $categorias, []));
        $this->assertNull($classificador->classificar('Plano de celular', null, $categorias, []));
        $this->assertNull($classificador->classificar('Plano de celular', null, $categorias, []));
    }

    public function test_falha_da_api_vira_sem_sugestao_e_integracao_desligada_nao_chama(): void
    {
        $pedidos = [];
        $classificador = $this->claude([new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"x"}}')], $pedidos);

        $this->assertNull($classificador->classificar('Plano de celular', null, [$this->linhas->id => 'Linhas'], []));

        Integracao::para('claude')->update(['ativa' => false]);
        $quantos = count($pedidos);

        $this->assertNull($classificador->classificar('Plano de celular', null, [$this->linhas->id => 'Linhas'], []));
        $this->assertCount($quantos, $pedidos);
    }
}
