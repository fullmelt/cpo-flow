<?php

namespace App\Enums;

/**
 * Por onde anda uma fatura recebida (do Drive): lendo, lançada numa despesa,
 * esperando alguém conferir, descartada ou com falha na leitura.
 */
enum SituacaoFatura: string
{
    case Recebida = 'recebida';
    case Lancada = 'lancada';
    case ParaConferir = 'para_conferir';
    case Descartada = 'descartada';
    case Falha = 'falha';

    public function rotulo(): string
    {
        return match ($this) {
            self::Recebida => 'Lendo',
            self::Lancada => 'Lançada',
            self::ParaConferir => 'Para conferir',
            self::Descartada => 'Descartada',
            self::Falha => 'Falha na leitura',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Recebida => 'gray',
            self::Lancada => 'success',
            self::ParaConferir => 'warning',
            self::Descartada => 'gray',
            self::Falha => 'danger',
        };
    }

    /** Ainda depende de alguém: conferir ou tratar a falha. */
    public function pendente(): bool
    {
        return $this === self::ParaConferir || $this === self::Falha;
    }
}
