<?php

namespace App\Models;

use App\Categorias\Arvore;
use App\Exceptions\OperacaoInvalida;
use App\Models\Concerns\RegistraAtividade;
use App\Planilhas\Campo;
use Database\Factories\CategoriaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Categorias em árvore: uma categoria pode ficar dentro de outra, em quantos níveis
 * for preciso ("Setor de Tecnologia › Software › Nuvem"). As despesas podem usar
 * qualquer nível. Cálculos com muitas categorias usam App\Categorias\Arvore.
 */
class Categoria extends Model
{
    /** @use HasFactory<CategoriaFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'categorias';

    protected $fillable = ['categoria_pai_id', 'nome', 'ativo'];

    /** @var list<string> */
    protected array $camposAuditados = ['categoria_pai_id', 'nome', 'ativo'];

    protected $attributes = ['ativo' => true];

    protected static function booted(): void
    {
        static::saving(function (self $categoria): void {
            if ($categoria->categoria_pai_id !== null && ! $categoria->podeFicarDentroDe((int) $categoria->categoria_pai_id)) {
                throw new OperacaoInvalida('Uma categoria não pode ficar dentro dela mesma nem de uma subcategoria dela.');
            }
        });
    }

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAtivas(Builder $query): void
    {
        $query->where('ativo', true);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function pai(): BelongsTo
    {
        return $this->belongsTo(self::class, 'categoria_pai_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function subcategorias(): HasMany
    {
        return $this->hasMany(self::class, 'categoria_pai_id');
    }

    /**
     * @return HasMany<Despesa, $this>
     */
    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }

    /**
     * @return HasMany<Recorrencia, $this>
     */
    public function recorrencias(): HasMany
    {
        return $this->hasMany(Recorrencia::class);
    }

    /**
     * Tem despesas (de qualquer situação) ou recorrências? Então só sai com um destino para elas.
     */
    public function estaEmUso(): bool
    {
        return $this->despesas()->exists() || $this->recorrencias()->exists();
    }

    /**
     * Exclui a categoria. As despesas (pagas e canceladas também) e as recorrências
     * dela passam para $destino, sem mexer na aprovação; as subcategorias sobem um
     * nível e ficam onde ela estava. Tudo fica na trilha de ações.
     *
     * @throws OperacaoInvalida
     */
    public function excluir(?self $destino = null): void
    {
        DB::transaction(function () use ($destino): void {
            $emUso = $this->estaEmUso();

            if ($emUso && $destino === null) {
                throw new OperacaoInvalida('Escolha para qual categoria vão as despesas e recorrências desta.');
            }

            if ($emUso && $destino->is($this)) {
                throw new OperacaoInvalida('O destino não pode ser a própria categoria que vai ser excluída.');
            }

            if ($emUso && ! $destino->ativo) {
                throw new OperacaoInvalida("A categoria \"{$destino->nome}\" está inativa. Escolha uma ativa.");
            }

            if ($emUso) {
                $this->despesas()->lazyById()->each(fn (Despesa $despesa) => $despesa->reclassificar($destino->getKey()));
                $this->recorrencias()->lazyById()->each(fn (Recorrencia $recorrencia) => $recorrencia->update(['categoria_id' => $destino->getKey()]));
            }

            $this->subcategorias()->get()->each(fn (self $filha) => $filha->update(['categoria_pai_id' => $this->categoria_pai_id]));

            $this->delete();
        });
    }

    /**
     * O que acontece se excluir, em frases para a pessoa confirmar (tela nova e antiga).
     */
    public function consequenciasDaExclusao(): string
    {
        $despesas = $this->despesas()->count();
        $recorrencias = $this->recorrencias()->count();
        $filhas = $this->subcategorias()->count();
        $frases = [];

        $uso = array_filter([
            $despesas > 0 ? ($despesas === 1 ? '1 despesa' : "{$despesas} despesas") : null,
            $recorrencias > 0 ? ($recorrencias === 1 ? '1 recorrência' : "{$recorrencias} recorrências") : null,
        ]);
        $frases[] = $uso === []
            ? 'Ela não tem despesas nem recorrências.'
            : 'Ela tem '.implode(' e ', $uso).', que passam para a categoria escolhida abaixo (as pagas também; a aprovação não muda).';

        if ($filhas > 0) {
            $um = $filhas === 1;
            $frases[] = ($um ? 'A subcategoria dela ' : "As {$filhas} subcategorias dela ").($this->categoria_pai_id === null
                ? ($um ? 'vira categoria principal.' : 'viram categorias principais.')
                : ($um ? 'passa' : 'passam').' para dentro de "'.Arvore::carregar()->nomeCompleto($this->categoria_pai_id).'".');
        }

        $frases[] = 'Não dá para desfazer; a exclusão fica na trilha de ações. Para só tirar da lista, desative.';

        return implode(' ', $frases);
    }

    /**
     * Já existe outra com o mesmo nome (sem diferenciar acento e maiúscula) no mesmo lugar?
     * Duas iguais só confundem, e a importação de planilha não saberia qual usar.
     */
    public static function nomeRepetido(string $nome, ?int $idPai, ?self $categoria = null): bool
    {
        return static::query()
            ->where('categoria_pai_id', $idPai)
            ->when($categoria?->exists, fn (Builder $query) => $query->whereKeyNot($categoria->getKey()))
            ->pluck('nome')
            ->contains(fn (string $outro): bool => Campo::normalizar($outro) === Campo::normalizar($nome));
    }

    /**
     * O caminho inteiro, "Setor › Software › Nuvem", para listas e detalhes. Carregue
     * 'pai.pai' junto nas tabelas; níveis além disso são buscados aqui.
     */
    public function nomeCompleto(): string
    {
        $nomes = [$this->nome];
        $vistas = [$this->getKey()];

        for ($atual = $this; $atual->categoria_pai_id !== null; $atual = $atual->pai) {
            $atual->loadMissing('pai');

            if ($atual->pai === null || in_array($atual->pai->getKey(), $vistas, true)) {
                break;
            }

            array_unshift($nomes, $atual->pai->nome);
            $vistas[] = $atual->pai->getKey();
        }

        return implode(' › ', $nomes);
    }

    /**
     * Pode ser posta dentro de $idPai? Não pode dentro dela mesma nem de nenhuma
     * que esteja dentro dela (isso faria um laço).
     */
    public function podeFicarDentroDe(int $idPai): bool
    {
        return ! $this->exists || ! in_array($idPai, Arvore::carregar()->comDescendentes($this->getKey()), true);
    }

    /**
     * Categorias ativas para seleção, no formato [id => "Pai › Filha"], em ordem de árvore.
     * $incluir mantém na lista a categoria já escolhida, mesmo que tenha sido desativada.
     *
     * @return array<int, string>
     */
    public static function opcoesParaSelecao(?int $incluir = null): array
    {
        $ids = static::query()
            ->where(fn (Builder $query) => $query->where('ativo', true)->orWhere('id', $incluir))
            ->pluck('id')
            ->all();
        $arvore = Arvore::carregar();

        return collect($arvore->emOrdem($ids))
            ->mapWithKeys(fn (int $id): array => [$id => $arvore->nomeCompleto($id)])
            ->all();
    }
}
