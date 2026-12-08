<?php

namespace App\Integracoes\GoogleDrive;

use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\Integravel;
use App\Models\Integracao;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google Drive: uma pasta onde as faturas em PDF são deixadas (pelo robô que
 * entra nos portais ou por uma pessoa). O acesso é só de leitura, por uma conta
 * de serviço do Google Cloud com quem a pasta foi compartilhada.
 */
final class GoogleDrive implements Integravel
{
    public const URL = 'https://www.googleapis.com/drive/v3';

    public const URL_TOKEN = 'https://oauth2.googleapis.com/token';

    private const ESCOPO = 'https://www.googleapis.com/auth/drive.readonly';

    private const TIPO_PASTA = 'application/vnd.google-apps.folder';

    /** Trava de segurança contra paginação sem fim. */
    private const MAX_PAGINAS = 50;

    /** Token de acesso por conta de serviço, válido durante a execução. */
    private array $tokens = [];

    public function chave(): string
    {
        return 'google_drive';
    }

    public function nome(): string
    {
        return 'Google Drive (faturas)';
    }

    public function descricao(): string
    {
        return 'Pasta do Drive onde chegam as faturas em PDF. O sistema lê cada arquivo novo e lança o valor na despesa.';
    }

    public function textoAtiva(): string
    {
        return 'Ativa: a pasta é conferida de hora em hora e cada PDF novo é lido. Precisa da integração "Claude (leitura de faturas)" ativa.';
    }

    public function credenciaisObrigatorias(): array
    {
        return ['conta_de_servico'];
    }

