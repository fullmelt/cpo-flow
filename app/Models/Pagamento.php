<?php

namespace App\Models;

use App\Models\Concerns\RegistraAtividade;
use Database\Factories\PagamentoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pagamento de uma despesa. Não é editado nem apagado: se estiver errado, é
 * estornado (com motivo) pela despesa, e um novo pagamento é registrado.
 */
class Pagamento extends Model
{
    /** @use HasFactory<PagamentoFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'pagamentos';

    protected $fillable = [
        'pago_em',
        'valor_centavos',
        'conta_pagamento_id',
        'comprovante',
        'nome_comprovante',
        'observacoes',
        'registrado_por',
    ];

    /** @var list<string> */
    protected array $camposAuditados = [
        'despesa_id',
        'pago_em',
        'valor_centavos',
        'conta_pagamento_id',
        'comprovante',
        'observacoes',
        'estornado_em',
        'motivo_estorno',
    ];

    protected function casts(): array
    {
        return [
            'pago_em' => 'date',
            'valor_centavos' => 'integer',
            'estornado_em' => 'datetime',
        ];
    }

    public function estaEstornado(): bool
    {
        return $this->estornado_em !== null;
    }

    /**
     * @return BelongsTo<Despesa, $this>
     */
    public function despesa(): BelongsTo
    {
        return $this->belongsTo(Despesa::class);
    }

    /**
     * @return BelongsTo<ContaPagamento, $this>
     */
    public function conta(): BelongsTo
    {
        return $this->belongsTo(ContaPagamento::class, 'conta_pagamento_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function estornador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estornado_por');
    }
}
