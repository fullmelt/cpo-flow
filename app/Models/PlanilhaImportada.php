<?php

namespace App\Models;

use App\Exceptions\AuditoriaImutavel;
use App\Models\Concerns\RegistraAtividade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Uma planilha de despesas importada: o arquivo enviado, o que foi criado e as
 * linhas que ficaram de fora, com o motivo. Só inclusão, como as trilhas de auditoria.
 *
 * @property array<string, int>|null $cadastros_criados ex.: ['fornecedores' => 3, 'categorias' => 1]
 * @property list<array{linha: int, motivo: string}>|null $ignoradas
 * @property Carbon $created_at
 */
class PlanilhaImportada extends Model
{
    use RegistraAtividade;

    public const UPDATED_AT = null;

    protected $table = 'planilhas_importadas';

    protected $fillable = [
        'nome_arquivo',
        'arquivo',
        'linhas',
        'despesas_criadas',
        'despesas_pagas',
        'linhas_ignoradas',
        'cadastros_criados',
        'ignoradas',
        'importado_por',
    ];

    /** @var list<string> */
    protected array $camposAuditados = [
        'nome_arquivo',
        'linhas',
        'despesas_criadas',
        'despesas_pagas',
        'linhas_ignoradas',
        'cadastros_criados',
    ];

    protected function casts(): array
    {
        return [
            'linhas' => 'integer',
            'despesas_criadas' => 'integer',
            'despesas_pagas' => 'integer',
            'linhas_ignoradas' => 'integer',
            'cadastros_criados' => 'array',
            'ignoradas' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $planilha) {
            $planilha->importado_por ??= auth()->id();
        });

        static::updating(fn () => throw new AuditoriaImutavel);
        static::deleting(fn () => throw new AuditoriaImutavel);
    }

    /**
     * @return HasMany<Despesa, $this>
     */
    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function importador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'importado_por');
    }

    /**
     * "3 fornecedores, 1 categoria", para a tela.
     */
    public function resumoDosCadastros(): string
    {
        return self::descreverCadastros($this->cadastros_criados);
    }

    /**
     * @param  array<string, int>|null  $cadastros
     */
    public static function descreverCadastros(?array $cadastros): string
    {
        $nomes = [
            'fornecedores' => ['fornecedor', 'fornecedores'],
            'categorias' => ['categoria', 'categorias'],
            'centros_custo' => ['centro de custo', 'centros de custo'],
            'contas' => ['conta de pagamento', 'contas de pagamento'],
        ];

        $partes = [];

        foreach ($nomes as $chave => [$singular, $plural]) {
            $quantos = (int) ($cadastros[$chave] ?? 0);

            if ($quantos > 0) {
                $partes[] = $quantos.' '.($quantos === 1 ? $singular : $plural);
            }
        }

        return $partes === [] ? 'nenhum' : implode(', ', $partes);
    }

    /**
     * Rótulo para filtros e listas: "despesas.xlsx (08/12/2026 14:30)".
     */
    public function rotulo(): string
    {
        return $this->nome_arquivo.' ('.$this->created_at?->format('d/m/Y H:i').')';
    }
}
