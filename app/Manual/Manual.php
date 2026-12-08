<?php

namespace App\Manual;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * O manual de utilização: um capítulo por arquivo em resources/manual ("01-primeiro-acesso.md").
 *
 * A primeira linha do arquivo é o título ("# Primeiro acesso"). As capturas de tela ficam em
 * public/ajuda (e não public/manual, que colidiria com a rota da página) e são geradas por scripts/manual/capturar.mjs; o texto é escrito à mão.
 */
final class Manual
{
    public const PASTA = 'manual';

    /** PDF com todos os capítulos, gerado pelo mesmo script das capturas. */
    public const PDF = 'ajuda/manual-cpo-flow.pdf';

    /**
     * @return Collection<string, array{slug: string, titulo: string, markdown: string}>
     */
    public static function capitulos(): Collection
    {
        return collect(glob(resource_path(self::PASTA.'/*.md')) ?: [])
            ->sort()
            ->mapWithKeys(function (string $arquivo): array {
                $markdown = (string) file_get_contents($arquivo);
                $slug = preg_replace('/^\d+-/', '', pathinfo($arquivo, PATHINFO_FILENAME));
                preg_match('/^#\s+(.+)$/m', $markdown, $titulo);

                return [$slug => ['slug' => $slug, 'titulo' => trim($titulo[1] ?? $slug), 'markdown' => $markdown]];
            });
    }

    /**
     * @return array{slug: string, titulo: string, markdown: string}|null
     */
    public static function capitulo(?string $slug): ?array
    {
        $capitulos = self::capitulos();

        return $capitulos[$slug] ?? $capitulos->first();
    }

    /**
     * O texto é nosso (está no repositório), mas HTML solto continua desligado.
     */
    public static function html(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => [],
        ]);

        // As capturas são tiradas com o dobro de pixels: com srcset 2x elas aparecem no tamanho da tela de verdade
        // (uma janela pequena fica pequena) e continuam nítidas.
        return preg_replace('#<img src="(/ajuda/[\w.-]+\.jpg)"#', '<img src="$1" srcset="$1 2x" loading="lazy"', $html);
    }

    public static function temPdf(): bool
    {
        return is_file(public_path(self::PDF));
    }
}
