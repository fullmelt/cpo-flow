<?php

namespace Tests\Feature\Faturas;

use App\Enums\SituacaoFatura;
use App\Faturas\FalhaNaLeitura;
use App\Faturas\LeitorClaude;
use App\Faturas\LeitorDeFaturas;
use App\Integracoes\Claude\Claude;
use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\GoogleDrive\GoogleDrive;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Support\Arquivos;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LeitorFalso;
use Tests\TestCase;

class FaturasDoDriveTest extends TestCase
{
    private const PDF = '%PDF-1.7 fatura de novembro';

    private const PASTA = ['id' => 'PASTA123', 'name' => 'Faturas', 'mimeType' => 'application/vnd.google-apps.folder'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        Storage::fake('local');
    }

    private function integracoesAtivas(): void
    {
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($chave, $privada);

        $drive = Integracao::para('google_drive');
        $drive->fill(['ativa' => true, 'configuracao' => ['pasta' => 'https://drive.google.com/drive/folders/PASTA123?usp=sharing']]);
        $drive->atualizarCredenciais(['conta_de_servico' => json_encode([
            'type' => 'service_account',
            'client_email' => 'cpo-flow@projeto.iam.gserviceaccount.com',
            'private_key' => $privada,
        ])]);
        $drive->save();

        $claude = Integracao::para('claude');
        $claude->ativa = true;
        $claude->atualizarCredenciais(['api_key' => 'sk-ant-teste']);
        $claude->save();
    }

