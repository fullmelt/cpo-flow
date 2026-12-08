<?php

namespace App\Faturas;

use App\Enums\SituacaoFatura;
use App\Exceptions\OperacaoInvalida;
use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\GoogleDrive\GoogleDrive;
use App\Jobs\LerFatura;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Support\Arquivos;
use Illuminate\Support\Str;

/**
 * Traz para o sistema os PDFs novos da pasta do Drive: guarda uma cópia no
 * bucket, registra a fatura e manda ler. O Drive só é lido, nunca alterado;
 * o que já entrou é reconhecido pelo ID do arquivo.
 */
final class ReceptorDeFaturas
{
    public function __construct(private GoogleDrive $drive) {}

    /**
     * @return array{novas: int, erros: list<string>, pasta: string, pdfs: int, outros: int, subpastas: int}
     *
     * @throws OperacaoInvalida quando as integrações não estão prontas
     * @throws FalhaNaIntegracao quando o Drive não responde
     */
    public function buscarNoDrive(): array
    {
        $integracao = Integracao::para('google_drive');
        $claude = Integracao::para('claude');

        if (! $integracao->ativa || ! $integracao->estaConfigurada()) {
            throw new OperacaoInvalida('A integração "Google Drive (faturas)" não está ativa ou falta a chave (Administração › Integrações).');
        }

        if (! $claude->ativa || ! $claude->estaConfigurada()) {
            throw new OperacaoInvalida('A integração "Claude (leitura de faturas)" não está ativa ou falta a chave da API (Administração › Integrações).');
        }

        // Pasta que a conta de serviço não enxerga é erro, não "nenhuma fatura nova".
        $pasta = $this->drive->conferirPasta($integracao);
        $conteudo = $this->drive->conteudoDaPasta($integracao);
        $arquivos = collect($conteudo['pdfs']);

        $conhecidos = FaturaRecebida::query()
            ->where('origem', FaturaRecebida::ORIGEM_DRIVE)
            ->whereIn('arquivo_id', $arquivos->pluck('id'))
            ->pluck('arquivo_id')
            ->flip();

        $novas = 0;
        $erros = [];

        foreach ($arquivos->reject(fn (array $arquivo): bool => $conhecidos->has($arquivo['id'])) as $arquivo) {
            try {
                $this->receber($integracao, $arquivo);
                $novas++;
            } catch (FalhaNaIntegracao $falha) {
                // Fica para a próxima busca: o arquivo ainda não foi registrado.
                $erros[] = "{$arquivo['nome']}: {$falha->getMessage()}";
            }
        }

        return [
            'novas' => $novas,
            'erros' => $erros,
            'pasta' => $pasta,
            'pdfs' => $arquivos->count(),
            'outros' => $conteudo['outros'],
            'subpastas' => $conteudo['subpastas'],
        ];
    }

    /**
     * O resultado da busca em uma frase, dizendo por que nada entrou quando nada entrou.
     *
     * @param  array{novas: int, pasta: string, pdfs: int, outros: int, subpastas: int}  $resultado
     */
    public static function descrever(array $resultado): string
    {
        $principal = match (true) {
            $resultado['novas'] > 0 => "Faturas novas: {$resultado['novas']}.",
            $resultado['pdfs'] === 0 => "Nenhum PDF na pasta \"{$resultado['pasta']}\".",
            $resultado['pdfs'] === 1 => "Nenhuma fatura nova: o único PDF da pasta \"{$resultado['pasta']}\" já tinha sido recebido.",
            default => "Nenhuma fatura nova: os {$resultado['pdfs']} PDFs da pasta \"{$resultado['pasta']}\" já tinham sido recebidos.",
        };

        return trim($principal.' '.GoogleDrive::descreverIgnorados($resultado));
    }

    /**
     * Faturas que ficaram "lendo" por mais de uma hora (fila reiniciada no meio) voltam para a fila.
     */
    public function retomarParadas(): int
    {
        $paradas = FaturaRecebida::query()
            ->where('situacao', SituacaoFatura::Recebida)
            ->where('updated_at', '<', now()->subHour())
            ->get();

        foreach ($paradas as $fatura) {
            $fatura->touch();
            LerFatura::dispatch($fatura);
        }

        return $paradas->count();
    }

    /**
     * @param  array{id: string, nome: string, tamanho: int}  $arquivo
     */
    private function receber(Integracao $integracao, array $arquivo): FaturaRecebida
    {
        $dados = [
            'origem' => FaturaRecebida::ORIGEM_DRIVE,
            'arquivo_id' => $arquivo['id'],
            'nome_arquivo' => mb_substr($arquivo['nome'], 0, 255),
            'tamanho' => $arquivo['tamanho'],
        ];

        if ($arquivo['tamanho'] > LeitorClaude::TAMANHO_MAXIMO) {
            return FaturaRecebida::create($dados + [
                'situacao' => SituacaoFatura::Falha,
                'motivo' => 'O arquivo passa de 20 MB e não pode ser lido automaticamente. Lance a despesa à mão.',
            ]);
        }

        $pdf = $this->drive->baixar($integracao, $arquivo['id']);
        $hash = hash('sha256', $pdf);

        $repetida = FaturaRecebida::query()
            ->where('hash', $hash)
            ->where('situacao', '!=', SituacaoFatura::Falha)
            ->oldest('id')
            ->first();

        if ($repetida !== null) {
            return FaturaRecebida::create($dados + [
                'hash' => $hash,
                'caminho' => $repetida->caminho,
                'situacao' => SituacaoFatura::Descartada,
                'motivo' => "Arquivo idêntico ao da fatura nº {$repetida->id} ({$repetida->nome_arquivo}).",
            ]);
        }

        $caminho = 'faturas/'.now()->format('Y/m').'/'.Str::ulid().'.pdf';
        Arquivos::disco()->put($caminho, $pdf);

        $fatura = FaturaRecebida::create($dados + ['hash' => $hash, 'caminho' => $caminho, 'tamanho' => strlen($pdf)]);

        LerFatura::dispatch($fatura);

        return $fatura;
    }
}
