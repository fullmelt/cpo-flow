<?php

namespace App\Support;

/**
 * Paletas da marca Unicpo para o Filament (tons 50 a 950).
 *
 * O Filament escolhe o tom de cada elemento pelo contraste. No tema claro,
 * botões e links saem no 600 (#0A6F99, contraste 5,6:1 com branco); no escuro,
 * o destaque é o ciano 400 (#31B6E7). O ciano puro tem só 2,3:1 sobre branco,
 * por isso não aparece como texto no tema claro.
 *
 * O 500 também precisa de contraste AA com texto claro: o Filament só usa o par
 * 600/500 nos botões se os dois passarem; senão cai para o 400 com texto escuro.
 */
final class Cores
{
    /**
     * @return array<int, string>
     */
    public static function azul(): array
    {
        return [
            50 => '#EEF8FD',
            100 => '#D6EFFA',
            200 => '#ADDFF5',
            300 => '#7ACBEE',
            400 => '#31B6E7', // Ciano UC
            500 => '#0B76A1', // hover dos botões: precisa de 4,5:1 com texto claro
            600 => '#0A6F99', // Azul ação
            700 => '#0A5A7D',
            800 => '#0B4766',
            900 => '#00274A', // Marinho UC
            950 => '#001A33',
        ];
    }

    /**
     * Cinzas levemente azulados; o 950 é o Preto UC do fundo escuro.
     *
     * @return array<int, string>
     */
    public static function cinza(): array
    {
        return [
            50 => '#F5F8FB',
            100 => '#EBF0F5',
            200 => '#D7DFE7',
            300 => '#B4C0CC',
            400 => '#8794A2',
            500 => '#5F6C79',
            600 => '#46525E',
            700 => '#333D47',
            800 => '#1F2830',
            900 => '#111A22',
            950 => '#0C1014', // Preto UC
        ];
    }
}
