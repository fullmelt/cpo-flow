<?php

namespace App\Models;

use App\Enums\SituacaoDespesa;
use App\Enums\SituacaoFatura;
use App\Exceptions\OperacaoInvalida;
use App\Faturas\LeituraDeFatura;
use App\Jobs\LerFatura;
use App\Models\Concerns\RegistraAtividade;
use App\Support\Arquivos;
use App\Support\Dinheiro;
use App\Support\Documento;
use Carbon\CarbonInterface;
use Database\Factories\FaturaRecebidaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Uma fatura em PDF que chegou de fora (hoje, da pasta do Google Drive).
 *
 * Depois de lida, o sistema tenta achar a despesa "aguardando valor" do mesmo
 * fornecedor e do mesmo mês. Achando exatamente uma, lança o valor sozinho;
 * em qualquer dúvida, a fatura fica "para conferir" e uma pessoa decide.
 *
 * @property SituacaoFatura $situacao
 * @property ?int $valor_centavos
 * @property ?Carbon $vencimento
 * @property ?Carbon $competencia
 */
class FaturaRecebida extends Model
{
    /** @use HasFactory<FaturaRecebidaFactory> */
    use HasFactory;

    use RegistraAtividade;

    public const ORIGEM_DRIVE = 'google_drive';

    /** Na leitura em andamento, o emissor acabou de virar fornecedor (muda o aviso da conferência). */
    private bool $fornecedorCadastradoAgora = false;

    protected $table = 'faturas_recebidas';

    protected $fillable = ['origem', 'arquivo_id', 'nome_arquivo', 'caminho', 'hash', 'tamanho', 'situacao', 'motivo'];

    /** @var list<string> */
    protected array $camposAuditados = ['situacao', 'motivo', 'despesa_id', 'valor_centavos', 'vencimento'];

    protected $attributes = ['situacao' => 'recebida'];

