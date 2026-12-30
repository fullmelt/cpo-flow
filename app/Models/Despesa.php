<?php

namespace App\Models;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Concerns\RegistraAtividade;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
 * Aprovação (App\Aprovacao\RegrasDeAprovacao): despesa que exige aprovação
 * entra como "aguardando aprovação" e só pode ser paga depois de aprovada.
 * Mudar valor ou fornecedor de uma despesa aprovada, ou editar uma recusada,
 * devolve a despesa para a fila. Quem lançou não aprova nem recusa. Despesa
 * de recorrência com valor perto do anterior pode ser aprovada pelo sistema
 * (RegrasDeAprovacao::aprovaAutomaticamente(), aprovacao_automatica).
 *
 * @property SituacaoDespesa $situacao
 * @property ?SituacaoAprovacao $aprovacao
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
        'planilha_importada_id',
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
        'planilha_importada_id',
        'descricao',
        'fornecedor_id',
        'categoria_id',
        'centro_custo_id',
        'valor_centavos',
        'vencimento',
        'competencia',
        'numero_documento',
        'situacao',
        'aprovacao',
        'aprovacao_automatica',
        'motivo_recusa',
        'observacoes',
        'anexos',
        'motivo_cancelamento',
    ];

    /**
     * Mudanças que, numa despesa já aprovada, pedem nova aprovação.
     *
     * @var list<string>
     */
    private const CAMPOS_QUE_PEDEM_NOVA_APROVACAO = ['valor_centavos', 'fornecedor_id'];

    /**
     * Mudanças que, numa despesa recusada, a mandam de volta para a aprovação.
     *
     * @var list<string>
     */
    private const CAMPOS_DA_DESPESA = [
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
    ];

    /** Gravando uma despesa já paga fora do sistema: ver salvarComoHistorica(). */
    private bool $historica = false;

    protected function casts(): array
    {
        return [
            'situacao' => SituacaoDespesa::class,
            'aprovacao' => SituacaoAprovacao::class,
            'aprovacao_em' => 'datetime',
            'aprovacao_automatica' => 'boolean',
            'aprovacao_pedida_em' => 'datetime',
            'aprovacao_escalada_em' => 'datetime',
            'valor_centavos' => 'integer',
            'vencimento' => 'date',
            'competencia' => 'date',
            'anexos' => 'array',
            'nomes_anexos' => 'array',
        ];
    }

    /** Ligado só durante reclassificar(): a troca de categoria não mexe na aprovação. */
    private bool $mantendoAprovacao = false;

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

            if (! $despesa->historica && ! $despesa->mantendoAprovacao) {
                $despesa->ajustarAprovacao();
            }
        });
    }

    /**
     * Grava uma despesa que já foi paga fora do sistema (importação de planilha),
     * sem passar pela aprovação: o pagamento já aconteceu, não há o que aprovar.
     * Quem chama registra o pagamento logo em seguida.
     */
    public function salvarComoHistorica(): void
    {
        $this->historica = true;

        try {
            $this->save();
        } finally {
            $this->historica = false;
        }
    }

    /**
     * Põe na fila de aprovação, tira dela ou devolve a ela, conforme as regras
     * e o que mudou. Só para despesa em aberto (chamado no saving).
     */
    /**
     * Troca a categoria sem mexer em mais nada (aprovação incluída), para quando a
     * categoria antiga é excluída. Vale também para despesa paga ou cancelada: é só
     * reclassificação, e fica na trilha de ações como qualquer mudança de categoria.
     */
    public function reclassificar(int $categoriaId): void
    {
        $this->categoria_id = $categoriaId;
        $this->mantendoAprovacao = true;

        try {
            $this->save();
        } finally {
            $this->mantendoAprovacao = false;
        }
    }

    private function ajustarAprovacao(): void
    {
        $editada = $this->isDirty(self::CAMPOS_DA_DESPESA);
        $regras = RegrasDeAprovacao::atuais();

        if (! $regras->exige($this)) {
            // Uma aprovação dada continua registrada; o resto deixa de valer.
            if ($this->aprovacao === SituacaoAprovacao::Pendente
                || ($this->aprovacao === SituacaoAprovacao::Recusada && $editada)) {
                $this->limparAprovacao(null);
            }

            return;
        }

        $voltaParaAFila = match ($this->aprovacao) {
            null => true,
            SituacaoAprovacao::Aprovada => $this->isDirty(self::CAMPOS_QUE_PEDEM_NOVA_APROVACAO),
            SituacaoAprovacao::Recusada => $editada,
            SituacaoAprovacao::Pendente => false,
        };

        if ($voltaParaAFila) {
            $this->limparAprovacao(SituacaoAprovacao::Pendente);

            if ($regras->aprovaAutomaticamente($this)) {
                $this->marcarAprovadaPeloSistema();
            }
        }
    }

    private function limparAprovacao(?SituacaoAprovacao $situacao): void
    {
        $this->aprovacao = $situacao;
        $this->aprovacao_por = null;
        $this->aprovacao_em = null;
        $this->aprovacao_automatica = false;
        $this->aprovacao_pedida_em = $situacao === SituacaoAprovacao::Pendente ? now() : null;
        $this->aprovacao_escalada_em = null;
        $this->motivo_recusa = null;
    }

    private function marcarAprovadaPeloSistema(): void
    {
        $this->aprovacao = SituacaoAprovacao::Aprovada;
        $this->aprovacao_por = null;
        $this->aprovacao_em = now();
        $this->aprovacao_automatica = true;
    }

    /**
     * Aprova pelo sistema uma despesa que espera aprovação, se ela se encaixa na
     * aprovação automática (as regras mudaram e agora ela se encaixa).
     */
    public function aprovarAutomaticamenteSePuder(RegrasDeAprovacao $regras): bool
    {
        if ($this->aprovacao !== SituacaoAprovacao::Pendente || $this->situacao->encerrada()
            || ! $regras->aprovaAutomaticamente($this)) {
            return false;
        }

        $this->marcarAprovadaPeloSistema();
        $this->save();

        return true;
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
     * @return BelongsTo<PlanilhaImportada, $this>
     */
    public function planilhaImportada(): BelongsTo
    {
        return $this->belongsTo(PlanilhaImportada::class);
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
     * Quem aprovou ou recusou.
     *
     * @return BelongsTo<User, $this>
     */
    public function responsavelAprovacao(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprovacao_por');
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

    /**
     * Em aberto e esperando aprovação.
     *
     * @param  Builder<self>  $query
     */
    public function scopeParaAprovar(Builder $query): void
    {
        $query->emAberto()->where('aprovacao', SituacaoAprovacao::Pendente);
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

            if ($despesa->aprovacao?->impedePagamento()) {
                throw new OperacaoInvalida($despesa->aprovacao === SituacaoAprovacao::Recusada
                    ? 'Esta despesa foi recusada e não pode ser paga. Corrija e salve (ela volta para aprovação) ou cancele.'
                    : 'Esta despesa precisa ser aprovada antes do pagamento.');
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

    /**
     * Pode decidir sobre esta despesa (aprovar ou recusar)? Quem a lançou, não.
     */
    public function podeSerDecididaPor(?User $usuario): bool
    {
        return $usuario !== null
            && $this->aprovacao === SituacaoAprovacao::Pendente
            && ! $this->situacao->encerrada()
            && $this->criado_por !== $usuario->getKey();
    }

    public function aprovar(): void
    {
        $this->decidir(SituacaoAprovacao::Aprovada);
    }

    public function recusar(string $motivo): void
    {
        if (blank($motivo)) {
            throw new OperacaoInvalida('Informe o motivo da recusa.');
        }

        $this->decidir(SituacaoAprovacao::Recusada, $motivo);
    }

    private function decidir(SituacaoAprovacao $decisao, ?string $motivo = null): void
    {
        DB::transaction(function () use ($decisao, $motivo) {
            $despesa = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if ($despesa->aprovacao !== SituacaoAprovacao::Pendente || $despesa->situacao->encerrada()) {
                throw new OperacaoInvalida('Esta despesa não está aguardando aprovação.');
            }

            if ($despesa->criado_por !== null && $despesa->criado_por === auth()->id()) {
                throw new OperacaoInvalida('Quem lançou a despesa não pode aprová-la nem recusá-la.');
            }

            $despesa->aprovacao = $decisao;
            $despesa->aprovacao_por = auth()->id();
            $despesa->aprovacao_em = now();
            $despesa->aprovacao_automatica = false;
            $despesa->motivo_recusa = $motivo;
            $despesa->save();

            $this->setRawAttributes($despesa->getAttributes(), true);
        });
    }

    /**
     * Tira da fila uma despesa que deixou de precisar de aprovação (regras mudaram).
     */
    public function dispensarAprovacao(): void
    {
        if ($this->aprovacao !== SituacaoAprovacao::Pendente) {
            return;
        }

        $this->limparAprovacao(null);
        $this->save();
    }

    /**
     * Leva o vencimento para outro mês, no mesmo dia (ou no último dia, se o mês
     * for mais curto). A competência não muda: é o mês a que a conta se refere,
     * e é por ela que a recorrência sabe que a conta do mês já foi lançada.
     */
    public function moverParaOMes(CarbonInterface $mes): void
    {
        if ($this->situacao === SituacaoDespesa::Paga) {
            throw new OperacaoInvalida('Despesa paga não muda de mês. Estorne o pagamento antes.');
        }

        if ($this->situacao === SituacaoDespesa::Cancelada) {
            throw new OperacaoInvalida('Despesa cancelada não muda de mês.');
        }

        $destino = CarbonImmutable::parse($mes)->startOfMonth();
        $this->vencimento = $destino->day(min($this->vencimento->day, $destino->daysInMonth));
        $this->save();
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
