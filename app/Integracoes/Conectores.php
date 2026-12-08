<?php

namespace App\Integracoes;

use App\Integracoes\Claude\Claude;
use App\Integracoes\CloudTalk\CloudTalk;
use App\Integracoes\GoogleDrive\GoogleDrive;
use InvalidArgumentException;

final class Conectores
{
    /** @var array<string, class-string<Integravel>> */
    public const LISTA = [
        'cloudtalk' => CloudTalk::class,
        'google_drive' => GoogleDrive::class,
        'claude' => Claude::class,
    ];

    public static function pela(string $chave): Integravel
    {
        $classe = self::LISTA[$chave] ?? throw new InvalidArgumentException("Integração desconhecida: {$chave}");

        return app($classe);
    }

    /**
     * A integração que informa o valor de despesas recorrentes.
     */
    public static function deValor(string $chave): Conector
    {
        $integracao = self::pela($chave);

        return $integracao instanceof Conector
            ? $integracao
            : throw new InvalidArgumentException("A integração {$chave} não informa valor de despesa.");
    }

    /**
     * Integrações que podem ser escolhidas numa recorrência.
     *
     * @return array<string, string> chave => nome
     */
    public static function opcoes(): array
    {
        $opcoes = [];

        foreach (self::LISTA as $chave => $classe) {
            if (is_subclass_of($classe, Conector::class)) {
                $opcoes[$chave] = app($classe)->nome();
            }
        }

        return $opcoes;
    }
}
