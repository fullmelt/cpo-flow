<?php

namespace App\Filament\Resources\AuditoriaAcessos;

use App\Filament\Resources\AuditoriaAcessos\Pages\ListAuditoriaAcessos;
use App\Filament\Resources\AuditoriaAcessos\Tables\AuditoriaAcessosTable;
use App\Models\AuditoriaAcesso;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Trilha de acesso: logins, falhas, logouts e bloqueios. Só leitura.
 */
class AuditoriaAcessoResource extends Resource
{
    protected static ?string $model = AuditoriaAcesso::class;

    protected static ?string $slug = 'auditoria/acessos';

    protected static ?string $modelLabel = 'registro de acesso';

    protected static ?string $breadcrumb = 'Trilha de acessos';

    protected static ?string $pluralModelLabel = 'trilha de acessos';

    protected static ?string $navigationLabel = 'Trilha de acessos';

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    public static function table(Table $table): Table
    {
        return AuditoriaAcessosTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditoriaAcessos::route('/'),
        ];
    }
}
