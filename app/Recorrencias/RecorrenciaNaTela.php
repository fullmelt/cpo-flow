<?php

namespace App\Recorrencias;

use App\Categorias\Arvore;
use App\Enums\TipoValorRecorrencia;
use App\Integracoes\Conectores;
use App\Models\Recorrencia;
use App\Models\User;

/**
 * A recorrência como a tela nova recebe: nomes em camelCase, valor em centavos,
 * meses como "AAAA-MM" e o que a pessoa pode fazer em "pode".
 */
final class RecorrenciaNaTela
{
    /**
     * @param  ?array<string, string>  $integracoes  chave => nome (Conectores::opcoes())
     * @return array<string, mixed>
     */
    public static function json(Recorrencia $recorrencia, User $usuario, ?Arvore $arvore = null, ?array $integracoes = null): array
    {
        $arvore ??= Arvore::carregar();
        $integracoes ??= Conectores::opcoes();

        return [
            'id' => $recorrencia->id,
            'descricao' => $recorrencia->descricao,
            'fornecedorId' => $recorrencia->fornecedor_id,
            'fornecedor' => $recorrencia->fornecedor?->nome,
            'categoriaId' => $recorrencia->categoria_id,
            'categoria' => $arvore->existe($recorrencia->categoria_id) ? $arvore->nomeCompleto($recorrencia->categoria_id) : null,
            'centroCustoId' => $recorrencia->centro_custo_id,
            'centroCusto' => $recorrencia->centroCusto?->rotulo(),
            'tipoValor' => $recorrencia->tipo_valor->value,
            'tipoRotulo' => $recorrencia->tipo_valor->rotulo(),
            'valor' => $recorrencia->tipo_valor === TipoValorRecorrencia::Fixo ? $recorrencia->valor_centavos : null,
            'integracao' => $recorrencia->integracao,
            'integracaoNome' => $recorrencia->integracao ? ($integracoes[$recorrencia->integracao] ?? $recorrencia->integracao) : null,
            'diaVencimento' => $recorrencia->dia_vencimento,
            'mesesAposCompetencia' => $recorrencia->meses_apos_competencia,
            'vencimentoTexto' => $recorrencia->descricaoVencimento(),
            'inicio' => $recorrencia->inicio->format('Y-m'),
            'fim' => $recorrencia->fim?->format('Y-m'),
            'observacoes' => $recorrencia->observacoes,
            'ativa' => $recorrencia->ativa,
            'despesasGeradas' => (int) ($recorrencia->despesas_count ?? $recorrencia->despesas()->count()),
            'pode' => ['editar' => $usuario->can('update', $recorrencia)],
        ];
    }
}