    /**
     * @param  list<array{id: string, name: string, size?: int}>  $arquivos
     */
    private function fingirDrive(array $arquivos): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-do-google', 'expires_in' => 3600]),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => $arquivos]),
            'www.googleapis.com/drive/v3/files/PASTA123*' => Http::response(self::PASTA),
            'www.googleapis.com/drive/v3/files/*' => fn (Request $pedido) => Http::response(self::PDF.' '.basename(parse_url($pedido->url(), PHP_URL_PATH))),
        ]);
    }

    public function test_busca_os_pdfs_novos_le_e_lanca_na_despesa(): void
    {
        $this->integracoesAtivas();
        $this->fingirDrive([['id' => 'arq1', 'name' => 'operadora-novembro.pdf', 'size' => 1000, 'mimeType' => 'application/pdf']]);
        $this->app->instance(LeitorDeFaturas::class, $leitor = LeitorFalso::que([]));

        $operadora = Fornecedor::factory()->create(['documento' => '11222333000181']);
        $despesa = Despesa::factory()->create(['fornecedor_id' => $operadora->id, 'valor_centavos' => null, 'competencia' => '2026-11-01', 'vencimento' => '2026-12-01']);

        $this->assertSame(0, Artisan::call('cpo:buscar-faturas'));
        $this->assertStringContainsString('Faturas novas: 1', Artisan::output());

        $fatura = FaturaRecebida::sole();
        $this->assertSame('arq1', $fatura->arquivo_id);
        $this->assertSame(SituacaoFatura::Lancada, $fatura->situacao);
        $this->assertSame(hash('sha256', self::PDF.' arq1'), $fatura->hash);
        Arquivos::disco()->assertExists($fatura->caminho);
        $this->assertSame(48790, $despesa->refresh()->valor_centavos);

        // O Drive é só lido, com o token da conta de serviço e a pasta tirada do link.
        Http::assertSent(fn (Request $pedido) => str_contains($pedido->url(), '/drive/v3/files?')
            && $pedido->hasHeader('Authorization', 'Bearer token-do-google')
            && str_contains(urldecode($pedido->url()), "'PASTA123' in parents")
            && $pedido->method() === 'GET');
        Http::assertSent(fn (Request $pedido) => str_contains($pedido->url(), 'oauth2.googleapis.com/token')
            && $pedido['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && count(explode('.', $pedido['assertion'])) === 3);

        // Rodar de novo não baixa nem lê o mesmo arquivo outra vez.
        Artisan::call('cpo:buscar-faturas');
        $this->assertSame(1, FaturaRecebida::count());
        $this->assertSame(1, $leitor->chamadas);
    }

    public function test_arquivo_repetido_e_descartado_sem_ler_e_grande_demais_vira_falha(): void
    {
        $this->integracoesAtivas();
        $this->app->instance(LeitorDeFaturas::class, $leitor = LeitorFalso::que([]));

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 't']),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => [
                ['id' => 'arq1', 'name' => 'fatura.pdf', 'size' => 100, 'mimeType' => 'application/pdf'],
                ['id' => 'arq2', 'name' => 'fatura (1).pdf', 'size' => 100, 'mimeType' => 'application/pdf'],
                ['id' => 'arq3', 'name' => 'gigante.pdf', 'size' => 30 * 1024 * 1024, 'mimeType' => 'application/pdf'],
            ]]),
            'www.googleapis.com/drive/v3/files/PASTA123*' => Http::response(self::PASTA),
            'www.googleapis.com/drive/v3/files/*' => Http::response(self::PDF),
        ]);

        Artisan::call('cpo:buscar-faturas');

        $faturas = FaturaRecebida::orderBy('id')->get()->keyBy('arquivo_id');

        $this->assertSame(SituacaoFatura::ParaConferir, $faturas['arq1']->situacao);
        $this->assertSame(SituacaoFatura::Descartada, $faturas['arq2']->situacao);
        $this->assertStringContainsString('Arquivo idêntico', $faturas['arq2']->motivo);
        $this->assertSame(SituacaoFatura::Falha, $faturas['arq3']->situacao);
        $this->assertSame(1, $leitor->chamadas);
        Http::assertNotSent(fn (Request $pedido) => str_contains($pedido->url(), '/files/arq3'));
    }

    public function test_integracao_desligada_nao_busca_nada(): void
    {
        Http::fake();

        $this->assertSame(0, Artisan::call('cpo:buscar-faturas'));
        $this->assertStringContainsString('não está ativa', Artisan::output());
        Http::assertNothingSent();
    }

    public function test_pasta_nao_compartilhada_da_mensagem_clara(): void
    {
        $this->integracoesAtivas();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 't']),
            'www.googleapis.com/drive/v3/*' => Http::response(['error' => ['message' => 'File not found']], 404),
        ]);

        $this->assertSame(1, Artisan::call('cpo:buscar-faturas'));
        $this->assertStringContainsString('adicione cpo-flow@projeto.iam.gserviceaccount.com como leitor', Artisan::output());
        $this->assertSame(0, FaturaRecebida::count());
    }

    /**
     * O Drive devolve lista vazia, e não erro, para uma pasta que a conta de serviço não enxerga.
     */
    public function test_pasta_nao_compartilhada_nao_passa_por_pasta_vazia(): void
    {
        $this->integracoesAtivas();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 't']),
            'www.googleapis.com/drive/v3/files?*' => Http::response(['files' => []]),
            'www.googleapis.com/drive/v3/files/PASTA123*' => Http::response(['error' => ['message' => 'File not found: PASTA123.']], 404),
        ]);

        $this->assertSame(1, Artisan::call('cpo:buscar-faturas'));
        $this->assertStringContainsString('A conta de serviço não enxerga a pasta', Artisan::output());
    }

    public function test_busca_sem_novidade_diz_o_que_ficou_de_fora(): void
    {
        $this->integracoesAtivas();
        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que([]));

        $this->fingirDrive([
            ['id' => 'f1', 'name' => 'conta.jpg', 'mimeType' => 'image/jpeg'],
            ['id' => 'f2', 'name' => 'planilha', 'mimeType' => 'application/vnd.google-apps.spreadsheet'],
            ['id' => 'f3', 'name' => '2026', 'mimeType' => 'application/vnd.google-apps.folder'],
        ]);

        Artisan::call('cpo:buscar-faturas');

        $this->assertStringContainsString(
            'Nenhum PDF na pasta "Faturas". Ficaram de fora 2 arquivos que não são PDF e 1 subpasta: só PDFs soltos na pasta são lidos.',
            Artisan::output(),
        );
        $this->assertSame(0, FaturaRecebida::count());
    }

    /**
     * PDF que chegou sem o tipo certo (envio por robô) vale pela extensão; documento do Google com nome ".pdf" não.
     */
    public function test_pdf_sem_tipo_vale_pela_extensao(): void
    {
        $this->integracoesAtivas();
        $this->app->instance(LeitorDeFaturas::class, LeitorFalso::que([]));

        $this->fingirDrive([
            ['id' => 'f4', 'name' => 'Fatura Dezembro.PDF', 'size' => 10, 'mimeType' => 'application/octet-stream'],
            ['id' => 'f5', 'name' => 'rascunho.pdf', 'mimeType' => 'application/vnd.google-apps.document'],
        ]);

        Artisan::call('cpo:buscar-faturas');

        $this->assertStringContainsString('Faturas novas: 1. Ficou de fora 1 arquivo que não é PDF', Artisan::output());
        $this->assertSame('f4', FaturaRecebida::sole()->arquivo_id);

        Artisan::call('cpo:buscar-faturas');
        $this->assertStringContainsString('Nenhuma fatura nova: o único PDF da pasta "Faturas" já tinha sido recebido.', Artisan::output());
    }

    public function test_testar_conexao_do_drive_e_chave_invalida(): void
    {
        $this->integracoesAtivas();
        $this->fingirDrive([['id' => 'a', 'name' => 'a.pdf'], ['id' => 'b', 'name' => 'b.pdf'], ['id' => 'c', 'name' => 'foto.png', 'mimeType' => 'image/png']]);

        $drive = Integracao::para('google_drive');
        $this->assertSame('Conectado. Pasta "Faturas" com 2 PDFs. Ficou de fora 1 arquivo que não é PDF: só PDFs soltos na pasta são lidos.', app(GoogleDrive::class)->testarConexao($drive));

        $drive->atualizarCredenciais(['conta_de_servico' => json_encode(['client_email' => 'x@y', 'private_key' => 'não é uma chave'])]);

        $this->expectException(FalhaNaIntegracao::class);
        $this->expectExceptionMessage('chave da conta de serviço do Google é inválida');
        app(GoogleDrive::class)->testarConexao($drive);
    }

    /**
     * Monta o Claude com respostas HTTP combinadas, sem sair para a internet.
     *
     * @param  list<Response>  $respostas
     * @param  array<int, array<string, mixed>>  $pedidos  Recebe os pedidos feitos.
     */
    private function claudeFalso(array $respostas, array &$pedidos = []): LeitorClaude
    {
        $pilha = HandlerStack::create(new MockHandler($respostas));
        $pilha->push(Middleware::history($pedidos));

        return new LeitorClaude(new Claude(new Guzzle(['handler' => $pilha])));
    }

    private function respostaDoClaude(array $dados, string $motivoDeParada = 'end_turn'): Response
    {
        return new Response(200, ['content-type' => 'application/json'], json_encode([
            'id' => 'msg_01',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($dados)]],
            'stop_reason' => $motivoDeParada,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 2500, 'output_tokens' => 120],
        ]));
    }

    public function test_leitor_manda_o_pdf_ao_claude_e_interpreta_a_resposta(): void
    {
        $this->integracoesAtivas();
        $pedidos = [];

        $leitura = $this->claudeFalso([$this->respostaDoClaude([
            'eh_cobranca' => true,
            'fornecedor_nome' => 'Operadora Exemplo S.A.',
            'fornecedor_documento' => '11222333000181',
            'valor_total' => '1487.90',
            'vencimento' => '2026-12-15',
            'competencia' => '2026-11',
            'numero_documento' => '000123',
            'linha_digitavel' => null,
            'observacao' => null,
        ])], $pedidos)->ler(self::PDF, 'fatura.pdf');

        $this->assertTrue($leitura->ehCobranca);
        $this->assertSame(148790, $leitura->valorCentavos);
        $this->assertSame('2026-11-01', $leitura->competencia->toDateString());

        $pedido = $pedidos[0]['request'];
        $corpo = json_decode((string) $pedido->getBody(), true);

        $this->assertSame('Bearer sk-ant-teste', $pedido->getHeaderLine('Authorization'));
        $this->assertSame('server-side-fallback-2026-07-01', $pedido->getHeaderLine('anthropic-beta'));
        $this->assertStringEndsWith('/v1/messages', $pedido->getUri()->getPath());
        $this->assertSame('claude-opus-5-5', $corpo['model']);
        $this->assertSame('default', $corpo['fallbacks']);
        $this->assertSame('document', $corpo['messages'][0]['content'][0]['type']);
        $this->assertSame('application/pdf', $corpo['messages'][0]['content'][0]['source']['media_type']);
        $this->assertSame(base64_encode(self::PDF), $corpo['messages'][0]['content'][0]['source']['data']);
        $this->assertSame('json_schema', $corpo['output_config']['format']['type']);
        $this->assertFalse($corpo['output_config']['format']['schema']['additionalProperties']);
    }

    public function test_leitor_trata_chave_recusada_recusa_do_modelo_e_arquivo_invalido(): void
    {
        $this->integracoesAtivas();

        try {
            $this->claudeFalso([new Response(401, ['content-type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]))])
                ->ler(self::PDF, 'fatura.pdf');
            $this->fail('Deveria falhar com chave recusada.');
        } catch (FalhaNaLeitura $falha) {
            $this->assertTrue($falha->definitiva);
            $this->assertStringContainsString('recusou a chave', $falha->getMessage());
        }

        try {
            $this->claudeFalso([$this->respostaDoClaude([], 'refusal')])->ler(self::PDF, 'fatura.pdf');
            $this->fail('Deveria falhar com recusa.');
        } catch (FalhaNaLeitura $falha) {
            $this->assertTrue($falha->definitiva);
        }

        $this->expectException(FalhaNaLeitura::class);
        $this->expectExceptionMessage('não é um PDF válido');
        $this->claudeFalso([])->ler('GIF89a...', 'imagem.pdf');
    }
}
