<?php

namespace App\Despesas;

use App\Categorias\Arvore;
use App\Enums\SituacaoAprovacao;
use App\Exportacao\Coluna;
use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use Generator;

/**
 * A lista de despesas como planilha: a aba e os filtros da tela, na mesma ordem,
 * sem paginação. Uma linha por despesa, com o pagamento válido quando houver.
 */
final class ExportacaoDeDespesas
{
    public function __construct(private readonly ListaDeDespesas $lista) {}

    /**
     * @return list<Coluna>
     */
    public static function colunas(): array
    {
        return [
            Coluna::texto('Id', 8),
            Coluna::texto('Descrição', 40),
            Coluna::texto('Fornecedor', 30),
            Coluna::texto('CNPJ ou CPF', 20),
            Coluna::texto('Categoria', 32),
            Coluna::texto('Centro de custo', 22),
            Coluna::mes('Competência'),
            Coluna::data('Vencimento'),
            Coluna::dinheiro('Valor (R$)'),
            Coluna::texto('Situação', 18),
            Coluna::texto('Aprovação', 18),
            Coluna::data('Pago em'),
            Coluna::dinheiro('Valor pago (R$)'),
            Coluna::texto('Conta de pagamento', 22),
            Coluna::texto('Nº do documento', 18),
            Coluna::texto('Recorrência', 28),
            Coluna::texto('Observações', 40),
        ];
    }

    public function quantidade(): int
    {
        return $this->lista->daAba()->count();
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    public function linhas(): Generator
    {
        $arvore = Arvore::carregar();

        foreach ($this->lista->ordenadas()->with('pagamentoValido.conta')->lazy(500) as $despesa) {
            /** @var Despesa $despesa */
            $pagamento = $despesa->pagamentoValido;

            yield [
                (string) $despesa->id,
                $despesa->descricao,
                $despesa->fornecedor?->nome,
                $despesa->fornecedor?->documento,
                $arvore->existe($despesa->categoria_id) ? $arvore->nomeCompleto($despesa->categoria_id) : null,
                $despesa->centroCusto?->rotulo(),
                $despesa->competencia,
                $despesa->vencimento,
                $despesa->valor_centavos,
                $despesa->exibicaoSituacao()['rotulo'],
                $despesa->aprovacao?->rotulo(),
                $pagamento?->pago_em,
                $pagamento?->valor_centavos,
                $pagamento?->conta?->nome,
                $despesa->numero_documento,
                $despesa->recorrencia?->descricao,
                $despesa->observacoes,
            ];
        }
    }

    /**
     * Os filtros da tela com nomes legíveis, para a trilha de ações.
     *
     * @return array<string, string|null>
     */
    public function recorte(): array
    {
        $f = $this->lista->filtros();
        $mes = fn (?string $m) => $m ? substr($m, 5, 2).'/'.substr($m, 0, 4) : null;
        $data = fn (?string $d) => $d ? implode('/', array_reverse(explode('-', $d))) : null;

        return [
            'aba' => ListaDeDespesas::ABAS[$f['aba']] ?? $f['aba'],
            'busca' => $f['busca'],
            'aprovação' => $f['aprovacao'] ? SituacaoAprovacao::from($f['aprovacao'])->rotulo() : null,
            'fornecedor' => $f['fornecedor'] ? Fornecedor::query()->whereKey($f['fornecedor'])->value('nome') : null,
            'categoria' => $f['categoria'] && Arvore::carregar()->existe($f['categoria']) ? Arvore::carregar()->nomeCompleto($f['categoria']) : null,
            'centro de custo' => $f['centro'] ? CentroCusto::query()->find($f['centro'])?->rotulo() : null,
            'recorrência' => $f['recorrencia'] ? Recorrencia::query()->whereKey($f['recorrencia'])->value('descricao') : null,
            'planilha' => $f['planilha'] ? '#'.$f['planilha'] : null,
            'vencimento de' => $data($f['vencimentoDe']),
            'vencimento até' => $data($f['vencimentoAte']),
            'competência de' => $mes($f['competenciaDe']),
            'competência até' => $mes($f['competenciaAte']),
        ];
    }
}
