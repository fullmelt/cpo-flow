<?php

namespace App\Enums;

enum SituacaoImportacao: string
{
    case Sucesso = 'sucesso';
    case Falha = 'falha';

    public function rotulo(): string
    {
        return match ($this) {
            self::Sucesso => 'Sucesso',
            self::Falha => 'Falha',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Sucesso => 'success',
            self::Falha => 'danger',
        };
    }
}
