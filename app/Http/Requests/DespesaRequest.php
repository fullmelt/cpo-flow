<?php

namespace App\Http\Requests;

use App\Models\CentroCusto;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Support\Arquivos;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulário da despesa na tela do mês. O navegador manda FormData (por causa
 * dos anexos) com nomes em camelCase e valor em centavos; dados() devolve as
 * colunas da tabela. Fornecedor e centro de custo inativos só valem se já eram
 * os da despesa (mesma regra das telas antigas).
 */
class DespesaRequest extends FormRequest
{
    private const VALOR_MAXIMO = 99_999_999_999;

    public function authorize(): bool
    {
        $despesa = $this->despesa();

        return $despesa === null
            ? $this->user()->can('create', Despesa::class)
            : $this->user()->can('update', $despesa);
    }

    public function rules(): array
    {
        $despesa = $this->despesa();

        return [
            'descricao' => ['required', 'string', 'max:255'],
            'fornecedorId' => ['nullable', 'integer', $this->cadastroAtivo(Fornecedor::class, $despesa?->fornecedor_id)],
            'categoriaId' => ['required', 'integer', Rule::exists('categorias', 'id')->where(
                fn ($query) => $query->where('ativo', true)->orWhere('id', $despesa?->categoria_id),
            )],
            'centroCustoId' => ['nullable', 'integer', $this->cadastroAtivo(CentroCusto::class, $despesa?->centro_custo_id)],
            'numeroDocumento' => ['nullable', 'string', 'max:60'],
            'valor' => ['nullable', 'integer', 'min:1', 'max:'.self::VALOR_MAXIMO],
            'vencimento' => ['required', 'date_format:Y-m-d'],
            'competencia' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'observacoes' => ['nullable', 'string', 'max:5000'],
            'anexosMantidos' => ['array'],
            'anexosMantidos.*' => ['integer', 'min:0'],
            'anexos' => ['array', 'max:20'],
            'anexos.*' => ['file', 'mimetypes:'.implode(',', Arquivos::TIPOS_ACEITOS), 'max:'.Arquivos::TAMANHO_MAXIMO],
        ];
    }

    public function messages(): array
    {
        return [
            'descricao.required' => 'Informe a descrição da despesa.',
            'categoriaId.required' => 'Escolha a categoria.',
            'categoriaId.exists' => 'Categoria não encontrada ou desativada.',
            'valor.min' => 'O valor precisa ser maior que zero.',
            'valor.max' => 'Valor alto demais.',
            'vencimento.*' => 'Informe o vencimento.',
            'competencia.regex' => 'Competência inválida.',
            'anexos.*.mimetypes' => 'Anexo em formato não aceito. Use PDF, imagem, XML ou planilha.',
            'anexos.*.max' => 'Cada anexo pode ter até 10 MB.',
        ];
    }

    /**
     * Colunas da despesa. Os anexos de antes que a pessoa tirou saem da lista;
     * os novos são gravados no disco privado, como nas telas antigas.
     *
     * @return array<string, mixed>
     */
    public function dados(): array
    {
        $v = $this->validated();
        $despesa = $this->despesa();

        $anexos = [];
        $nomes = [];

        foreach (array_values($despesa?->anexos ?? []) as $indice => $caminho) {
            if (in_array($indice, array_map('intval', $v['anexosMantidos'] ?? []), true)) {
                $anexos[] = $caminho;
                $nomes[$caminho] = $despesa->nomes_anexos[$caminho] ?? basename($caminho);
            }
        }

        foreach ($this->file('anexos', []) as $arquivo) {
            $caminho = $arquivo->store(Arquivos::DIRETORIO_ANEXOS, config('filament.default_filesystem_disk'));
            $anexos[] = $caminho;
            $nomes[$caminho] = $arquivo->getClientOriginalName();
        }

        return [
            'descricao' => trim($v['descricao']),
            'fornecedor_id' => isset($v['fornecedorId']) ? (int) $v['fornecedorId'] : null,
            'categoria_id' => (int) $v['categoriaId'],
            'centro_custo_id' => isset($v['centroCustoId']) ? (int) $v['centroCustoId'] : null,
            'numero_documento' => filled($v['numeroDocumento'] ?? null) ? trim($v['numeroDocumento']) : null,
            'valor_centavos' => isset($v['valor']) ? (int) $v['valor'] : null,
            'vencimento' => $v['vencimento'],
            // Em branco, o model usa o mês do vencimento.
            'competencia' => filled($v['competencia'] ?? null) ? $v['competencia'].'-01' : null,
            'observacoes' => filled($v['observacoes'] ?? null) ? trim($v['observacoes']) : null,
            'anexos' => $anexos,
            'nomes_anexos' => $nomes,
        ];
    }

    private function despesa(): ?Despesa
    {
        $despesa = $this->route('despesa');

        return $despesa instanceof Despesa ? $despesa : null;
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function cadastroAtivo(string $model, ?int $atual): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falha) use ($model, $atual): void {
            $existe = $model::query()
                ->whereKey($valor)
                ->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $atual))
                ->exists();

            if (! $existe) {
                $falha('Cadastro não encontrado ou desativado.');
            }
        };
    }
}