    protected function casts(): array
    {
        return [
            'situacao' => SituacaoFatura::class,
            'valor_centavos' => 'integer',
            'tamanho' => 'integer',
            'vencimento' => 'date',
            'competencia' => 'date',
            'lida_em' => 'datetime',
            'resolvida_em' => 'datetime',
        ];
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
     * @return BelongsTo<Despesa, $this>
     */
    public function despesa(): BelongsTo
    {
        return $this->belongsTo(Despesa::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolvida_por');
    }

    // Escopos

    /**
     * Esperando alguém: para conferir ou com falha na leitura.
     *
     * @param  Builder<self>  $query
     */
    public function scopePendentes(Builder $query): void
    {
        $query->whereIn('situacao', [SituacaoFatura::ParaConferir, SituacaoFatura::Falha]);
    }

    // Regras

    /**
     * Grava o que foi lido e decide o destino da fatura.
     */
    public function registrarLeitura(LeituraDeFatura $leitura): void
    {
        $this->forceFill([
            'fornecedor_nome' => $leitura->fornecedorNome,
            'fornecedor_documento' => $leitura->fornecedorDocumento,
            'valor_centavos' => $leitura->valorCentavos,
            'vencimento' => $leitura->vencimento,
            'competencia' => $leitura->competencia,
            'numero_documento' => $leitura->numeroDocumento,
            'linha_digitavel' => $leitura->linhaDigitavel ? mb_substr($leitura->linhaDigitavel, 0, 60) : null,
            'observacao' => $leitura->observacao,
            'lida_em' => now(),
        ]);

        $this->fornecedor_id = ($this->encontrarFornecedor($leitura->fornecedorDocumento) ?? $this->cadastrarFornecedor($leitura))?->id;

        $this->conciliar($leitura->ehCobranca);
    }

    /**
     * Lança sozinho quando há exatamente uma despesa esperada; senão, manda para conferência.
     */
    private function conciliar(bool $ehCobranca): void
    {
        $duvida = match (true) {
            ! $ehCobranca => 'O documento não parece uma fatura ou boleto a pagar.',
            $this->valor_centavos === null || $this->valor_centavos <= 0 => 'Não foi possível ler o valor a pagar.',
            $this->fornecedor_documento === null => 'Não foi possível ler o CNPJ de quem emitiu a cobrança.',
            $this->fornecedor_id === null => 'Nenhum fornecedor cadastrado com o CNPJ '.$this->fornecedor_documento.($this->fornecedor_nome ? " ({$this->fornecedor_nome})" : '').'.',
            $this->competencia === null && $this->vencimento === null => 'Não foi possível ler o mês de referência nem o vencimento.',
            default => null,
        };

        if ($duvida !== null) {
            $this->mandarParaConferencia($duvida);

            return;
        }

        $esperadas = Despesa::query()
            ->where('fornecedor_id', $this->fornecedor_id)
            ->where('situacao', SituacaoDespesa::AguardandoValor);

        // Primeiro pelo mês de referência; sem ele (ou sem par), pelo mês do vencimento.
        $candidatas = $this->competencia
            ? (clone $esperadas)->whereDate('competencia', $this->competencia->toDateString())->get()
            : collect();

        if ($candidatas->isEmpty() && $this->vencimento) {
            $candidatas = (clone $esperadas)
                ->whereBetween('vencimento', [$this->vencimento->copy()->startOfMonth()->toDateString(), $this->vencimento->copy()->endOfMonth()->toDateString()])
                ->get();
        }

        $mes = ($this->competencia ?? $this->vencimento)->format('m/Y');
        $fornecedor = $this->fornecedor?->nome ?? $this->fornecedor_nome;

        if ($candidatas->count() !== 1) {
            $this->mandarParaConferencia(match (true) {
                $this->fornecedorCadastradoAgora => "Fornecedor novo: {$fornecedor} foi cadastrado agora, com os dados desta fatura. Crie a despesa ou lance em uma que já existe.",
                $candidatas->isEmpty() => "Nenhuma despesa aguardando valor de {$fornecedor} para {$mes}.",
                default => "Há {$candidatas->count()} despesas aguardando valor de {$fornecedor} para {$mes}; escolha qual é a desta fatura.",
            });

            return;
        }

        try {
            $this->lancarEm($candidatas->first());
        } catch (OperacaoInvalida $erro) {
            $this->mandarParaConferencia($erro->getMessage());
        }
    }

    /**
     * Preenche a despesa com o valor da fatura e anexa o PDF.
     *
     * @param  ?int  $valorCentavos  Valor corrigido por quem conferiu; sem ele, vale o que foi lido.
     * @param  ?int  $por  Quem conferiu; nulo quando o sistema lança sozinho.
     */
    public function lancarEm(Despesa $despesa, ?int $valorCentavos = null, ?CarbonInterface $vencimento = null, ?int $por = null): void
    {
        $this->exigirEmAberto();

        $valor = $valorCentavos ?? $this->valor_centavos;

        if ($valor === null || $valor <= 0) {
            throw new OperacaoInvalida('Informe o valor da fatura.');
        }

        DB::transaction(function () use ($despesa, $valor, $vencimento, $por) {
            $despesa = Despesa::query()->lockForUpdate()->findOrFail($despesa->getKey());

            if ($despesa->situacao->encerrada()) {
                throw new OperacaoInvalida('A despesa "'.$despesa->descricao.'" já está '.mb_strtolower($despesa->situacao->rotulo()).' e não pode receber esta fatura.');
            }

            $despesa->valor_centavos = $valor;
            $despesa->vencimento = $vencimento ?? $this->vencimento ?? $despesa->vencimento;
            $despesa->numero_documento = $despesa->numero_documento ?: $this->numero_documento;
            $this->anexarEm($despesa);
            $despesa->save();

            $this->concluir(SituacaoFatura::Lancada, null, $por, [
                'despesa_id' => $despesa->id,
                'valor_centavos' => $valor,
                'vencimento' => $despesa->vencimento,
            ]);
        });
    }

    /**
     * Cria uma despesa nova a partir da fatura (quando não havia uma esperada).
     *
     * @param  array{descricao: string, categoria_id: int, valor_centavos: int, vencimento: mixed, fornecedor_id?: ?int, centro_custo_id?: ?int, competencia?: mixed}  $dados
     */
    public function criarDespesa(array $dados, ?int $por = null): Despesa
    {
        $this->exigirEmAberto();

        if (($dados['valor_centavos'] ?? 0) <= 0) {
            throw new OperacaoInvalida('Informe o valor da fatura.');
        }

        return DB::transaction(function () use ($dados, $por) {
            $despesa = new Despesa([
                'descricao' => $dados['descricao'],
                'fornecedor_id' => $dados['fornecedor_id'] ?? $this->fornecedor_id,
                'categoria_id' => $dados['categoria_id'],
                'centro_custo_id' => $dados['centro_custo_id'] ?? null,
                'valor_centavos' => $dados['valor_centavos'],
                'vencimento' => $dados['vencimento'],
                'competencia' => $dados['competencia'] ?? $this->competencia ?? $dados['vencimento'],
                'numero_documento' => $this->numero_documento,
            ]);
            $despesa->criado_por = $por;
            $this->anexarEm($despesa);
            $despesa->save();

            $this->concluir(SituacaoFatura::Lancada, null, $por, [
                'despesa_id' => $despesa->id,
                'valor_centavos' => $despesa->valor_centavos,
                'vencimento' => $despesa->vencimento,
            ]);

            return $despesa;
        });
    }

    public function descartar(string $motivo, ?int $por = null): void
    {
        $this->exigirEmAberto();
        $this->concluir(SituacaoFatura::Descartada, $motivo, $por);
    }

    /**
     * Manda ler de novo (depois de uma falha ou de corrigir o cadastro do fornecedor).
     */
    public function lerDeNovo(): void
    {
        $this->exigirEmAberto();

        if ($this->caminho === null) {
            throw new OperacaoInvalida('O arquivo desta fatura não foi guardado; coloque-o de novo na pasta.');
        }

        $this->forceFill(['situacao' => SituacaoFatura::Recebida, 'motivo' => null])->save();

        LerFatura::dispatch($this);
    }

    public function marcarFalha(string $motivo): void
    {
        $this->forceFill(['situacao' => SituacaoFatura::Falha, 'motivo' => $motivo])->save();
    }

    public function resumoDaLeitura(): string
    {
        return collect([
            $this->fornecedor_nome,
            $this->valor_centavos !== null ? Dinheiro::formatar($this->valor_centavos) : null,
            $this->vencimento ? 'vence '.$this->vencimento->format('d/m/Y') : null,
        ])->filter()->implode(' · ');
    }

    private function mandarParaConferencia(string $motivo): void
    {
        $this->forceFill(['situacao' => SituacaoFatura::ParaConferir, 'motivo' => $motivo])->save();
    }

    /**
     * @param  array<string, mixed>  $extras
     */
    private function concluir(SituacaoFatura $situacao, ?string $motivo, ?int $por, array $extras = []): void
    {
        $this->forceFill([
            'situacao' => $situacao,
            'motivo' => $motivo,
            'resolvida_por' => $por,
            'resolvida_em' => now(),
            ...$extras,
        ])->save();
    }

    private function exigirEmAberto(): void
    {
        if ($this->situacao === SituacaoFatura::Lancada) {
            throw new OperacaoInvalida('Esta fatura já foi lançada.');
        }

        if ($this->situacao === SituacaoFatura::Descartada) {
            throw new OperacaoInvalida('Esta fatura foi descartada.');
        }
    }

    /**
     * Copia o PDF para os anexos da despesa (cópia, para a despesa poder trocar ou remover o anexo sem afetar a fatura).
     */
    private function anexarEm(Despesa $despesa): void
    {
        if ($this->caminho === null || ! Arquivos::disco()->exists($this->caminho)) {
            return;
        }

        $copia = Arquivos::DIRETORIO_ANEXOS.'/'.Str::ulid().'.pdf';
        Arquivos::disco()->copy($this->caminho, $copia);

        $despesa->anexos = [...($despesa->anexos ?? []), $copia];
        $despesa->nomes_anexos = [...($despesa->nomes_anexos ?? []), $copia => $this->nome_arquivo];
    }

    /**
     * Fatura de quem ainda não está no cadastro: o emissor vira fornecedor, com o
     * nome e o CNPJ lidos, para ninguém precisar cadastrar à mão. Só com CNPJ ou
     * CPF de dígitos verificadores válidos, para um erro de leitura não virar cadastro.
     */
    private function cadastrarFornecedor(LeituraDeFatura $leitura): ?Fornecedor
    {
        $documento = $leitura->fornecedorDocumento;

        if (! $leitura->ehCobranca || blank($leitura->fornecedorNome) || ! Documento::valido($documento)) {
            return null;
        }

        // Duas faturas do mesmo emissor lidas ao mesmo tempo criariam dois cadastros.
        return Cache::lock('cadastrar-fornecedor-'.$documento, 30)->block(10, function () use ($leitura, $documento): Fornecedor {
            $fornecedor = $this->encontrarFornecedor($documento);

            if ($fornecedor !== null) {
                return $fornecedor;
            }

            $this->fornecedorCadastradoAgora = true;

            return Fornecedor::create([
                'nome' => mb_substr($leitura->fornecedorNome, 0, 255),
                'documento' => Documento::formatar($documento),
                'observacoes' => "Cadastrado automaticamente a partir da fatura \"{$this->nome_arquivo}\".",
            ]);
        });
    }

    /**
     * Pelo CNPJ ou CPF lido. Sem par exato, aceita a mesma empresa (mesma raiz
     * do CNPJ, os 8 primeiros dígitos) quando só um fornecedor tem essa raiz.
     */
    private function encontrarFornecedor(?string $documento): ?Fornecedor
    {
        if ($documento === null) {
            return null;
        }

        $cadastrados = Fornecedor::query()->whereNotNull('documento')->get(['id', 'nome', 'documento'])
            ->map(fn (Fornecedor $fornecedor): array => ['fornecedor' => $fornecedor, 'digitos' => preg_replace('/\D/', '', (string) $fornecedor->documento)]);

        $iguais = $cadastrados->where('digitos', $documento);

        if ($iguais->count() === 1) {
            return $iguais->first()['fornecedor'];
        }

        if ($iguais->isEmpty() && strlen($documento) === 14) {
            $mesmaRaiz = $cadastrados->filter(fn (array $item): bool => strlen($item['digitos']) === 14 && str_starts_with($item['digitos'], substr($documento, 0, 8)));

            if ($mesmaRaiz->count() === 1) {
                return $mesmaRaiz->first()['fornecedor'];
            }
        }

        return null;
    }
}
