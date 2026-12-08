<?php

namespace App\Support;

use App\Models\Perfil;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissões do CPO Flow e os perfis que já vêm prontos.
 *
 * As permissões são definidas aqui. Os perfis nascem com o mapa abaixo, mas
 * depois são da tela Administração › Perfis e permissões: sincronizar() não
 * desfaz o que foi mudado lá. Ele só cria o que falta, dá ao Administrador
 * todas as permissões e entrega cada permissão nova (que acabou de entrar
 * nesta lista) aos perfis prontos que a têm no mapa. O deploy roda
 * `cpo:sincronizar-perfis`; localmente, rode o mesmo comando depois de mudar esta classe.
 */
final class Perfis
{
    public const ADMINISTRADOR = 'Administrador';

    public const FINANCEIRO = 'Financeiro';

    public const CONSULTA = 'Consulta';

    public const APROVADOR = 'Aprovador';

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
        'despesas.importar' => 'Importar despesas de planilha (cadastra fornecedores, categorias, centros de custo e contas que faltarem)',
        'despesas.aprovar' => 'Aprovar ou recusar despesas (nunca as que a própria pessoa lançou)',
        'pagamentos.registrar' => 'Registrar pagamentos',
        'cadastros.editar' => 'Editar fornecedores, categorias e centros de custo',
    ];

    /**
     * Permissões com que cada perfil pronto nasce. O Administrador recebe todas, sempre.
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
                'despesas.importar',
                'pagamentos.registrar',
                'cadastros.editar',
                'integracoes.executar',
            ],
            self::CONSULTA => [
                'despesas.ver',
            ],
            self::APROVADOR => [
                'despesas.ver',
                'despesas.aprovar',
            ],
        ];
    }

    /**
     * Descrição com que cada perfil pronto nasce.
     *
     * @return array<string, string>
     */
    public static function descricoes(): array
    {
        return [
            self::ADMINISTRADOR => 'acesso total, inclusive usuários, perfis e auditoria',
            self::FINANCEIRO => 'lança despesas e registra pagamentos',
            self::CONSULTA => 'apenas visualiza',
            self::APROVADOR => 'aprova ou recusa despesas',
        ];
    }

    /**
     * Perfis para escolher no cadastro de usuário: nome => "Nome: descrição".
     *
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        return Perfil::query()
            ->orderByRaw('case when name = ? then 0 else 1 end', [self::ADMINISTRADOR])
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Perfil $perfil) => [$perfil->name => $perfil->rotulo()])
            ->all();
    }

    /**
     * Nomes de tela das permissões, na ordem da lista, para a trilha de ações.
     *
     * @param  list<string>  $permissoes
     * @return list<string>
     */
    public static function rotulos(array $permissoes): array
    {
        return array_values(array_map(
            fn (string $nome) => self::PERMISSOES[$nome] ?? $nome,
            array_filter(array_keys(self::PERMISSOES), fn (string $nome) => in_array($nome, $permissoes, true)),
        ));
    }

    public static function sincronizar(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        $registro = app(PermissionRegistrar::class);

        $registro->forgetCachedPermissions();

        $existentes = Permission::query()->where('guard_name', $guard)->pluck('name')->all();
        $novas = array_values(array_diff(array_keys(self::PERMISSOES), $existentes));

        foreach ($novas as $nome) {
            Permission::findOrCreate($nome, $guard);
        }

        // A coluna de descrição chegou depois da primeira migration que sincroniza.
        $temDescricao = Schema::hasColumn('roles', 'descricao');

        foreach (self::mapa() as $nome => $permissoes) {
            $perfil = Perfil::query()->where('name', $nome)->where('guard_name', $guard)->first();

            if ($perfil === null) {
                $perfil = $temDescricao
                    ? Perfil::create(['name' => $nome, 'guard_name' => $guard, 'descricao' => self::descricoes()[$nome]])
                    // Na primeira instalação a coluna de descrição ainda não existe e a trilha de ações não teria o que ler.
                    : Perfil::withoutEvents(fn () => Perfil::create(['name' => $nome, 'guard_name' => $guard]));
                $perfil->syncPermissions($permissoes);
            } elseif ($nome === self::ADMINISTRADOR) {
                $perfil->syncPermissions($permissoes);
            } else {
                $perfil->givePermissionTo(array_values(array_intersect($permissoes, $novas)));
            }

            // Perfis criados antes de existir a descrição: preenche sem registrar como alteração de alguém.
            if ($temDescricao && blank($perfil->descricao)) {
                $perfil->descricao = self::descricoes()[$nome];
                $perfil->saveQuietly();
            }
        }

        $registro->forgetCachedPermissions();
    }
}
