<?php

namespace App\Http\Requests;

use App\Cadastros\TipoDeCadastro;
use App\Enums\TipoContaPagamento;
use App\Models\Categoria;
use App\Models\CentroCusto;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar e editar fornecedor, categoria, centro de custo e conta de pagamento
 * pelas telas novas (a tela de cadastros e o "+" dos formulários). Os nomes vêm
 * em camelCase; dados() devolve só as colunas que vieram, para o "+" (que manda
 * poucos campos) e a edição completa usarem o mesmo caminho.
 */
class CadastroRequest extends FormRequest
{
    public function tipo(): TipoDeCadastro
    {
        return TipoDeCadastro::daUrl((string) $this->route('tipo'));
    }

    /**
     * O cadastro sendo editado; nulo ao criar.
     */
    public function cadastro(): ?Model
    {
        $id = $this->route('id');

        return $id === null ? null : $this->tipo()->model()::query()->findOrFail($id);
    }

    public function authorize(): bool
    {
        $cadastro = $this->cadastro();

        return $cadastro === null
            ? $this->user()->can('create', $this->tipo()->model())
            : $this->user()->can('update', $cadastro);
    }

    public function rules(): array
    {
        $cadastro = $this->cadastro();
        $nome = ['required', 'string', 'max:255'];
        $ativo = ['sometimes', 'boolean'];

        return match ($this->tipo()) {
            TipoDeCadastro::Fornecedores => [
                'nome' => $nome,
                'documento' => ['nullable', 'string', 'max:20'],
                'email' => ['nullable', 'email', 'max:255'],
                'telefone' => ['nullable', 'string', 'max:30'],
                'observacoes' => ['nullable', 'string', 'max:5000'],
                'ativo' => $ativo,
            ],
            TipoDeCadastro::Categorias => [
                'nome' => [...$nome, $this->nomeDeCategoriaUnico($cadastro)],
                'paiId' => ['nullable', 'integer', Rule::exists('categorias', 'id'), $this->semLaco($cadastro)],
                'ativo' => $ativo,
            ],
            TipoDeCadastro::CentrosDeCusto => [
                'codigo' => ['nullable', 'string', 'max:30', Rule::unique(CentroCusto::class, 'codigo')->ignore($cadastro?->getKey())],
                'nome' => $nome,
                'ativo' => $ativo,
            ],
            TipoDeCadastro::ContasDePagamento => [
                'nome' => $nome,
                'tipo' => ['required', Rule::enum(TipoContaPagamento::class)],
                'observacoes' => ['nullable', 'string', 'max:5000'],
                'ativo' => $ativo,
            ],
        };
    }

    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome.',
            'email.email' => 'E-mail inválido.',
            'codigo.unique' => 'Já existe um centro de custo com esse código.',
            'tipo.*' => 'Escolha o tipo.',
            'paiId.exists' => 'Categoria de cima não encontrada.',
        ];
    }

    /**
     * Colunas do model com o que veio no pedido (textos aparados, vazio vira nulo).
     *
     * @return array<string, mixed>
     */
    public function dados(): array
    {
        $colunas = [
            'nome' => 'nome',
            'documento' => 'documento',
            'email' => 'email',
            'telefone' => 'telefone',
            'observacoes' => 'observacoes',
            'codigo' => 'codigo',
            'tipo' => 'tipo',
            'paiId' => 'categoria_pai_id',
            'ativo' => 'ativo',
        ];
        $dados = [];

        foreach ($this->validated() as $campo => $valor) {
            if (is_string($valor)) {
                $valor = trim($valor) === '' ? null : trim($valor);
            }

            $dados[$colunas[$campo]] = match ($campo) {
                'ativo' => (bool) $valor,
                'paiId' => $valor === null ? null : (int) $valor,
                default => $valor,
            };
        }

        return $dados;
    }

    private function nomeDeCategoriaUnico(?Model $categoria): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falha) use ($categoria): void {
            // Sem paiId na edição, a categoria fica onde está (dados() só muda o pai que veio).
            $pai = $this->has('paiId') || ! $categoria instanceof Categoria
                ? $this->input('paiId')
                : $categoria->categoria_pai_id;

            if (is_string($valor) && Categoria::nomeRepetido(trim($valor), filled($pai) ? (int) $pai : null, $categoria instanceof Categoria ? $categoria : null)) {
                $falha('Já existe uma categoria "'.trim($valor).'" nesse lugar. Edite a que existe ou use outro nome.');
            }
        };
    }

    private function semLaco(?Model $categoria): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falha) use ($categoria): void {
            if ($categoria instanceof Categoria && filled($valor) && ! $categoria->podeFicarDentroDe((int) $valor)) {
                $falha('Uma categoria não pode ficar dentro dela mesma nem de uma subcategoria dela.');
            }
        };
    }
}
