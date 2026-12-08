<?php

namespace App\Integracoes\Cambio;

use App\Integracoes\FalhaNaIntegracao;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cotação PTAX de venda do Banco Central (API pública Olinda, sem chave).
 * Usa o fechamento do último dia útil até a data pedida.
 */
final class BancoCentral
{
    public const URL = 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/';

    /**
     * @return array{cotacao: string, data: CarbonImmutable}
     */
    public function ptaxVenda(string $moeda, CarbonImmutable $data): array
    {
        if ($moeda === 'BRL') {
            return ['cotacao' => '1.0000', 'data' => $data];
        }

        // Dez dias para trás cobrem fim de semana e feriados.
        $url = self::URL.'CotacaoMoedaPeriodo(moeda=@moeda,dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)'
            ."?@moeda='{$moeda}'"
            ."&@dataInicial='".$data->subDays(10)->format('m-d-Y')."'"
            ."&@dataFinalCotacao='".$data->format('m-d-Y')."'"
            .'&$format=json&$select=cotacaoVenda,dataHoraCotacao,tipoBoletim';

        try {
            $resposta = Http::acceptJson()->timeout(20)->retry(2, 1000, throw: false)->get($url);
        } catch (ConnectionException) {
            throw new FalhaNaIntegracao('Não foi possível consultar a cotação no Banco Central.');
        }

        if ($resposta->failed()) {
            throw new FalhaNaIntegracao("O Banco Central respondeu com erro {$resposta->status()} na consulta da cotação.");
        }

        $fechamentos = collect($resposta->json('value', []))
            ->filter(fn (array $linha) => str_starts_with((string) ($linha['tipoBoletim'] ?? ''), 'Fechamento'))
            ->sortBy('dataHoraCotacao');

        $ultimo = $fechamentos->last();

        if ($ultimo === null) {
            throw new FalhaNaIntegracao("Sem cotação de fechamento do {$moeda} no Banco Central até ".$data->format('d/m/Y').'.');
        }

        return [
            'cotacao' => number_format((float) $ultimo['cotacaoVenda'], 4, '.', ''),
            'data' => CarbonImmutable::parse($ultimo['dataHoraCotacao'])->startOfDay(),
        ];
    }

    /**
     * Converte centavos da moeda original em centavos de real, com arredondamento
     * comercial e sem float: cotação com 4 casas e acréscimo em % com 2 casas.
     */
    public static function converter(int $centavos, string $cotacao, string|float|int $acrescimoPercentual = 0): int
    {
        $cotacao4 = (int) round(((float) $cotacao) * 10_000);
        $acrescimo2 = (int) round(((float) $acrescimoPercentual) * 100);

        $produto = $centavos * $cotacao4 * (10_000 + $acrescimo2);

        return intdiv($produto + ($produto >= 0 ? 50_000_000 : -50_000_000), 100_000_000);
    }
}
