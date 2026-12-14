<?php

namespace App\Integracoes\Claude;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use App\Integracoes\CampoDeIntegracao;
use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\Integravel;
use App\Models\Integracao;
use GuzzleHttp\Client as Guzzle;
use Psr\Http\Client\ClientInterface;

/**
 * Claude (API da Anthropic): lê o PDF de uma fatura e devolve os dados para o
 * lançamento. Aqui ficam a chave e o cliente; a leitura está em LeitorClaude.
 */
final class Claude implements Integravel
{
    /** Segundos para uma resposta; um PDF grande pode levar mais de um minuto. */
    private const TEMPO_LIMITE = 180;

    /**
     * @param  ?ClientInterface  $transporte  Só os testes passam um, para não chamar a API de verdade.
     */
    public function __construct(private ?ClientInterface $transporte = null) {}

    public function chave(): string
    {
        return 'claude';
    }

    public function nome(): string
    {
        return 'Claude (leitura de faturas)';
    }

    public function descricao(): string
    {
        return 'Lê o PDF de cada fatura (fornecedor, valor, vencimento, mês de referência) e sugere a categoria das despesas novas pela descrição, pela API da Anthropic.';
    }

    public function textoAtiva(): string
    {
        return 'Ativa: as faturas que chegam são lidas automaticamente e a categoria das despesas novas é sugerida pela descrição. O uso é cobrado pela Anthropic por pedido.';
    }

    public function credenciaisObrigatorias(): array
    {
        return ['api_key'];
    }

    public function camposDeCredenciais(): array
    {
        return [
            new CampoDeIntegracao(
                nome: 'api_key',
                rotulo: 'Chave da API',
                tipo: CampoDeIntegracao::SENHA,
                ajuda: 'Console da Anthropic (platform.claude.com) › API keys › Create key.',
            ),
        ];
    }

    public function camposDeConfiguracao(Integracao $integracao): array
    {
        return [];
    }

    public function configuracaoPadrao(): array
    {
        return [];
    }

    public function testarConexao(Integracao $integracao): string
    {
        $modelo = self::modelo();

        try {
            $resposta = $this->cliente($integracao)->models->retrieve($modelo);
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new FalhaNaIntegracao('A Anthropic recusou a chave da API. Confira se ela foi copiada inteira e não foi revogada.');
        } catch (NotFoundException) {
            throw new FalhaNaIntegracao("A chave funciona, mas não tem acesso ao modelo {$modelo}.");
        } catch (APIStatusException $erro) {
            throw new FalhaNaIntegracao('A Anthropic respondeu com erro '.$erro->status.'. Tente de novo em alguns minutos.');
        } catch (APIConnectionException) {
            throw new FalhaNaIntegracao('Não foi possível conectar à Anthropic. Tente de novo em alguns minutos.');
        }

        return 'Conectado. Modelo: '.($resposta->displayName ?? $modelo).'.';
    }

    /**
     * @throws FalhaNaIntegracao
     */
    public function cliente(Integracao $integracao, int $tempoLimite = self::TEMPO_LIMITE, int $novasTentativas = 2): Client
    {
        $chave = $integracao->credencial('api_key')
            ?? throw new FalhaNaIntegracao('Informe a chave da API da Anthropic (Administração › Integrações).');

        return new Client(apiKey: $chave, requestOptions: [
            'transporter' => $this->transporte ?? new Guzzle(['timeout' => $tempoLimite]),
            'maxRetries' => $novasTentativas,
        ]);
    }

    public static function modelo(): string
    {
        return (string) config('services.anthropic.modelo');
    }
}