    public function camposDeCredenciais(): array
    {
        return [
            Textarea::make('conta_de_servico')
                ->label('Chave da conta de serviço (JSON)')
                ->helperText('Google Cloud › IAM › Contas de serviço › Chaves › Adicionar chave › JSON. Cole aqui o conteúdo inteiro do arquivo baixado.')
                ->rows(4)
                ->columnSpanFull()
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && self::lerContaDeServico((string) $value) === null) {
                        $fail('Este não é o arquivo JSON de uma conta de serviço do Google (faltam "client_email" e "private_key").');
                    }
                }),
        ];
    }

    public function camposDeConfiguracao(): array
    {
        return [
            TextInput::make('pasta')
                ->label('Pasta das faturas')
                ->placeholder('https://drive.google.com/drive/folders/...')
                ->helperText(function (?Integracao $record): string {
                    $email = $record ? self::lerContaDeServico($record->credencial('conta_de_servico'))['client_email'] ?? null : null;

                    return $email
                        ? "Link ou ID da pasta. Compartilhe a pasta, como leitor, com {$email}."
                        : 'Link ou ID da pasta. Depois de salvar a chave, aparece aqui o e-mail com quem a pasta deve ser compartilhada.';
                })
                ->maxLength(255)
                ->columnSpanFull(),
        ];
    }

    public function configuracaoPadrao(): array
    {
        return ['pasta' => null];
    }

    public function testarConexao(Integracao $integracao): string
    {
        $nome = $this->conferirPasta($integracao);
        $conteudo = $this->conteudoDaPasta($integracao);
        $pdfs = count($conteudo['pdfs']);

        return rtrim(sprintf('Conectado. Pasta "%s" com %d PDF%s. ', $nome, $pdfs, $pdfs === 1 ? '' : 's').self::descreverIgnorados($conteudo));
    }

    /**
     * Confere se a conta de serviço enxerga a pasta e devolve o nome dela.
     *
     * Sem isso, uma pasta que não foi compartilhada passa por pasta vazia: a
     * listagem do Drive devolve zero arquivos em vez de erro.
     *
     * @throws FalhaNaIntegracao
     */
    public function conferirPasta(Integracao $integracao): string
    {
        $pasta = $this->pasta($integracao);
        $email = self::lerContaDeServico($integracao->credencial('conta_de_servico'))['client_email'] ?? 'o e-mail da conta de serviço';

        $resposta = $this->chamar(
            fn () => $this->cliente($integracao)->get("/files/{$pasta}", [
                'fields' => 'id,name,mimeType',
                'supportsAllDrives' => 'true',
            ]),
            naoEncontrado: "A conta de serviço não enxerga a pasta. No Drive, abra a pasta, clique em Compartilhar e adicione {$email} como leitor. Confira também se o link é o da pasta certa.",
        );

        if ($resposta->json('mimeType') !== self::TIPO_PASTA) {
            throw new FalhaNaIntegracao('O link informado não é de uma pasta do Drive.');
        }

        return (string) $resposta->json('name');
    }

    /**
     * PDFs que estão direto na pasta (subpastas não são lidas).
     *
     * @return list<array{id: string, nome: string, tamanho: int}>
     *
     * @throws FalhaNaIntegracao
     */
    public function listarPdfs(Integracao $integracao): array
    {
        return $this->conteudoDaPasta($integracao)['pdfs'];
    }

    /**
     * O que está direto na pasta: os PDFs, que são lidos, e a contagem do que
     * fica de fora (outros tipos de arquivo e subpastas), para explicar uma
     * busca que não trouxe nada.
     *
     * @return array{pdfs: list<array{id: string, nome: string, tamanho: int}>, outros: int, subpastas: int}
     *
     * @throws FalhaNaIntegracao
     */
    public function conteudoDaPasta(Integracao $integracao): array
    {
        $pasta = $this->pasta($integracao);
        $conteudo = ['pdfs' => [], 'outros' => 0, 'subpastas' => 0];
        $pagina = null;

        for ($i = 0; $i < self::MAX_PAGINAS; $i++) {
            $resposta = $this->chamar(fn () => $this->cliente($integracao)->get('/files', array_filter([
                'q' => "'{$pasta}' in parents and trashed = false",
                'fields' => 'nextPageToken,files(id,name,size,mimeType)',
                'orderBy' => 'createdTime',
                'pageSize' => 200,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
                'pageToken' => $pagina,
            ])));

            foreach ($resposta->json('files') ?? [] as $arquivo) {
                $tipo = (string) ($arquivo['mimeType'] ?? '');
                $nome = (string) ($arquivo['name'] ?? $arquivo['id']);

                if ($tipo === self::TIPO_PASTA) {
                    $conteudo['subpastas']++;
                } elseif (self::ehPdf($tipo, $nome)) {
                    $conteudo['pdfs'][] = ['id' => (string) $arquivo['id'], 'nome' => $nome, 'tamanho' => (int) ($arquivo['size'] ?? 0)];
                } else {
                    $conteudo['outros']++;
                }
            }

            $pagina = $resposta->json('nextPageToken');

            if (blank($pagina)) {
                break;
            }
        }

        return $conteudo;
    }

    /**
     * Frase sobre o que a pasta tem e não é lido; vazia quando não há nada de fora.
     *
     * @param  array{outros: int, subpastas: int}  $conteudo
     */
    public static function descreverIgnorados(array $conteudo): string
    {
        $partes = array_filter([
            match (true) {
                $conteudo['outros'] === 0 => null,
                $conteudo['outros'] === 1 => '1 arquivo que não é PDF',
                default => "{$conteudo['outros']} arquivos que não são PDF",
            },
            match (true) {
                $conteudo['subpastas'] === 0 => null,
                $conteudo['subpastas'] === 1 => '1 subpasta',
                default => "{$conteudo['subpastas']} subpastas",
            },
        ]);

        if ($partes === []) {
            return '';
        }

        $plural = $conteudo['outros'] + $conteudo['subpastas'] > 1;

        return ($plural ? 'Ficaram' : 'Ficou').' de fora '.implode(' e ', $partes).': só PDFs soltos na pasta são lidos.';
    }

    /**
     * PDF pelo tipo informado pelo Drive ou, quando quem subiu não informou o
     * tipo (envio por robô), pela extensão. Documentos do Google nunca contam.
     */
    private static function ehPdf(string $tipo, string $nome): bool
    {
        if ($tipo === 'application/pdf') {
            return true;
        }

        return ! str_starts_with($tipo, 'application/vnd.google-apps') && str_ends_with(mb_strtolower($nome), '.pdf');
    }

    /**
     * Conteúdo do arquivo.
     *
     * @throws FalhaNaIntegracao
     */
    public function baixar(Integracao $integracao, string $arquivoId): string
    {
        return $this->chamar(fn () => $this->cliente($integracao)->get("/files/{$arquivoId}", [
            'alt' => 'media',
            'supportsAllDrives' => 'true',
        ]))->body();
    }

    /**
     * Aceita o link da pasta ou só o ID.
     */
    public function pasta(Integracao $integracao): string
    {
        $informada = trim((string) $integracao->config('pasta'));

        if (preg_match('~/folders/([\w-]+)~', $informada, $partes)) {
            return $partes[1];
        }

        if ($informada === '' || ! preg_match('/^[\w-]+$/', $informada)) {
            throw new FalhaNaIntegracao('Informe o link da pasta do Drive onde chegam as faturas.');
        }

        return $informada;
    }

    /**
     * @return ?array{client_email: string, private_key: string}
     */
    public static function lerContaDeServico(?string $json): ?array
    {
        $dados = json_decode((string) $json, true);

        if (! is_array($dados) || blank($dados['client_email'] ?? null) || blank($dados['private_key'] ?? null)) {
            return null;
        }

        return ['client_email' => (string) $dados['client_email'], 'private_key' => (string) $dados['private_key']];
    }

    private function cliente(Integracao $integracao): PendingRequest
    {
        return Http::baseUrl(self::URL)
            ->withToken($this->token($integracao))
            ->timeout(60)
            ->retry(2, 1000, throw: false);
    }

    /**
     * Troca um JWT assinado com a chave da conta de serviço por um token de acesso.
     */
    private function token(Integracao $integracao): string
    {
        $conta = self::lerContaDeServico($integracao->credencial('conta_de_servico'))
            ?? throw new FalhaNaIntegracao('Informe a chave da conta de serviço do Google.');

        if (isset($this->tokens[$conta['client_email']])) {
            return $this->tokens[$conta['client_email']];
        }

        $codificar = fn (string $dados): string => rtrim(strtr(base64_encode($dados), '+/', '-_'), '=');
        $agora = time();

        $conteudo = $codificar(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$codificar(json_encode([
            'iss' => $conta['client_email'],
            'scope' => self::ESCOPO,
            'aud' => self::URL_TOKEN,
            'iat' => $agora,
            'exp' => $agora + 3600,
        ]));

        if (! @openssl_sign($conteudo, $assinatura, $conta['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new FalhaNaIntegracao('A chave da conta de serviço do Google é inválida. Gere uma nova chave JSON e cole de novo.');
        }

        try {
            $resposta = Http::asForm()->timeout(30)->retry(2, 1000, throw: false)->post(self::URL_TOKEN, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $conteudo.'.'.$codificar($assinatura),
            ]);
        } catch (ConnectionException) {
            throw new FalhaNaIntegracao('Não foi possível conectar ao Google. Tente de novo em alguns minutos.');
        }

        if ($resposta->failed() || blank($resposta->json('access_token'))) {
            throw new FalhaNaIntegracao('O Google recusou a conta de serviço. Confira se a chave não foi apagada no Google Cloud.');
        }

        return $this->tokens[$conta['client_email']] = (string) $resposta->json('access_token');
    }

    /**
     * @param  Closure(): Response  $chamada
     */
    private function chamar(Closure $chamada, ?string $naoEncontrado = null): Response
    {
        try {
            $resposta = $chamada();
        } catch (ConnectionException) {
            throw new FalhaNaIntegracao('Não foi possível conectar ao Google Drive. Tente de novo em alguns minutos.');
        }

        if ($resposta->successful()) {
            return $resposta;
        }

        throw new FalhaNaIntegracao(match ($resposta->status()) {
            401 => 'O Google recusou a conta de serviço. Confira a chave.',
            403 => str_contains((string) $resposta->json('error.message'), 'has not been used')
                ? 'A API do Google Drive não está ativada no projeto do Google Cloud. Ative "Google Drive API" e tente de novo.'
                : 'A conta de serviço não tem acesso. Compartilhe a pasta com o e-mail da conta de serviço.',
            404 => $naoEncontrado ?? 'Pasta ou arquivo não encontrado. Confira o link e se a pasta foi compartilhada com o e-mail da conta de serviço.',
            default => 'O Google Drive respondeu com erro '.$resposta->status().'. Tente de novo em alguns minutos.',
        });
    }
}
