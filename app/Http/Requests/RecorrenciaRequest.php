<?php

namespace App\Http\Requests;

use App\Enums\TipoValorRecorrencia;
use App\Integracoes\Conectores;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use App\Rules\CadastroAtivo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulário da recorrência na tela nova (JSON, camelCase, valor em centavos,
 * meses "AAAA-MM"). Mesmas regras da tela antiga: valor só no fixo, integração
 * só no tipo integração, último mês depois do primeiro.
 */
class RecorrenciaRequest extends FormRequest
{
    private const VALOR_MAXIMO = 99_999_999_999;

    private const MES = 'regex:/^\d{4}-(0[1-9]|1[0-2])$/';

    public function authorize(): bool
    {
        $recorrencia = $this->recorrencia();

        return $recorrencia === null
            ? $this->user()->can('create', Recorrencia::class)
            : $this->user()->can('update', $recorrencia);
    }

    public function rules(): array
    {
        $recorrencia = $this->recorrencia();

        return [
            'descricao' => ['required', 'string', 'max:200'],
            'fornecedorId' => ['nullable', 'integer', new CadastroAtivo(Fornecedor::class, $recorrencia?->fornecedor_id)],
            'categoriaId' => ['required', 'integer', new CadastroAtivo(Categoria::class, $recorrencia?->categoria_id, 'Categoria não encontrada ou desativada.')],
            'centroCustoId' => ['nullable', 'integer', new CadastroAtivo(CentroCusto::class, $recorrencia?->centro_custo_id)],
            'tipoValor' => ['required', Rule::enum(TipoValorRecorrencia::class)],
            'valor' => ['nullable', 'required_if:tipoValor,'.TipoValorRecorrencia::Fixo->value, 'integer', 'min:1', 'max:'.self::VALOR_MAXIMO],
            'integracao' => ['nullable', 'required_if:tipoValor,'.TipoValorRecorrencia::Integracao->value, Rule::in(array_keys(Conectores::opcoes()))],
            'diaVencimento' => ['required', 'integer', 'min:1', 'max:31'],
            'mesesAposCompetencia' => ['required', 'integer', Rule::in([0, 1])],
            'inicio' => ['required', self::MES],
            'fim' => ['nullable', self::MES],
            'observacoes' => ['nullable', 'string', 'max:5000'],
            'ativa' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'descricao.required' => 'Informe a descrição.',
            'categoriaId.required' => 'Escolha a categoria.',
            'tipoValor.*' => 'Escolha como é o valor.',
            'valor.required_if' => 'Informe o valor mensal.',
            'valor.min' => 'O valor precisa ser maior que zero.',
            'valor.max' => 'Valor alto demais.',
            'integracao.required_if' => 'Escolha a integração.',
            'integracao.in' => 'Integração desconhecida.',
            'diaVencimento.*' => 'Dia do vencimento entre 1 e 31.',
            'mesesAposCompetencia.*' => 'Escolha quando vence.',
            'inicio.*' => 'Informe o primeiro mês.',
            'fim.regex' => 'Último mês inválido.',
        ];
    }

    /**
     * O último mês não pode vir antes do primeiro (comparação de "AAAA-MM" como texto).
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $inicio = $this->input('inicio');
            $fim = $this->input('fim');

            if (is_string($inicio) && is_string($fim) && $fim !== '' && $fim < $inicio && ! $validator->errors()->has('fim')) {
                $validator->errors()->add('fim', 'O último mês não pode ser antes do primeiro.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function dados(): array
    {
        $v = $this->validated();
        $texto = fn (?string $valor): ?string => filled($valor) ? trim($valor) : null;

        return array_filter([
            'descricao' => trim($v['descricao']),
            'fornecedor_id' => isset($v['fornecedorId']) ? (int) $v['fornecedorId'] : null,
            'categoria_id' => (int) $v['categoriaId'],
            'centro_custo_id' => isset($v['centroCustoId']) ? (int) $v['centroCustoId'] : null,
            'tipo_valor' => $v['tipoValor'],
            'valor_centavos' => isset($v['valor']) ? (int) $v['valor'] : null,
            'integracao' => $v['integracao'] ?? null,
            'dia_vencimento' => (int) $v['diaVencimento'],
            'meses_apos_competencia' => (int) $v['mesesAposCompetencia'],
            'inicio' => $v['inicio'].'-01',
            'fim' => filled($v['fim'] ?? null) ? $v['fim'].'-01' : null,
            'observacoes' => $texto($v['observacoes'] ?? null),
            'ativa' => array_key_exists('ativa', $v) ? (bool) $v['ativa'] : null,
        ], fn ($valor, string $coluna): bool => $coluna !== 'ativa' || $valor !== null, ARRAY_FILTER_USE_BOTH);
    }

    private function recorrencia(): ?Recorrencia
    {
        $recorrencia = $this->route('recorrencia');

        return $recorrencia instanceof Recorrencia ? $recorrencia : null;
    }
}
