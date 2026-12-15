<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Formulário de usuário na tela nova (JSON). A senha é obrigatória só ao
 * criar; ao editar, em branco mantém a atual. O e-mail é gravado em minúsculas.
 */
class UsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->usuario();

        return $usuario === null
            ? $this->user()->can('create', User::class)
            : $this->user()->can('update', $usuario);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('nome'))) {
            $this->merge(['nome' => trim($this->input('nome'))]);
        }
    }

    public function rules(): array
    {
        $usuario = $this->usuario();

        return [
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario?->id)],
            'senha' => [$usuario === null ? 'required' : 'nullable', 'string', Password::default()],
            'perfil' => ['required', 'string', Rule::exists('roles', 'name')],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Já existe um usuário com este e-mail.',
            'senha.required' => 'Informe a senha inicial.',
            'perfil.required' => 'Escolha o perfil.',
            'perfil.exists' => 'Perfil não encontrado.',
        ];
    }

    public function attributes(): array
    {
        return ['senha' => 'senha'];
    }

    public function usuario(): ?User
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User ? $usuario : null;
    }
}
