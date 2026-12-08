<?php

namespace App\Enums;

/**
 * Situação da aprovação de uma despesa. Despesa que não precisa de aprovação
 * fica com a coluna vazia.
 */
enum SituacaoAprovacao: string
{
    case Pendente = 'pendente';
    case Aprovada = 'aprovada';
    case Recusada = 'recusada';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Aguardando aprovação',
            self::Aprovada => 'Aprovada',
            self::Recusada => 'Recusada',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Aprovada => 'success',
            self::Recusada => 'danger',
        };
    }

    /**
     * Enquanto não estiver aprovada, a despesa não pode ser paga.
     */
    public function impedePagamento(): bool
    {
        return $this !== self::Aprovada;
    }

    /**
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        return array_combine(
            array_map(fn (self $caso) => $caso->value, self::cases()),
            array_map(fn (self $caso) => $caso->rotulo(), self::cases()),
        );
    }
}
