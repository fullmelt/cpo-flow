<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Perfis e permissões do CPO Flow, definidos no código.
 *
 * O que está aqui é a fonte da verdade: sincronizar() cria o que falta e
 * ajusta as permissões de cada perfil. O deploy roda `cpo:sincronizar-perfis`;
 * localmente, rode o mesmo comando depois de mudar esta classe.
 */
final class Perfis
{
    public const ADMINISTRADOR = 'Administrador';

    public const FINANCEIRO = 'Financeiro';

    public const CONSULTA = 'Consulta';

    /**
     * @var array<string, string>
     */
    public const PERMISSOES = [
        'usuarios.gerenciar' => 'Gerenciar usuários e perfis',
        'auditoria.ver' => 'Ver trilhas de auditoria',
        'integracoes.configurar' => 'Configurar integrações',
        'integracoes.executar' => 'Executar importações',
        'despesas.ver' => 'Ver despesas e painel',
        'despesas.editar' => 'Lançar e editar despesas',
        'pagamentos.registrar' => 'Registrar pagamentos',
        'cadastros.editar' => 'Editar fornecedores, categorias e centros de custo',
    ];

    /**
     * Permissões de cada perfil. O Administrador recebe todas.
     *
     * @return array<string, list<string>>
     */
    public static function mapa(): array
    {
        return [
            self::ADMINISTRADOR => array_keys(self::PERMISSOES),
            self::FINANCEIRO => [
                'despesas.ver',
                'despesas.editar',
                'pagamentos.registrar',
                'cadastros.editar',
                'integracoes.executar',
            ],
            self::CONSULTA => [
                'despesas.ver',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        return [
            self::ADMINISTRADOR => 'Administrador: acesso total, inclusive usuários e auditoria',
            self::FINANCEIRO => 'Financeiro: lança despesas e registra pagamentos',
            self::CONSULTA => 'Consulta: apenas visualiza',
        ];
    }

    public static function sincronizar(): void
    {
        $guard = config('auth.defaults.guard', 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSOES) as $nome) {
            Permission::findOrCreate($nome, $guard);
        }

        foreach (self::mapa() as $perfil => $permissoes) {
            Role::findOrCreate($perfil, $guard)->syncPermissions($permissoes);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
