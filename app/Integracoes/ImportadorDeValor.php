<?php

namespace App\Integracoes;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoImportacao;
use App\Exceptions\OperacaoInvalida;
use App\Integracoes\Cambio\BancoCentral;
use App\Models\Despesa;
use App\Models\Importacao;
use App\Models\Integracao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Preenche o valor de uma despesa "aguardando valor" que vem de uma integração:
 * pergunta ao conector quanto custou a competência, converte para real pela
 * PTAX de venda do último dia útil do mês (mais o acréscimo configurado) e grava.
 * Cada tentativa vira uma linha em "importacoes", com sucesso ou com o erro.
 */
final class ImportadorDeValor
{
    public function __construct(private BancoCentral $bancoCentral) {}

    public function importar(Despesa $despesa, ?int $executadoPor = null): Importacao
    {
        $chave = $despesa->integracaoDeOrigem()
            ?? throw new OperacaoInvalida('O valor desta despesa não vem de uma integração.');

        if ($despesa->situacao !== SituacaoDespesa::AguardandoValor) {
            throw new OperacaoInvalida('Esta despesa já tem valor.');
        }

        $competencia = CarbonImmutable::parse($despesa->competencia)->startOfMonth();
        $fimDoMes = $competencia->endOfMonth();

        if (CarbonImmutable::today()->lte($fimDoMes)) {
            throw new OperacaoInvalida('O mês '.$competencia->format('m/Y').' ainda não terminou; o valor só fecha depois do último dia.');
        }

        $integracao = Integracao::para($chave);
        $nome = $integracao->conector()->nome();

        if (! $integracao->ativa || ! $integracao->estaConfigurada()) {
            throw new OperacaoInvalida("A integração {$nome} não está ativa ou faltam as credenciais (Administração › Integrações).");
        }

        try {
            $apuracao = Conectores::deValor($chave)->apurar($integracao, $competencia);
            $cambio = $this->bancoCentral->ptaxVenda($apuracao->moeda, $fimDoMes->startOfDay());
        } catch (FalhaNaIntegracao $falha) {
            Importacao::create([
                'integracao' => $chave,
                'despesa_id' => $despesa->id,
                'competencia' => $competencia,
                'situacao' => SituacaoImportacao::Falha,
                'erro' => $falha->getMessage(),
                'executado_por' => $executadoPor,
            ]);

            throw new OperacaoInvalida("{$nome}: {$falha->getMessage()}");
        }

        $acrescimo = (string) $integracao->config('acrescimo_percentual', 0);
        $valor = BancoCentral::converter($apuracao->valorCentavos, $cambio['cotacao'], $acrescimo);

        return DB::transaction(function () use ($despesa, $chave, $competencia, $apuracao, $cambio, $acrescimo, $valor, $executadoPor) {
            $atual = Despesa::query()->lockForUpdate()->findOrFail($despesa->id);

            if ($atual->situacao !== SituacaoDespesa::AguardandoValor) {
                throw new OperacaoInvalida('Esta despesa ganhou valor enquanto a importação rodava.');
            }

            $atual->valor_centavos = $valor;
            $atual->save();

            $despesa->setRawAttributes($atual->getAttributes(), true);

            return Importacao::create([
                'integracao' => $chave,
                'despesa_id' => $despesa->id,
                'competencia' => $competencia,
                'situacao' => SituacaoImportacao::Sucesso,
                'moeda' => $apuracao->moeda,
                'valor_original_centavos' => $apuracao->valorCentavos,
                'cotacao' => $cambio['cotacao'],
                'data_cotacao' => $cambio['data'],
                'acrescimo_percentual' => $acrescimo,
                'valor_centavos' => $valor,
                'detalhes' => $apuracao->detalhes,
                'executado_por' => $executadoPor,
            ]);
        });
    }

    /**
     * Tenta todas as despesas de integração aguardando valor cujo mês já terminou.
     *
     * @return array{importadas: int, falhas: list<string>}
     */
    public function importarPendentes(): array
    {
        $pendentes = Despesa::query()
            ->with('recorrencia')
            ->where('situacao', SituacaoDespesa::AguardandoValor)
            ->where('competencia', '<', CarbonImmutable::today()->startOfMonth())
            ->whereHas('recorrencia', fn ($q) => $q->whereNotNull('integracao'))
            ->get();

        $importadas = 0;
        $falhas = [];

        foreach ($pendentes as $despesa) {
            try {
                $this->importar($despesa);
                $importadas++;
            } catch (OperacaoInvalida $erro) {
                $falhas[] = "{$despesa->descricao}: {$erro->getMessage()}";
            }
        }

        return ['importadas' => $importadas, 'falhas' => $falhas];
    }
}
