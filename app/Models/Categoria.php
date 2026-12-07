<?php

namespace App\Models;

use App\Models\Concerns\RegistraAtividade;
use Database\Factories\CategoriaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dois níveis: categoria (sem pai) e subcategoria (com pai). As despesas podem
 * usar qualquer um dos dois.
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
     * "Pai › Filha", para listas e seleção.
     */
    public function nomeCompleto(): string
    {
        return $this->pai ? $this->pai->nome.' › '.$this->nome : $this->nome;
    }

    /**
     * Categorias ativas para seleção, no formato [id => "Pai › Filha"], em ordem alfabética.
     * $incluir mantém na lista a categoria já escolhida, mesmo que tenha sido desativada.
     *
     * @return array<int, string>
     */
    public static function opcoesParaSelecao(?int $incluir = null): array
    {
        return static::query()
            ->where(fn (Builder $query) => $query->where('ativo', true)->orWhere('id', $incluir))
            ->with('pai')
            ->get()
            ->mapWithKeys(fn (self $categoria) => [$categoria->id => $categoria->nomeCompleto()])
            ->sort()
            ->all();
    }
}
