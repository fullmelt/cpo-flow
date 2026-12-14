<?php

namespace App\Cadastros;

use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Fornecedor;
use Illuminate\Database\Eloquent\Model;

/**
 * Os quatro cadastros das telas novas, pelo nome que vai na URL
 * (/cadastros/{tipo} e /dados/cadastros/{tipo}).
 */
enum TipoDeCadastro: string
{
    case Fornecedores = 'fornecedores';
    case Categorias = 'categorias';
    case CentrosDeCusto = 'centros-de-custo';
    case ContasDePagamento = 'contas-de-pagamento';

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return match ($this) {
            self::Fornecedores => Fornecedor::class,
            self::Categorias => Categoria::class,
            self::CentrosDeCusto => CentroCusto::class,
            self::ContasDePagamento => ContaPagamento::class,
        };
    }

    public function titulo(): string
    {
        return match ($this) {
            self::Fornecedores => 'Fornecedores',
            self::Categorias => 'Categorias',
            self::CentrosDeCusto => 'Centros de custo',
            self::ContasDePagamento => 'Contas de pagamento',
        };
    }

    /** "Novo fornecedor", "Nova categoria"... */
    public function tituloDoNovo(): string
    {
        return match ($this) {
            self::Fornecedores => 'Novo fornecedor',
            self::Categorias => 'Nova categoria',
            self::CentrosDeCusto => 'Novo centro de custo',
            self::ContasDePagamento => 'Nova conta de pagamento',
        };
    }

    public static function daUrl(string $tipo): self
    {
        return self::tryFrom($tipo) ?? abort(404);
    }
}
