<?php

namespace App\Models;

use App\Enums\SituacaoImportacao;
use App\Exceptions\AuditoriaImutavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Uma tentativa de buscar o valor de uma despesa numa integração, com o valor
 * original, a cotação usada e o resultado. Só inclusão, como as trilhas de auditoria.
 *
 * @property SituacaoImportacao $situacao
 * @property Carbon $competencia
 */
class Importacao extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'importacoes';

    protected $fillable = [
        'integracao',
        'despesa_id',
        'competencia',
        'situacao',
        'moeda',
        'valor_original_centavos',
        'cotacao',
        'data_cotacao',
        'acrescimo_percentual',
        'valor_centavos',
        'detalhes',
        'erro',
        'executado_por',
    ];

    protected function casts(): array
    {
        return [
            'situacao' => SituacaoImportacao::class,
            'competencia' => 'date',
            'data_cotacao' => 'date',
            'valor_original_centavos' => 'integer',
            'valor_centavos' => 'integer',
            'detalhes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new AuditoriaImutavel);
        static::deleting(fn () => throw new AuditoriaImutavel);
    }

    /**
     * @return BelongsTo<Despesa, $this>
     */
    public function despesa(): BelongsTo
    {
        return $this->belongsTo(Despesa::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executado_por');
    }
}
