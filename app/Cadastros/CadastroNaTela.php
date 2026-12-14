<?php

namespace App\Cadastros;

use App\Categorias\Arvore;
use App\Despesas\ContasDoMes;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Pagamento;
use App\Models\Recorrencia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Os cadastros como a tela nova recebe (camelCase), com quantas despesas,
 * recorrências ou pagamentos usam cada um. "rotulo" é o texto dos seletores:
 * "código · nome" no centro de custo e o caminho inteiro na categoria.
 */
final class CadastroNaTela
{
    /**
     * Todos os do tipo (ativos e inativos), em ordem de nome; categorias em ordem de árvore.
     *
     * @return list<array<string, mixed>>
     */
    public static function lista(TipoDeCadastro $tipo, User $usuario): array
    {
        $uso = self::uso($tipo);

        if ($tipo === TipoDeCadastro::Categorias) {
            $arvore = Arvore::carregar();
            $categorias = Categoria::query()->get()->keyBy('id');

            return array_values(array_map(
                fn (int $id): array => self::categoria($categorias[$id], $arvore, $uso, $usuario),
                array_filter($arvore->emOrdem(), fn (int $id): bool => $categorias->has($id)),
            ));
        }

        return $tipo->model()::query()->orderBy('nome')->get()
            ->map(fn (Model $cadastro): array => self::item($tipo, $cadastro, $usuario, $uso))
            ->all();
    }

    /**
     * Um cadastro só (resposta de criar e editar).
     *
     * @param  ?array<string, Collection<int, int>>  $uso
     * @return array<string, mixed>
     */
    public static function item(TipoDeCadastro $tipo, Model $cadastro, User $usuario, ?array $uso = null): array
    {
        $uso ??= self::uso($tipo, $cadastro->getKey());

        return match ($tipo) {
            TipoDeCadastro::Fornecedores => self::fornecedor($cadastro, $uso),
            TipoDeCadastro::Categorias => self::categoria($cadastro, Arvore::carregar(), $uso, $usuario),
            TipoDeCadastro::CentrosDeCusto => self::centro($cadastro, $uso),
            TipoDeCadastro::ContasDePagamento => self::conta($cadastro, $uso),
        };
    }

    /**
     * @param  array<string, Collection<int, int>>  $uso
     * @return array<string, mixed>
     */
    private static function fornecedor(Fornecedor $fornecedor, array $uso): array
    {
        return [
            'id' => $fornecedor->id,
            'nome' => $fornecedor->nome,
            'rotulo' => $fornecedor->nome,
            'ativo' => $fornecedor->ativo,
            'documento' => $fornecedor->documento,
            'email' => $fornecedor->email,
            'telefone' => $fornecedor->telefone,
            'observacoes' => $fornecedor->observacoes,
            'despesas' => (int) ($uso['despesas'][$fornecedor->id] ?? 0),
        ];
    }

    /**
     * @param  array<string, Collection<int, int>>  $uso
     * @return array<string, mixed>
     */
    private static function categoria(Categoria $categoria, Arvore $arvore, array $uso, User $usuario): array
    {
        return [
            'id' => $categoria->id,
            'nome' => $categoria->nome,
            'rotulo' => $arvore->nomeCompleto($categoria->id),
            'ativo' => $categoria->ativo,
            'paiId' => $categoria->categoria_pai_id,
            'nivel' => count($arvore->linhagem($categoria->id)) - 1,
            'cor' => ContasDoMes::corDaCategoria($arvore->raiz($categoria->id)),
            'despesas' => (int) ($uso['despesas'][$categoria->id] ?? 0),
            'recorrencias' => (int) ($uso['recorrencias'][$categoria->id] ?? 0),
            'pode' => ['excluir' => $usuario->can('delete', $categoria)],
        ];
    }

    /**
     * @param  array<string, Collection<int, int>>  $uso
     * @return array<string, mixed>
     */
    private static function centro(CentroCusto $centro, array $uso): array
    {
        return [
            'id' => $centro->id,
            'codigo' => $centro->codigo,
            'nome' => $centro->nome,
            'rotulo' => $centro->rotulo(),
            'ativo' => $centro->ativo,
            'despesas' => (int) ($uso['despesas'][$centro->id] ?? 0),
        ];
    }

    /**
     * @param  array<string, Collection<int, int>>  $uso
     * @return array<string, mixed>
     */
    private static function conta(ContaPagamento $conta, array $uso): array
    {
        return [
            'id' => $conta->id,
            'nome' => $conta->nome,
            'rotulo' => $conta->nome,
            'ativo' => $conta->ativo,
            'tipo' => $conta->tipo?->value,
            'tipoRotulo' => $conta->tipo?->rotulo(),
            'observacoes' => $conta->observacoes,
            'pagamentos' => (int) ($uso['pagamentos'][$conta->id] ?? 0),
        ];
    }

    /**
     * Quantos registros usam cada cadastro: [relação => [id => quantidade]].
     *
     * @return array<string, Collection<int, int>>
     */
    private static function uso(TipoDeCadastro $tipo, ?int $somente = null): array
    {
        $contar = function (string $model, string $coluna) use ($somente): Collection {
            return $model::query()
                ->when($somente !== null, fn ($query) => $query->where($coluna, $somente))
                ->whereNotNull($coluna)
                ->groupBy($coluna)
                ->selectRaw("{$coluna} as cadastro, count(*) as quantidade")
                ->pluck('quantidade', 'cadastro');
        };

        return match ($tipo) {
            TipoDeCadastro::Fornecedores => ['despesas' => $contar(Despesa::class, 'fornecedor_id')],
            TipoDeCadastro::Categorias => [
                'despesas' => $contar(Despesa::class, 'categoria_id'),
                'recorrencias' => $contar(Recorrencia::class, 'categoria_id'),
            ],
            TipoDeCadastro::CentrosDeCusto => ['despesas' => $contar(Despesa::class, 'centro_custo_id')],
            TipoDeCadastro::ContasDePagamento => ['pagamentos' => $contar(Pagamento::class, 'conta_pagamento_id')],
        };
    }
}
