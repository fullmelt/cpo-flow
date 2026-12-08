<?php

namespace App\Models;

use App\Enums\TipoValorRecorrencia;
use App\Models\Concerns\RegistraAtividade;
use Carbon\CarbonImmutable;
use Database\Factories\RecorrenciaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Despesa que se repete todo mês. Gera uma despesa por competência (mês), a
 * partir de "início" e até "fim" (ou para sempre), sempre o mês corrente e o
 * seguinte. Gerar de novo não duplica: há um índice único (recorrência, competência).
 *
 * @property TipoValorRecorrencia $tipo_valor
 * @property Carbon $inicio
 * @property ?Carbon $fim
 */
class Recorrencia extends Model
{
    /** @use HasFactory<RecorrenciaFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'recorrencias';

    protected $fillable = [
        'descricao',
        'fornecedor_id',
        'categoria_id',
        'centro_custo_id',
        'tipo_valor',
        'valor_centavos',
        'integracao',
        'dia_vencimento',
        'meses_apos_competencia',
        'inicio',
        'fim',
        'observacoes',
        'ativa',
    ];

    /** @var list<string> */
    protected array $camposAuditados = [
        'descricao',
        'fornecedor_id',
        'categoria_id',
        'centro_custo_id',
        'tipo_valor',
        'valor_centavos',
        'integracao',
        'dia_vencimento',
        'meses_apos_competencia',
        'inicio',
        'fim',
        'observacoes',
        'ativa',
    ];

    protected $attributes = [
        'ativa' => true,
        'meses_apos_competencia' => 0,
    ];

    protected function casts(): array
    {
        return [
            'tipo_valor' => TipoValorRecorrencia::class,
            'valor_centavos' => 'integer',
            'dia_vencimento' => 'integer',
            'meses_apos_competencia' => 'integer',
            'inicio' => 'date',
            'fim' => 'date',
            'ativa' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $recorrencia) {
            $recorrencia->criado_por ??= auth()->id();
        });

        static::saving(function (self $recorrencia) {
            $recorrencia->inicio = Carbon::parse($recorrencia->inicio)->startOfMonth();
            $recorrencia->fim = $recorrencia->fim ? Carbon::parse($recorrencia->fim)->startOfMonth() : null;

            // Cada tipo usa só o que lhe cabe.
            if ($recorrencia->tipo_valor !== TipoValorRecorrencia::Fixo) {
                $recorrencia->valor_centavos = null;
            }

            if ($recorrencia->tipo_valor !== TipoValorRecorrencia::Integracao) {
                $recorrencia->integracao = null;
            }
        });
    }

    // Relações

    /**
     * @return BelongsTo<Fornecedor, $this>
     */
    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /**
     * @return BelongsTo<Categoria, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * @return BelongsTo<CentroCusto, $this>
     */
    public function centroCusto(): BelongsTo
    {
        return $this->belongsTo(CentroCusto::class);
    }

    /**
     * @return HasMany<Despesa, $this>
     */
    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAtivas(Builder $query): void
    {
        $query->where('ativa', true);
    }

    // Regras

    public function vencimentoPara(CarbonImmutable $competencia): CarbonImmutable
    {
        $mes = $competencia->startOfMonth()->addMonthsNoOverflow($this->meses_apos_competencia);

        return $mes->setDay(min($this->dia_vencimento, $mes->daysInMonth));
    }

    /**
     * Competências (primeiro dia de cada mês) que a recorrência cobre até $ate, inclusive.
     *
     * @return list<CarbonImmutable>
     */
    public function competenciasAte(CarbonImmutable $ate): array
    {
        $ultima = $ate->startOfMonth();

        if ($this->fim && $this->fim->lt($ultima)) {
            $ultima = CarbonImmutable::parse($this->fim)->startOfMonth();
        }

        $competencias = [];

        for ($mes = CarbonImmutable::parse($this->inicio)->startOfMonth(); $mes->lte($ultima); $mes = $mes->addMonthNoOverflow()) {
            $competencias[] = $mes;
        }

        return $competencias;
    }

    /**
     * Cria as despesas que faltam até a competência $ate (padrão: o mês que vem).
     * Devolve quantas criou.
     */
    public function gerarDespesas(?CarbonImmutable $ate = null): int
    {
        if (! $this->ativa) {
            return 0;
        }

        $ate ??= CarbonImmutable::today()->addMonthNoOverflow();

        $existentes = $this->despesas()
            ->pluck('competencia')
            ->map(fn ($data) => Carbon::parse($data)->format('Y-m'))
            ->all();

        $criadas = 0;

        foreach ($this->competenciasAte($ate) as $competencia) {
            if (in_array($competencia->format('Y-m'), $existentes, true)) {
                continue;
            }

            try {
                $this->despesas()->create([
                    'descricao' => $this->descricao.' ('.$competencia->format('m/Y').')',
                    'fornecedor_id' => $this->fornecedor_id,
                    'categoria_id' => $this->categoria_id,
                    'centro_custo_id' => $this->centro_custo_id,
                    'valor_centavos' => $this->tipo_valor === TipoValorRecorrencia::Fixo ? $this->valor_centavos : null,
                    'vencimento' => $this->vencimentoPara($competencia),
                    'competencia' => $competencia,
                    'observacoes' => $this->observacoes,
                ]);
                $criadas++;
            } catch (UniqueConstraintViolationException) {
                // Outra execução criou a mesma competência ao mesmo tempo.
            }
        }

        return $criadas;
    }

    public function descricaoVencimento(): string
    {
        return match ($this->meses_apos_competencia) {
            0 => "Dia {$this->dia_vencimento} do próprio mês",
            1 => "Dia {$this->dia_vencimento} do mês seguinte",
            default => "Dia {$this->dia_vencimento}, {$this->meses_apos_competencia} meses depois",
        };
    }
}
