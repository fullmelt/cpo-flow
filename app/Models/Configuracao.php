<?php

namespace App\Models;

use App\Models\Concerns\RegistraAtividade;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração geral do sistema, guardada por chave (ex.: "aprovacao").
 * Cada mudança vai para a trilha de ações.
 *
 * @property string $chave
 * @property ?array<string, mixed> $valor
 */
class Configuracao extends Model
{
    use RegistraAtividade;

    protected $table = 'configuracoes';

    protected $fillable = ['chave', 'valor'];

    /** @var list<string> */
    protected array $camposAuditados = ['chave', 'valor'];

    protected function casts(): array
    {
        return [
            'valor' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function ler(string $chave): array
    {
        return static::query()->where('chave', $chave)->value('valor') ?? [];
    }

    /**
     * @param  array<string, mixed>  $valor
     */
    public static function gravar(string $chave, array $valor): void
    {
        $configuracao = static::query()->firstOrNew(['chave' => $chave]);
        $configuracao->valor = $valor;
        $configuracao->save();
    }
}
