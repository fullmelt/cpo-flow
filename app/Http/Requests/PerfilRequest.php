<?php

namespace App\Http\Requests;

use App\Models\Perfil;
use App\Support\Perfis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulário de perfil na tela nova (JSON). O nome dos perfis prontos não muda
 * (o deploy os procura pelo nome); o controller ignora o que vier nele.
 */
class PerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        $perfil = $this->perfil();

        return $perfil === null
            ? $this->user()->can('create', Perfil::class)
            : $this->user()->can('update', $perfil);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nome'))) {
            $this->merge(['nome' => trim($this->input('nome'))]);
        }

        if (is_string($this->input('descricao'))) {
            $this->merge(['descricao' => trim($this->input('descricao'))]);
        }
    }

    public function rules(): array
    {
        $perfil = $this->perfil();

        return [
            'nome' => [$perfil?->ehPadrao() ? 'nullable' : 'required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($perfil?->id)],
            'descricao' => ['nullable', 'string', 'max:255'],
            'permissoes' => ['present', 'array'],
            'permissoes.*' => ['string', Rule::in(array_keys(Perfis::PERMISSOES))],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome.',
            'nome.unique' => 'Já existe um perfil com este nome.',
            'permissoes.*.in' => 'Permissão desconhecida.',
        ];
    }

    /**
     * @return list<string>
     */
    public function permissoes(): array
    {
        return array_values(array_unique(array_map('strval', $this->validated('permissoes', []))));
    }

    public function perfil(): ?Perfil
    {
        $perfil = $this->route('perfil');

        return $perfil instanceof Perfil ? $perfil : null;
    }
}
