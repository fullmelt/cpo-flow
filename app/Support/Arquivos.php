<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Anexos e comprovantes ficam privados no disco padrão (bucket em produção,
 * storage/app/private localmente). Para abrir, gera-se um link temporário.
 */
final class Arquivos
{
    public const DIRETORIO_ANEXOS = 'despesas/anexos';

    public const DIRETORIO_COMPROVANTES = 'despesas/comprovantes';

    /** PDF, imagens, XML de nota fiscal e planilhas. */
    public const TIPOS_ACEITOS = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/xml',
        'text/xml',
        'text/csv',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** Tamanho máximo, em KB. */
    public const TAMANHO_MAXIMO = 10240;

    public static function disco(): Filesystem
    {
        return Storage::disk(config('filament.default_filesystem_disk'));
    }

    public static function link(string $caminho): string
    {
        return self::disco()->temporaryUrl($caminho, now()->addMinutes(30));
    }
}
