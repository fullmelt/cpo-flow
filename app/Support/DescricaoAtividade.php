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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Traduz um registro do activity_log para a tela: nome do evento, nome do
 * tipo de registro e a lista campo / antes / depois.
 */
final class DescricaoAtividade
{
    /**
     * Campos que guardam o id de um cadastro: na tela aparecem pelo nome.
     *
     * @var array<string, class-string<Model>>
     */
    private const CITADOS = [
        'categoria_pai_id' => Categoria::class,
        'fornecedor_id' => Fornecedor::class,
        'categoria_id' => Categoria::class,
        'centro_custo_id' => CentroCusto::class,
        'conta_pagamento_id' => ContaPagamento::class,
    ];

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
        'formato' => 'Formato',
        'linhas' => 'Linhas',
        'recorte' => 'Recorte',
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
        'aviso_vencimento_dias' => 'Aviso de vencimento (dias antes)',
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
        'aprovacao_automatica' => 'Aprovada pelo sistema',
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
        'decisao' => 'Decisão',
        'canal' => 'Por onde',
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
        'exportacao' => 'Exportação',
        'decidida_por_email' => 'Decisão pelo link do e-mail',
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
     * @param  array<string, array<int|string, string>>  $nomes  de nomesCitados()
     * @return list<array{campo: string, antes: string, depois: string}>
     */
    public static function alteracoes(Activity $atividade, array $nomes = []): array
    {
        $propriedades = $atividade->properties;
        $antes = (array) ($propriedades['old'] ?? []);
        $depois = (array) ($propriedades['attributes'] ?? []);

        $linhas = [];

        foreach (array_unique([...array_keys($antes), ...array_keys($depois)]) as $campo) {
            $valorAntes = $antes[$campo] ?? null;
            $valorDepois = $depois[$campo] ?? null;

            // Campo vazio antes e depois (comum na criação) não diz nada.
            if (self::vazio($valorAntes) && self::vazio($valorDepois)) {
                continue;
            }

            $linhas[] = [
                'campo' => self::CAMPOS[$campo] ?? (string) $campo,
                'antes' => self::valor((string) $campo, $valorAntes, $nomes),
                'depois' => self::valor((string) $campo, $valorDepois, $nomes),
            ];
        }

        return $linhas;
    }

    /**
     * Nomes dos cadastros citados por id nas atividades (fornecedor, categoria...),
     * uma consulta por tipo, para a lista não fazer uma por linha.
     *
     * @param  iterable<Activity>  $atividades
     * @return array<string, array<int|string, string>>
     */
    public static function nomesCitados(iterable $atividades): array
    {
        $ids = [];

        foreach ($atividades as $atividade) {
            foreach (['old', 'attributes'] as $lado) {
                foreach ((array) ($atividade->properties[$lado] ?? []) as $campo => $valor) {
                    if (isset(self::CITADOS[$campo]) && is_numeric($valor)) {
                        $ids[self::CITADOS[$campo]][] = (int) $valor;
                    }
                }
            }
        }

        $nomes = [];

        foreach ($ids as $modelo => $lista) {
            $nomes[$modelo] = $modelo::query()->whereKey(array_unique($lista))->pluck('nome', 'id')->all();
        }

        return $nomes;
    }

    private static function momento(string $valor): string
    {
        $data = Carbon::parse($valor)->setTimezone('America/Sao_Paulo');

        return $data->format('H:i:s') === '00:00:00' ? $data->format('d/m/Y') : $data->format('d/m/Y H:i');
    }

    private static function vazio(mixed $valor): bool
    {
        return $valor === null || $valor === '' || $valor === [];
    }

    /**
     * @param  array<string, array<int|string, string>>  $nomes
     */
    private static function valor(string $campo, mixed $valor, array $nomes = []): string
    {
        return match (true) {
            $valor === null => '—',
            isset(self::CITADOS[$campo]) && is_numeric($valor) => $nomes[self::CITADOS[$campo]][(int) $valor] ?? '#'.$valor,
            is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1 => Carbon::parse($valor)->format('d/m/Y'),
            is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $valor) === 1 => self::momento($valor),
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
