<?php

namespace App\Models;

use App\Integracoes\Conectores;
use App\Integracoes\Integravel;
use App\Models\Concerns\RegistraAtividade;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração de uma integração (uma linha por conector). As credenciais são
 * criptografadas com a APP_KEY, nunca aparecem na tela depois de salvas e não
 * entram na trilha de ações; a configuração (valores, percentuais) entra.
 *
 * @property ?array<string, string> $credenciais
 * @property ?array<string, mixed> $configuracao
 */
class Integracao extends Model
{
    use RegistraAtividade;

    protected $table = 'integracoes';

    protected $fillable = ['chave', 'ativa', 'configuracao'];

    protected $hidden = ['credenciais'];

    /** @var list<string> */
    protected array $camposAuditados = ['ativa', 'configuracao'];

    protected $attributes = ['ativa' => false];

    protected function casts(): array
    {
        return [
            'ativa' => 'boolean',
            'credenciais' => 'encrypted:array',
            'configuracao' => 'array',
        ];
    }

    public static function para(string $chave): self
    {
        return static::firstOrCreate(['chave' => $chave], [
            'configuracao' => Conectores::pela($chave)->configuracaoPadrao(),
        ]);
    }

    public function conector(): Integravel
    {
        return Conectores::pela($this->chave);
    }

    public function credencial(string $nome): ?string
    {
        $valor = $this->credenciais[$nome] ?? null;

        return filled($valor) ? (string) $valor : null;
    }

    public function config(string $nome, mixed $padrao = null): mixed
    {
        return $this->configuracao[$nome] ?? $padrao;
    }

    /**
     * Troca só as credenciais preenchidas; campo em branco mantém o valor salvo.
     *
     * @param  array<string, ?string>  $novas
     */
    public function atualizarCredenciais(array $novas): void
    {
        $atuais = $this->credenciais ?? [];

        foreach ($novas as $nome => $valor) {
            if (filled($valor)) {
                $atuais[$nome] = $valor;
            }
        }

        $this->credenciais = $atuais;
    }

    public function estaConfigurada(): bool
    {
        foreach ($this->conector()->credenciaisObrigatorias() as $nome) {
            if ($this->credencial($nome) === null) {
                return false;
            }
        }

        return true;
    }
}
