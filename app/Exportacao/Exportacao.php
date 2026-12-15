<?php

namespace App\Exportacao;

use App\Models\User;

/**
 * Registra na trilha de ações quem exportou o quê: a planilha leva os dados para
 * fora do sistema, então fica a marca (o que, formato, quantas linhas e o recorte).
 */
final class Exportacao
{
    /**
     * @param  array<string, string|null>  $recorte  filtros usados, já com nomes de tela
     */
    public static function registrar(User $usuario, string $oQue, string $formato, int $linhas, array $recorte): void
    {
        $recorte = array_filter($recorte, fn (?string $valor) => $valor !== null && $valor !== '');

        activity('exportacoes')
            ->causedBy($usuario)
            ->event('exportacao')
            ->withProperties(['attributes' => [
                'formato' => strtoupper($formato),
                'linhas' => $linhas,
                'recorte' => $recorte === []
                    ? 'tudo'
                    : implode('; ', array_map(fn (string $chave, string $valor) => "{$chave}: {$valor}", array_keys($recorte), $recorte)),
            ]])
            ->log($oQue);
    }
}
