<?php

namespace App\Models;

use App\Enums\TipoContaPagamento;
use App\Models\Concerns\RegistraAtividade;
use Database\Factories\ContaPagamentoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * De onde sai o dinheiro: conta bancária, cartão corporativo, caixa.
 */
class ContaPagamento extends Model
{
    /** @use HasFactory<ContaPagamentoFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'contas_pagamento';

    protected $fillable = ['nome', 'tipo', 'observacoes', 'ativo'];

    /** @var list<string> */
    protected array $camposAuditados = ['nome', 'tipo', 'observacoes', 'ativo'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return [
            'tipo' => TipoContaPagamento::class,
            'ativo' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAtivas(Builder $query): void
    {
        $query->where('ativo', true);
    }
}
