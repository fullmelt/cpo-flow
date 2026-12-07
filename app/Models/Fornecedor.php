<?php

namespace App\Models;

use App\Models\Concerns\RegistraAtividade;
use Database\Factories\FornecedorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fornecedor extends Model
{
    /** @use HasFactory<FornecedorFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'fornecedores';

    protected $fillable = ['nome', 'documento', 'email', 'telefone', 'observacoes', 'ativo'];

    /** @var list<string> */
    protected array $camposAuditados = ['nome', 'documento', 'email', 'telefone', 'observacoes', 'ativo'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    /**
     * @return HasMany<Despesa, $this>
     */
    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }
}
