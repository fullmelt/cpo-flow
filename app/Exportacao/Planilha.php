<?php

namespace App\Exportacao;

use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Baixa uma tabela como planilha: Excel (.xlsx) ou CSV no jeito do Excel em
 * português (ponto e vírgula, vírgula decimal, UTF-8 com BOM).
 *
 * Dinheiro chega em centavos e só aqui vira número com casas decimais. Texto vai
 * sempre como texto: no Excel nunca vira fórmula, e no CSV o que começa com
 * =, +, - ou @ ganha um apóstrofo na frente (injeção de fórmula).
 */
final class Planilha
{
    public const FORMATOS = ['xlsx', 'csv'];

    /**
     * @param  list<Coluna>  $colunas
     * @param  iterable<array<int, mixed>>  $linhas  valores na ordem das colunas
     */
    public static function baixar(string $nome, string $formato, array $colunas, iterable $linhas): StreamedResponse
    {
        $formato = in_array($formato, self::FORMATOS, true) ? $formato : 'xlsx';
        $arquivo = $nome.'.'.$formato;

        return new StreamedResponse(
            fn () => $formato === 'csv' ? self::csv($colunas, $linhas) : self::xlsx($colunas, $linhas),
            200,
            [
                'Content-Type' => $formato === 'csv'
                    ? 'text/csv; charset=UTF-8'
                    : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$arquivo.'"',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /** Centavos como no Excel em português, sem separador de milhar: 123456 => "1234,56". */
    public static function decimal(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return $sinal.intdiv($centavos, 100).','.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Texto que o Excel leria como fórmula ganha um apóstrofo na frente. */
    public static function textoSeguro(string $texto): string
    {
        return preg_match('/^[=+\-@\t\r]/', $texto) ? "'".$texto : $texto;
    }

    /**
     * @param  list<Coluna>  $colunas
     * @param  iterable<array<int, mixed>>  $linhas
     */
    private static function csv(array $colunas, iterable $linhas): void
    {
        $saida = fopen('php://output', 'w');
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, array_map(fn (Coluna $c) => $c->titulo, $colunas), ';', '"', '');

        foreach ($linhas as $linha) {
            $valores = [];

            foreach ($colunas as $i => $coluna) {
                $valor = $linha[$i] ?? null;
                $valores[] = match (true) {
                    $valor === null || $valor === '' => '',
                    $coluna->tipo === Coluna::DINHEIRO => self::decimal((int) $valor),
                    $coluna->tipo === Coluna::DATA && $valor instanceof CarbonInterface => $valor->format('d/m/Y'),
                    $coluna->tipo === Coluna::MES && $valor instanceof CarbonInterface => $valor->format('m/Y'),
                    default => self::textoSeguro((string) $valor),
                };
            }

            fputcsv($saida, $valores, ';', '"', '');
        }

        fclose($saida);
    }

    /**
     * @param  list<Coluna>  $colunas
     * @param  iterable<array<int, mixed>>  $linhas
     */
    private static function xlsx(array $colunas, iterable $linhas): void
    {
        $opcoes = new Options;

        foreach ($colunas as $i => $coluna) {
            $opcoes->setColumnWidth($coluna->largura, $i + 1);
        }

        $planilha = new Writer($opcoes);
        $planilha->openToFile('php://output');
        $planilha->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));

        $titulo = (new Style)->setFontBold();
        $estilos = [
            Coluna::DINHEIRO => (new Style)->setFormat('#,##0.00'),
            Coluna::DATA => (new Style)->setFormat('dd/mm/yyyy'),
            Coluna::MES => (new Style)->setFormat('mm/yyyy'),
        ];

        $planilha->addRow(new Row(array_map(fn (Coluna $c): Cell => new StringCell($c->titulo, null), $colunas), $titulo));

        foreach ($linhas as $linha) {
            $celulas = [];

            foreach ($colunas as $i => $coluna) {
                $valor = $linha[$i] ?? null;
                $estilo = $estilos[$coluna->tipo] ?? null;
                $celulas[] = match (true) {
                    $valor === null || $valor === '' => new EmptyCell(null, null),
                    $coluna->tipo === Coluna::DINHEIRO => new NumericCell(((int) $valor) / 100, $estilo),
                    ($coluna->tipo === Coluna::DATA || $coluna->tipo === Coluna::MES) && $valor instanceof CarbonInterface => new DateTimeCell($valor->toDateTimeImmutable(), $estilo),
                    default => new StringCell((string) $valor, null),
                };
            }

            $planilha->addRow(new Row($celulas));
        }

        $planilha->close();
    }
}
