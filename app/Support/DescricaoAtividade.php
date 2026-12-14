<?php

namespace App\Support;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\Configuracao;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Models\Pagamento;
use App\Models\Perfil;
use App\Models\PlanilhaImportada;
use App\Models\Recorrencia;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Traduz um registro do activity_log para a tela: nome do evento, nome do
 * tipo de registro e a lista campo / antes / depois.
 */
final class DescricaoAtividade
{
    /**
     * Nomes de tela dos modelos auditados. Acrescente aqui cada modelo novo.
     *
     * @var array<string, string>
     */
    public const TIPOS = [
        User::class => 'Usuário',
        Despesa::class => 'Despesa',
        Pagamento::class => 'Pagamento',
        Fornecedor::class => 'Fornecedor',
        Categoria::class => 'Categoria',
        CentroCusto::class => 'Centro de custo',
        ContaPagamento::class => 'Conta de pagamento',
        Recorrencia::class => 'Recorrência',
        Integracao::class => 'Integração',
        FaturaRecebida::class => 'Fatura recebida',
        Perfil::class => 'Perfil',
        Configuracao::class => 'Configuração',
        PlanilhaImportada::class => 'Planilha importada',
    ];

    /**
     * Nomes de tela dos campos. Campos fora da lista aparecem com o nome da coluna.
     *
     * @var array<string, string>
     */
    public const CAMPOS = [
        'name' => 'Nome',
        'email' => 'E-mail',
        'ativo' => 'Ativo',
        'perfil' => 'Perfil',
        'nome' => 'Nome',
        'documento' => 'CNPJ ou CPF',
        'telefone' => 'Telefone',
        'codigo' => 'Código',
        'tipo' => 'Tipo',
        'categoria_pai_id' => 'Categoria principal',
        'descricao' => 'Descrição',
        'fornecedor_id' => 'Fornecedor',
        'categoria_id' => 'Categoria',
        'centro_custo_id' => 'Centro de custo',
        'valor_centavos' => 'Valor',
        'vencimento' => 'Vencimento',
        'competencia' => 'Competência',
        'numero_documento' => 'Nº do documento',
        'situacao' => 'Situação',
        'observacoes' => 'Observações',
        'anexos' => 'Anexos',
        'motivo_cancelamento' => 'Motivo do cancelamento',
        'despesa_id' => 'Despesa',
        'pago_em' => 'Pago em',
        'conta_pagamento_id' => 'Pago com',
        'comprovante' => 'Comprovante',
        'estornado_em' => 'Estornado em',
        'motivo_estorno' => 'Motivo do estorno',
        'recorrencia_id' => 'Recorrência',
        'tipo_valor' => 'Tipo de valor',
        'integracao' => 'Integração',
        'dia_vencimento' => 'Dia do vencimento',
        'meses_apos_competencia' => 'Vence no mês',
        'inicio' => 'Início',
        'fim' => 'Fim',
        'ativa' => 'Ativa',
        'configuracao' => 'Configuração',
        'motivo' => 'Motivo',
        'aprovacao' => 'Aprovação',
        'motivo_recusa' => 'Motivo da recusa',
        'permissoes' => 'Permissões',
        'chave' => 'Configuração',
        'valor' => 'Valor',
        'planilha_importada_id' => 'Planilha importada',
        'nome_arquivo' => 'Arquivo',
        'linhas' => 'Linhas',
        'despesas_criadas' => 'Despesas criadas',
        'despesas_pagas' => 'Já pagas',
        'linhas_ignoradas' => 'Linhas ignoradas',
        'cadastros_criados' => 'Cadastros criados',
    ];

    /**
     * @var array<string, string>
     */
    public const EVENTOS = [
        'created' => 'Criação',
        'updated' => 'Alteração',
        'deleted' => 'Exclusão',
        'restored' => 'Restauração',
        'perfil_alterado' => 'Troca de perfil',
        '2fa_redefinido' => '2FA redefinido',
        '2fa_configurado' => '2FA configurado',
        'codigos_recuperacao_gerados' => 'Códigos de recuperação gerados',
        'senha_alterada' => 'Senha alterada',
        'permissoes_alteradas' => 'Troca de permissões',
    ];

    public static function evento(?string $evento): string
    {
        return self::EVENTOS[$evento] ?? Str::headline((string) $evento);
    }

    public static function tipo(?string $classe): string
    {
        return self::TIPOS[$classe] ?? class_basename((string) $classe);
    }

    /**
     * @return list<array{campo: string, antes: string, depois: string}>
     */
    public static function alteracoes(Activity $atividade): array
    {
        $propriedades = $atividade->properties;
        $antes = (array) ($propriedades['old'] ?? []);
        $depois = (array) ($propriedades['attributes'] ?? []);

        $linhas = [];

        foreach (array_unique([...array_keys($antes), ...array_keys($depois)]) as $campo) {
            $linhas[] = [
                'campo' => self::CAMPOS[$campo] ?? (string) $campo,
                'antes' => self::valor($campo, $antes[$campo] ?? null),
                'depois' => self::valor($campo, $depois[$campo] ?? null),
            ];
        }

        return $linhas;
    }

    private static function valor(string $campo, mixed $valor): string
    {
        return match (true) {
            $valor === null => '—',
            $campo === 'situacao' && is_string($valor) => SituacaoDespesa::tryFrom($valor)?->rotulo() ?? $valor,
            $campo === 'aprovacao' && is_string($valor) => SituacaoAprovacao::tryFrom($valor)?->rotulo() ?? $valor,
            $campo === 'permissoes' && is_array($valor) => $valor === [] ? 'nenhuma' : implode('; ', $valor),
            $campo === 'cadastros_criados' && is_array($valor) => PlanilhaImportada::descreverCadastros($valor),
            str_ends_with($campo, '_centavos') && is_numeric($valor) => Dinheiro::formatar((int) $valor),
            $valor === true => 'sim',
            $valor === false => 'não',
            is_scalar($valor) => (string) $valor,
            default => (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
