<?php

namespace App\Integracoes\CloudTalk;

use App\Filament\Campos\CampoValor;
use App\Integracoes\Apuracao;
use App\Integracoes\Conector;
use App\Integracoes\FalhaNaIntegracao;
use App\Models\Integracao;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * CloudTalk: o mês custa o valor fixo das licenças (cadastrado na integração)
 * mais a soma do custo das ligações da competência, lida da API REST
 * (GET /calls/index.json, campo BillingCall.price de cada ligação).
 *
 * A API não expõe faturas nem saldo, por isso as licenças são informadas à mão.
 */
final class CloudTalk implements Conector
{
    public const URL = 'https://my.cloudtalk.io/api';

    /** Máximo da API por página. */
    private const POR_PAGINA = 1000;

    /** Trava de segurança contra paginação sem fim (1 milhão de ligações). */
    private const MAX_PAGINAS = 1000;

    public function chave(): string
    {
        return 'cloudtalk';
    }

    public function nome(): string
    {
        return 'CloudTalk';
    }

    public function descricao(): string
    {
        return 'Licenças (valor fixo informado aqui) + custo das ligações do mês, lido da API do CloudTalk.';
    }

    public function textoAtiva(): string
    {
        return 'Ativa: depois que o mês termina, o valor das despesas desta integração é buscado toda madrugada até dar certo (ou pelo botão "Importar valor" na despesa).';
    }

    public function credenciaisObrigatorias(): array
    {
        return ['api_key_id', 'api_key_secret'];
    }

    public function camposDeCredenciais(): array
    {
        return [
            TextInput::make('api_key_id')
                ->label('API Key ID')
                ->helperText('No CloudTalk: Account › Settings › API Keys.'),
            TextInput::make('api_key_secret')
                ->label('API Key Secret')
                ->password(),
        ];
    }

    public function configuracaoPadrao(): array
    {
        return ['moeda' => 'USD', 'licencas_centavos' => 0, 'acrescimo_percentual' => '0'];
    }

    public function camposDeConfiguracao(): array
    {
        return [
            Select::make('moeda')
                ->label('Moeda da cobrança')
                ->options(['USD' => 'Dólar (USD)', 'EUR' => 'Euro (EUR)'])
                ->default('USD')
                ->required(),
            CampoValor::make('licencas_centavos', aceitaZero: true)
                ->label('Licenças por mês, na moeda da cobrança')
                ->prefix(null)
                ->helperText('Soma das licenças (agentes, números) que o CloudTalk cobra todo mês. Zero se não houver.')
                ->required(),
            TextInput::make('acrescimo_percentual')
                ->label('Acréscimo sobre o valor convertido (%)')
                ->helperText('IOF e spread do cartão, se quiser que o valor chegue perto da fatura do cartão. Zero para usar só a cotação.')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->step('0.01')
                ->default(0),
        ];
    }

    public function testarConexao(Integracao $integracao): string
    {
        $resposta = $this->chamar($integracao, ['limit' => 1, 'page' => 1]);
        $total = (int) data_get($resposta->json(), 'responseData.itemsCount', 0);

        return "Conexão com o CloudTalk funcionando ({$total} ligações no histórico).";
    }

    public function apurar(Integracao $integracao, CarbonImmutable $competencia): Apuracao
    {
        // O mês é o de São Paulo; a API trabalha em UTC.
        $fuso = config('app.timezone');
        $inicio = $competencia->setTimezone($fuso)->startOfMonth()->utc();
        $fim = $competencia->setTimezone($fuso)->endOfMonth()->utc();

        $microTotal = 0;
        $ligacoes = 0;
        $pagina = 1;

        do {
            $dados = $this->chamar($integracao, [
                'date_from' => $inicio->format('Y-m-d H:i:s'),
                'date_to' => $fim->format('Y-m-d H:i:s'),
                'limit' => self::POR_PAGINA,
                'page' => $pagina,
            ])->json('responseData');

            if (! is_array($dados)) {
                throw new FalhaNaIntegracao('O CloudTalk respondeu num formato inesperado.');
            }

            foreach ($dados['data'] ?? [] as $ligacao) {
                $microTotal += self::paraMicro(data_get($ligacao, 'BillingCall.price'));
                $ligacoes++;
            }

            $paginas = (int) ($dados['pageCount'] ?? 1);
            $pagina++;
        } while ($pagina <= $paginas && $pagina <= self::MAX_PAGINAS);

        $custoLigacoes = intdiv($microTotal + 5_000, 10_000);
        $licencas = (int) $integracao->config('licencas_centavos', 0);

        return new Apuracao(
            moeda: (string) $integracao->config('moeda', 'USD'),
            valorCentavos: $licencas + $custoLigacoes,
            detalhes: [
                'licencas_centavos' => $licencas,
                'ligacoes' => $ligacoes,
                'custo_ligacoes_centavos' => $custoLigacoes,
            ],
        );
    }

    /**
     * @param  array<string, int|string>  $parametros
     */
    private function chamar(Integracao $integracao, array $parametros): Response
    {
        try {
            $resposta = $this->cliente($integracao)->get('/calls/index.json', $parametros);
        } catch (ConnectionException) {
            throw new FalhaNaIntegracao('Não foi possível conectar ao CloudTalk. Tente de novo em alguns minutos.');
        }

        if ($resposta->status() === 401 || $resposta->status() === 403) {
            throw new FalhaNaIntegracao('O CloudTalk recusou as credenciais. Confira a API Key na tela de integrações.');
        }

        if ($resposta->failed()) {
            throw new FalhaNaIntegracao("O CloudTalk respondeu com erro {$resposta->status()}.");
        }

        return $resposta;
    }

    private function cliente(Integracao $integracao): PendingRequest
    {
        return Http::baseUrl(self::URL)
            ->withBasicAuth((string) $integracao->credencial('api_key_id'), (string) $integracao->credencial('api_key_secret'))
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 1000, throw: false);
    }

    /**
     * "0.034500" vira 34500 (milionésimos), sem passar por float.
     */
    public static function paraMicro(mixed $preco): int
    {
        if ($preco === null || $preco === '') {
            return 0;
        }

        $texto = trim((string) $preco);

        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $texto, $partes)) {
            throw new FalhaNaIntegracao("Preço de ligação inválido no CloudTalk: {$texto}");
        }

        $decimais = substr(str_pad($partes[3] ?? '', 6, '0'), 0, 6);
        $micro = ((int) $partes[2]) * 1_000_000 + (int) $decimais;

        return $partes[1] === '-' ? -$micro : $micro;
    }
}
