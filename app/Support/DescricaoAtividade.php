<?php

namespace App\Support;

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
                'antes' => self::valor($antes[$campo] ?? null),
                'depois' => self::valor($depois[$campo] ?? null),
            ];
        }

        return $linhas;
    }

    private static function valor(mixed $valor): string
    {
        return match (true) {
            $valor === null => '—',
            $valor === true => 'sim',
            $valor === false => 'não',
            is_scalar($valor) => (string) $valor,
            default => (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
