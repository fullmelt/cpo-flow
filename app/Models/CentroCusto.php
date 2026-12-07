<?php

namespace App\Models;

use App\Models\Concerns\RegistraAtividade;
use Database\Factories\CentroCustoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CentroCusto extends Model
{
    /** @use HasFactory<CentroCustoFactory> */
    use HasFactory;

    use RegistraAtividade;

    protected $table = 'centros_custo';

    protected $fillable = ['codigo', 'nome', 'ativo'];

    /** @var list<string> */
    protected array $camposAuditados = ['codigo', 'nome', 'ativo'];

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

    public function rotulo(): string
    {
        return $this->codigo ? "{$this->codigo} · {$this->nome}" : $this->nome;
    }
}
