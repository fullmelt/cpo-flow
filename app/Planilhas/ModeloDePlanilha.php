<?php

namespace App\Planilhas;

use DateTimeImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * A planilha-modelo para baixar: a aba "Despesas" com as colunas que a
 * importação reconhece sozinha e duas linhas de exemplo, e a aba "Como
 * preencher" com a explicação de cada coluna.
 */
final class ModeloDePlanilha
{
    public const NOME = 'modelo-de-despesas.xlsx';

    /**
     * Gera o arquivo num caminho temporário e devolve o caminho.
     */
    public function gerar(): string
    {
        $caminho = sys_get_temp_dir().'/modelo-'.bin2hex(random_bytes(8)).'.xlsx';
        $negrito = (new Style)->setFontBold();
        $data = (new Style)->setFormat('dd/mm/yyyy');
        $mes = (new Style)->setFormat('mm/yyyy');
        $dinheiro = (new Style)->setFormat('#,##0.00');

        $campos = Campo::cases();
        $coluna = fn (Campo $campo): int => array_search($campo, $campos, true);
        $estilos = [
            $coluna(Campo::Valor) => $dinheiro,
            $coluna(Campo::ValorPago) => $dinheiro,
            $coluna(Campo::Vencimento) => $data,
            $coluna(Campo::PagoEm) => $data,
            $coluna(Campo::Competencia) => $mes,
        ];

        $escritor = new Writer;
        $escritor->openToFile($caminho);
        $escritor->getCurrentSheet()->setName('Despesas');
        $escritor->addRow(Row::fromValues(array_map(fn (Campo $campo): string => $campo->rotulo(), $campos), $negrito));

        foreach ($this->exemplos() as $exemplo) {
            $valores = array_map(fn (Campo $campo): mixed => $exemplo[$campo->value] ?? '', $campos);
            $escritor->addRow(Row::fromValuesWithStyles($valores, null, $estilos));
        }

        $escritor->addNewSheetAndMakeItCurrent()->setName('Como preencher');
        $escritor->addRow(Row::fromValues(['Coluna', 'Como preencher'], $negrito));
        $escritor->addRow(Row::fromValues(['', 'Só a primeira aba é importada. Os nomes das colunas podem ser outros: na importação você diz qual coluna é qual.']));

        foreach ($campos as $campo) {
            $escritor->addRow(Row::fromValues([$campo->rotulo(), $campo->ajuda()]));
        }

        $escritor->close();

        return $caminho;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function exemplos(): array
    {
        return [
            [
                Campo::Descricao->value => 'Aluguel da sede',
                Campo::Fornecedor->value => 'Imobiliária Exemplo',
                Campo::Categoria->value => 'Ocupação › Aluguel',
                Campo::CentroCusto->value => 'Administrativo',
                Campo::Valor->value => 8500.00,
                Campo::Vencimento->value => new DateTimeImmutable('2026-01-10'),
                Campo::Competencia->value => new DateTimeImmutable('2026-01-01'),
                Campo::PagoEm->value => new DateTimeImmutable('2026-01-09'),
                Campo::Conta->value => 'Conta corrente',
            ],
            [
                Campo::Descricao->value => 'Licenças de software',
                Campo::Fornecedor->value => 'Fornecedor Exemplo Ltda',
                Campo::Documento->value => '11.222.333/0001-81',
                Campo::Categoria->value => 'Tecnologia',
                Campo::Valor->value => 1200.50,
                Campo::Vencimento->value => new DateTimeImmutable('2026-02-15'),
                Campo::NumeroDocumento->value => 'NF 1234',
                Campo::Observacoes->value => 'Sem "Pago em": entra em aberto.',
            ],
        ];
    }
}
