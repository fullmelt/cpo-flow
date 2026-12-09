<?php

namespace App\Planilhas;

use Illuminate\Support\Str;

/**
 * As colunas que a importação entende. Cada uma tem nomes alternativos, para
 * reconhecer sozinha os cabeçalhos mais comuns ("Valor (R$)", "Data de vencimento").
 */
enum Campo: string
{
    case Descricao = 'descricao';
    case Fornecedor = 'fornecedor';
    case Documento = 'documento';
    case Categoria = 'categoria';
    case CentroCusto = 'centro_custo';
    case Valor = 'valor';
    case Vencimento = 'vencimento';
    case Competencia = 'competencia';
    case NumeroDocumento = 'numero_documento';
    case Observacoes = 'observacoes';
    case PagoEm = 'pago_em';
    case ValorPago = 'valor_pago';
    case Conta = 'conta';

    public function rotulo(): string
    {
        return match ($this) {
            self::Descricao => 'Descrição',
            self::Fornecedor => 'Fornecedor',
            self::Documento => 'CNPJ ou CPF do fornecedor',
            self::Categoria => 'Categoria',
            self::CentroCusto => 'Centro de custo',
            self::Valor => 'Valor',
            self::Vencimento => 'Vencimento',
            self::Competencia => 'Competência',
            self::NumeroDocumento => 'Nº do documento',
            self::Observacoes => 'Observações',
            self::PagoEm => 'Pago em',
            self::ValorPago => 'Valor pago',
            self::Conta => 'Conta de pagamento',
        };
    }

    public function ajuda(): string
    {
        return match ($this) {
            self::Descricao => 'Obrigatória.',
            self::Fornecedor => 'Nome. Fornecedor que não existe é cadastrado.',
            self::Documento => 'Ajuda a achar o fornecedor certo. Opcional.',
            self::Categoria => 'Nome, ou "Pai › Filha" (com quantos níveis precisar). Categoria que não existe é cadastrada.',
            self::CentroCusto => 'Código ou nome. Centro que não existe é cadastrado.',
            self::Valor => 'Em branco, a despesa fica aguardando valor.',
            self::Vencimento => 'Obrigatório. Data, como 10/01/2026.',
            self::Competencia => 'Mês, como 01/2026. Em branco, usa o mês do vencimento.',
            self::NumeroDocumento => 'Nota fiscal, boleto. Opcional.',
            self::Observacoes => 'Opcional.',
            self::PagoEm => 'Data do pagamento. Preenchida, a despesa entra já paga.',
            self::ValorPago => 'Em branco, igual ao valor.',
            self::Conta => 'Por onde foi pago. Conta que não existe é cadastrada.',
        };
    }

    public function obrigatorio(): bool
    {
        return in_array($this, [self::Descricao, self::Vencimento], true);
    }

    /**
     * Cabeçalhos reconhecidos, já normalizados (ver normalizar()).
     *
     * @return list<string>
     */
    public function apelidos(): array
    {
        return match ($this) {
            self::Descricao => ['descricao', 'despesa', 'historico', 'conta', 'item', 'descricao da despesa'],
            self::Fornecedor => ['fornecedor', 'favorecido', 'beneficiario', 'credor', 'empresa', 'nome do fornecedor'],
            self::Documento => ['cnpj', 'cpf', 'cnpj cpf', 'cpf cnpj', 'documento do fornecedor', 'cnpj do fornecedor'],
            self::Categoria => ['categoria', 'tipo', 'tipo de despesa', 'classificacao', 'plano de contas'],
            self::CentroCusto => ['centro de custo', 'centro custo', 'cc', 'setor', 'departamento', 'area'],
            self::Valor => ['valor', 'valor r', 'valor total', 'total', 'valor previsto', 'valor da despesa'],
            self::Vencimento => ['vencimento', 'data de vencimento', 'data vencimento', 'vence em', 'data'],
            self::Competencia => ['competencia', 'mes', 'mes de referencia', 'referencia', 'mes ref'],
            self::NumeroDocumento => ['numero do documento', 'n do documento', 'documento', 'nota fiscal', 'nf', 'n nf', 'numero da nota', 'boleto'],
            self::Observacoes => ['observacoes', 'observacao', 'obs', 'comentarios', 'notas'],
            self::PagoEm => ['pago em', 'data de pagamento', 'data do pagamento', 'pagamento', 'data pagamento'],
            self::ValorPago => ['valor pago', 'valor do pagamento', 'pago r'],
            self::Conta => ['conta de pagamento', 'conta', 'forma de pagamento', 'meio de pagamento', 'banco', 'cartao'],
        };
    }

    /**
     * "Valor (R$)" vira "valor r"; "Nº do Documento" vira "n do documento".
     */
    public static function normalizar(string $texto): string
    {
        $texto = str_replace(['º', 'ª'], '', $texto);
        $palavras = preg_split('/[^a-z0-9]+/', Str::ascii(mb_strtolower($texto)), flags: PREG_SPLIT_NO_EMPTY);

        return implode(' ', $palavras);
    }

    /**
     * Para cada campo, a coluna (índice) que parece ser dele, ou null. Cada coluna
     * vai para um campo só; a ordem dos casos decide os empates ("Conta" é a
     * descrição se não houver coluna "Descrição").
     *
     * @param  list<string>  $cabecalhos
     * @return array<string, ?int>
     */
    public static function sugerirMapeamento(array $cabecalhos): array
    {
        $normalizados = array_map(fn (string $cabecalho): string => self::normalizar($cabecalho), $cabecalhos);
        $usadas = [];
        $mapeamento = [];

        // Primeiro os nomes exatos de cada campo, depois os apelidos, para "Conta de pagamento"
        // ir para a conta antes que "conta" a tome como descrição.
        foreach ([true, false] as $soNomeExato) {
            foreach (self::cases() as $campo) {
                if (isset($mapeamento[$campo->value])) {
                    continue;
                }

                $procurados = $soNomeExato ? [self::normalizar($campo->rotulo()), $campo->apelidos()[0]] : $campo->apelidos();

                foreach ($procurados as $apelido) {
                    $indice = array_search($apelido, $normalizados, true);

                    if ($indice !== false && ! in_array($indice, $usadas, true)) {
                        $mapeamento[$campo->value] = $indice;
                        $usadas[] = $indice;

                        break;
                    }
                }
            }
        }

        $resultado = [];

        foreach (self::cases() as $campo) {
            $resultado[$campo->value] = $mapeamento[$campo->value] ?? null;
        }

        return $resultado;
    }
}
