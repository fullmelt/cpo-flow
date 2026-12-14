<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * O cadastro escolhido existe e está ativo. O que já estava gravado no registro
 * ($atual) continua valendo mesmo desativado, para a edição não obrigar a trocar.
 */
class CadastroAtivo implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        private string $model,
        private ?int $atual = null,
        private string $mensagem = 'Cadastro não encontrado ou desativado.',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $existe = $this->model::query()
            ->whereKey($value)
            ->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $this->atual))
            ->exists();

        if (! $existe) {
            $fail($this->mensagem);
        }
    }
}
