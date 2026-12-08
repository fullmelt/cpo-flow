<?php

namespace App\Planilhas;

use App\Exceptions\OperacaoInvalida;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\ODS\Options as OpcoesOds;
use OpenSpout\Reader\ODS\Reader as LeitorOds;
use OpenSpout\Reader\XLSX\Options as OpcoesXlsx;
use OpenSpout\Reader\XLSX\Reader as LeitorXlsx;
use Throwable;

/**
 * Lê CSV, Excel (.xlsx) e LibreOffice (.ods). Usa a primeira aba; a primeira
 * linha preenchida é o cabeçalho. CSV pode vir com ";" ou "," e em UTF-8 ou no
 * formato antigo do Excel brasileiro (Windows-1252).
 */
final class LeitorDePlanilha
{
    public const EXTENSOES = ['csv', 'txt', 'xlsx', 'ods'];

    public const MAXIMO_DE_LINHAS = 2000;

    public function ler(string $caminho, string $nomeOriginal): Planilha
    {
        $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));

        if (! in_array($extensao, self::EXTENSOES, true)) {
            throw new OperacaoInvalida('Envie a planilha em Excel (.xlsx), LibreOffice (.ods) ou CSV. Planilha .xls antiga: abra no Excel e salve como .xlsx.');
        }

        try {
            return $this->montar(in_array($extensao, ['csv', 'txt'], true)
                ? $this->linhasDoCsv($caminho)
                : $this->linhasDoExcel($caminho, $extensao));
        } catch (OperacaoInvalida $erro) {
            throw $erro;
        } catch (Throwable) {
            throw new OperacaoInvalida('Não foi possível ler a planilha. Confira se o arquivo abre no Excel e se não está protegido por senha.');
        }
    }

    /**
     * @param  iterable<int, list<mixed>>  $linhas  número da linha => valores
     */
    private function montar(iterable $linhas): Planilha
    {
        $cabecalhos = null;
        $dados = [];

        foreach ($linhas as $numero => $valores) {
            $valores = array_map(fn (mixed $valor): mixed => is_string($valor) ? trim($valor) : $valor, $valores);

            if ($this->vazia($valores)) {
                continue;
            }

            if ($cabecalhos === null) {
                $cabecalhos = $this->cabecalhos($valores);

                continue;
            }

            if (count($dados) >= self::MAXIMO_DE_LINHAS) {
                throw new OperacaoInvalida('A planilha passa de '.self::MAXIMO_DE_LINHAS.' linhas. Divida em arquivos menores (por ano, por exemplo).');
            }

            $dados[] = ['numero' => $numero, 'valores' => array_values($valores)];
        }

        if ($cabecalhos === null || $dados === []) {
            throw new OperacaoInvalida('A planilha está vazia. A primeira linha precisa ter os nomes das colunas e as seguintes, as despesas.');
        }

        return new Planilha($cabecalhos, $dados);
    }

    /**
     * @param  list<mixed>  $valores
     * @return list<string>
     */
    private function cabecalhos(array $valores): array
    {
        $cabecalhos = [];

        foreach (array_values($valores) as $indice => $valor) {
            $texto = trim((string) (is_scalar($valor) ? $valor : ''));
            $cabecalhos[] = $texto === '' ? 'Coluna '.($indice + 1) : $texto;
        }

        return $cabecalhos;
    }

    /**
     * @param  list<mixed>  $valores
     */
    private function vazia(array $valores): bool
    {
        foreach ($valores as $valor) {
            if ($valor !== null && $valor !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return iterable<int, list<mixed>>
     */
    private function linhasDoExcel(string $caminho, string $extensao): iterable
    {
        if ($extensao === 'xlsx') {
            $opcoes = new OpcoesXlsx;
            $opcoes->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $leitor = new LeitorXlsx($opcoes);
        } else {
            $opcoes = new OpcoesOds;
            $opcoes->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $leitor = new LeitorOds($opcoes);
        }

        $leitor->open($caminho);

        try {
            foreach ($leitor->getSheetIterator() as $aba) {
                $numero = 0;

                /** @var Row $linha */
                foreach ($aba->getRowIterator() as $linha) {
                    $numero++;

                    yield $numero => $linha->toArray();
                }

                // Só a primeira aba.
                break;
            }
        } finally {
            $leitor->close();
        }
    }

    /**
     * @return iterable<int, list<mixed>>
     */
    private function linhasDoCsv(string $caminho): iterable
    {
        $conteudo = (string) file_get_contents($caminho);
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);

        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }

        $primeiraLinha = strtok($conteudo, "\r\n") ?: '';
        $separador = collect([';', ',', "\t"])->sortByDesc(fn (string $candidato): int => substr_count($primeiraLinha, $candidato))->first();

        $arquivo = fopen('php://temp', 'r+');
        fwrite($arquivo, $conteudo);
        rewind($arquivo);

        try {
            $numero = 0;

            while (($valores = fgetcsv($arquivo, separator: $separador, escape: '')) !== false) {
                $numero++;

                yield $numero => $valores === [null] ? [] : $valores;
            }
        } finally {
            fclose($arquivo);
        }
    }
}
