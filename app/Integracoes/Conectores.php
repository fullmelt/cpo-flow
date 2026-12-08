<?php

namespace App\Integracoes;

use App\Integracoes\CloudTalk\CloudTalk;
use InvalidArgumentException;

final class Conectores
{
    /** @var array<string, class-string<Conector>> */
    public const LISTA = [
        'cloudtalk' => CloudTalk::class,
    ];

    public static function pela(string $chave): Conector
    {
        $classe = self::LISTA[$chave] ?? throw new InvalidArgumentException("Integração desconhecida: {$chave}");

        return app($classe);
    }

    /**
     * @return array<string, string> chave => nome
     */
    public static function opcoes(): array
    {
        return array_map(fn (string $classe) => app($classe)->nome(), self::LISTA);
    }
}
