<?php

namespace App\Despesas;

use App\Exceptions\OperacaoInvalida;
use App\Models\Despesa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Move várias despesas para outro mês de uma vez (Despesa::moverParaOMes()).
 * As que não podem mudar (pagas, canceladas ou sem permissão) ficam onde estão
 * e são contadas, para a tela avisar.
 */
final class MudancaDeMes
{
    public int $movidas = 0;

    /** @var list<string> */
    public array $ignoradas = [];

    /**
     * @param  iterable<Despesa>  $despesas
     */
    public static function mover(iterable $despesas, CarbonImmutable $mes, User $usuario): self
    {
        $resultado = new self;

        DB::transaction(function () use ($despesas, $mes, $usuario, $resultado): void {
            foreach ($despesas as $despesa) {
                if (! $usuario->can('update', $despesa)) {
                    $resultado->ignoradas[] = "{$despesa->descricao}: ".($despesa->situacao->encerrada()
                        ? 'já está '.mb_strtolower($despesa->situacao->rotulo())
                        : 'seu perfil não edita despesas');

                    continue;
                }

                try {
                    $despesa->moverParaOMes($mes);
                    $resultado->movidas++;
                } catch (OperacaoInvalida $erro) {
                    $resultado->ignoradas[] = "{$despesa->descricao}: {$erro->getMessage()}";
                }
            }
        });

        return $resultado;
    }
}
