<?php

namespace App\Filament\Avatares;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar com as iniciais, gerado aqui mesmo como SVG.
 *
 * O padrão do Filament busca a imagem em ui-avatars.com, o que mandaria o
 * nome de cada pessoa para um serviço externo.
 */
class IniciaisLocais implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $partes = preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record))) ?: [];
        $partes = array_values(array_filter($partes));

        $iniciais = mb_strtoupper(
            mb_substr($partes[0] ?? '?', 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '')
        );

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#0A6F99"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#FFFFFF" '
            .'font-family="Inter, Arial, sans-serif" font-size="26" font-weight="600">'
            .htmlspecialchars($iniciais, ENT_XML1)
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
