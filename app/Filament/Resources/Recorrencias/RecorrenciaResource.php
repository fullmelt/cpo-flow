<?php

namespace App\Filament\Resources\Recorrencias;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Recorrencias\Pages\CreateRecorrencia;
use App\Filament\Resources\Recorrencias\Pages\EditRecorrencia;
use App\Filament\Resources\Recorrencias\Pages\ListRecorrencias;
use App\Filament\Resources\Recorrencias\Schemas\RecorrenciaForm;
use App\Filament\Resources\Recorrencias\Tables\RecorrenciasTable;
use App\Models\Recorrencia;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class RecorrenciaResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Recorrencia::class;

    protected static ?string $slug = 'recorrencias';

    // Tela nova em routes/web.php; esta fica para o \"+\" dos formulários antigos e links antigos.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'recorrência';

    protected static ?string $pluralModelLabel = 'recorrências';

    protected static ?string $recordTitleAttribute = 'descricao';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    public static function form(Schema $schema): Schema
    {
        return RecorrenciaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RecorrenciasTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecorrencias::route('/'),
            'create' => CreateRecorrencia::route('/nova'),
            'edit' => EditRecorrencia::route('/{record}/editar'),
        ];
    }
}
