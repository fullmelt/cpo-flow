<?php

namespace App\Models;

use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Concerns\RegistraAtividade;
use Database\Factories\DespesaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Uma conta a pagar.
 *
 * A situação se ajusta sozinha enquanto a despesa está em aberto: sem valor,
 * "aguardando valor"; com valor, "a pagar". "Paga" e "cancelada" só mudam
 * pelos métodos registrarPagamento(), estornarPagamento() e cancelar().
 *
 * @property SituacaoDespesa $situacao
 * @property ?int $valor_centavos
 * @property Carbon $vencimento
 * @property Carbon $competencia
 */
class Despesa extends Model
{
    /** @use HasFactory<DespesaFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'despesas';

    protected $fillable = [
        'recorrencia_id',
        'descricao',
        'fornecedor_id',
        'categoria_id',
        'centro_custo_id',
        'valor_centavos',
        'vencimento',
        'competencia',
        'numero_documento',
        'observacoes',
        'anexos',
        'nomes_anexos',
    ];

    /** @var list<string> */
    protected array $camposAuditados = [
        'recorrencia_id',
        'descricao',
        'fornecedor_id',
        'categoria_id',
        'centro_custo_id',
        'valor_centavos',
        'vencimento',
        'competencia',
        'numero_documento',
        'situacao',
        'observacoes',
        'anexos',
        'motivo_cancelamento',
    ];

    protected function casts(): array
    {
        return [
            'situacao' => SituacaoDespesa::class,
            'valor_centavos' => 'integer',
            'vencimento' => 'date',
            'competencia' => 'date',
            'anexos' => 'array',
            'nomes_anexos' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $despesa) {
            $despesa->criado_por ??= auth()->id();
        });

        static::saving(function (self $despesa) {
            // Competência é sempre o primeiro dia do mês.
            $despesa->competencia = Carbon::parse($despesa->competencia ?? $despesa->vencimento)->startOfMonth();

            // O campo de anexos da tela devolve [] quando está vazio: grava null, para a trilha não registrar
            // "Anexos: — → []" em toda edição de despesa sem anexo.
            foreach (['anexos', 'nomes_anexos'] as $campo) {
                if ($despesa->{$campo} === []) {
                    $despesa->{$campo} = null;
                }
            }

            if ($despesa->situacao?->encerrada()) {
                return;
            }

            $despesa->situacao = $despesa->valor_centavos === null
                ? SituacaoDespesa::AguardandoValor
                : SituacaoDespesa::APagar;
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
     * @return BelongsTo<Recorrencia, $this>
     */
    public function recorrencia(): BelongsTo
    {
        return $this->belongsTo(Recorrencia::class);
    }

    /**
     * @return HasMany<Importacao, $this>
     */
    public function importacoes(): HasMany
    {
        return $this->hasMany(Importacao::class);
    }

    /**
     * Se o valor desta despesa vem de uma integração, a chave dela (ex.: "cloudtalk").
     */
    public function integracaoDeOrigem(): ?string
    {
        return $this->recorrencia?->integracao;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    /**
     * Todos os pagamentos, inclusive estornados.
     *
     * @return HasMany<Pagamento, $this>
     */
    public function pagamentos(): HasMany
    {
        return $this->hasMany(Pagamento::class);
    }

    /**
     * O pagamento que vale (não estornado). Uma despesa paga tem exatamente um.
     *
     * @return HasOne<Pagamento, $this>
     */
    public function pagamentoValido(): HasOne
    {
        return $this->hasOne(Pagamento::class)->whereNull('estornado_em')->latestOfMany();
    }

    // Escopos

    /**
     * A pagar e com vencimento antes de hoje.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAtrasadas(Builder $query): void
    {
        $query->where('situacao', SituacaoDespesa::APagar)->whereDate('vencimento', '<', today());
    }

    /**
     * Ainda não pagas nem canceladas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEmAberto(Builder $query): void
    {
        $query->whereIn('situacao', [SituacaoDespesa::AguardandoValor, SituacaoDespesa::APagar]);
    }

    // Regras

    public function estaAtrasada(): bool
    {
        return $this->situacao === SituacaoDespesa::APagar && $this->vencimento->lt(today());
    }

    /**
     * Rótulo e cor para a tela, considerando o atraso.
     *
     * @return array{rotulo: string, cor: string}
     */
    public function exibicaoSituacao(): array
    {
        if ($this->estaAtrasada()) {
            return ['rotulo' => 'Atrasada', 'cor' => 'danger'];
        }

        return ['rotulo' => $this->situacao->rotulo(), 'cor' => $this->situacao->cor()];
    }

    /**
     * @param  array{pago_em: mixed, valor_centavos: int, conta_pagamento_id?: ?int, comprovante?: ?string, nome_comprovante?: ?string, observacoes?: ?string}  $dados
     */
    public function registrarPagamento(array $dados): Pagamento
    {
        return DB::transaction(function () use ($dados) {
            $despesa = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if ($despesa->situacao !== SituacaoDespesa::APagar) {
                throw new OperacaoInvalida(match ($despesa->situacao) {
                    SituacaoDespesa::Paga => 'Esta despesa já está paga.',
                    SituacaoDespesa::Cancelada => 'Despesa cancelada não pode ser paga.',
                    SituacaoDespesa::AguardandoValor => 'Informe o valor da despesa antes de registrar o pagamento.',
                    default => 'Esta despesa não pode ser paga.',
                });
            }

            if (($dados['valor_centavos'] ?? 0) <= 0) {
                throw new OperacaoInvalida('O valor pago precisa ser maior que zero.');
            }

            $pagamento = $despesa->pagamentos()->create([
                'pago_em' => $dados['pago_em'],
                'valor_centavos' => $dados['valor_centavos'],
                'conta_pagamento_id' => $dados['conta_pagamento_id'] ?? null,
                'comprovante' => $dados['comprovante'] ?? null,
                'nome_comprovante' => $dados['nome_comprovante'] ?? null,
                'observacoes' => $dados['observacoes'] ?? null,
                'registrado_por' => auth()->id(),
            ]);

            $despesa->situacao = SituacaoDespesa::Paga;
            $despesa->save();

            $this->setRawAttributes($despesa->getAttributes(), true);

            return $pagamento;
        });
    }

    public function estornarPagamento(string $motivo): void
    {
        DB::transaction(function () use ($motivo) {
            $despesa = static::query()->lockForUpdate()->findOrFail($this->getKey());
            $pagamento = $despesa->pagamentoValido()->first();

            if ($despesa->situacao !== SituacaoDespesa::Paga || $pagamento === null) {
                throw new OperacaoInvalida('Esta despesa não tem pagamento para estornar.');
            }

            $pagamento->forceFill([
                'estornado_em' => now(),
                'estornado_por' => auth()->id(),
                'motivo_estorno' => $motivo,
            ])->save();

            // Volta a ficar em aberto; o saving recalcula "a pagar" ou "aguardando valor".
            $despesa->situacao = SituacaoDespesa::APagar;
            $despesa->save();

            $this->setRawAttributes($despesa->getAttributes(), true);
        });
    }

    public function cancelar(string $motivo): void
    {
        if ($this->situacao === SituacaoDespesa::Paga) {
            throw new OperacaoInvalida('Despesa paga não pode ser cancelada. Estorne o pagamento antes.');
        }

        if ($this->situacao === SituacaoDespesa::Cancelada) {
            throw new OperacaoInvalida('Esta despesa já está cancelada.');
        }

        $this->situacao = SituacaoDespesa::Cancelada;
        $this->motivo_cancelamento = $motivo;
        $this->save();
    }
}
