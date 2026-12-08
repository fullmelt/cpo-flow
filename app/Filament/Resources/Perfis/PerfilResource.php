<?php

namespace App\Filament\Resources\Perfis;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Perfis\Pages\CreatePerfil;
use App\Filament\Resources\Perfis\Pages\EditPerfil;
use App\Filament\Resources\Perfis\Pages\ListPerfis;
use App\Filament\Resources\Perfis\Schemas\PerfilForm;
use App\Filament\Resources\Perfis\Tables\PerfisTable;
use App\Models\Perfil;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PerfilResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Perfil::class;

    protected static ?string $slug = 'perfis';

    protected static ?string $modelLabel = 'perfil';

    protected static ?string $pluralModelLabel = 'perfis';

    protected static ?string $navigationLabel = 'Perfis e permissões';

    protected static ?string $breadcrumb = 'Perfis e permissões';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function form(Schema $schema): Schema
    {
        return PerfilForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PerfisTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPerfis::route('/'),
            'create' => CreatePerfil::route('/novo'),
            'edit' => EditPerfil::route('/{record}/editar'),
        ];
    }
}
