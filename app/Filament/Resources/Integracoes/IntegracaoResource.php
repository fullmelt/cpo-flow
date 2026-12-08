<?php

namespace App\Filament\Resources\Integracoes;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Integracoes\Pages\EditIntegracao;
use App\Filament\Resources\Integracoes\Pages\ListIntegracoes;
use App\Filament\Resources\Integracoes\Schemas\IntegracaoForm;
use App\Filament\Resources\Integracoes\Tables\IntegracoesTable;
use App\Models\Integracao;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class IntegracaoResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Integracao::class;

    protected static ?string $slug = 'integracoes';

    protected static ?string $modelLabel = 'integração';

    protected static ?string $pluralModelLabel = 'integrações';

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Integracao ? $record->conector()->nome() : 'Integração';
    }

    public static function form(Schema $schema): Schema
    {
        return IntegracaoForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return IntegracoesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIntegracoes::route('/'),
            'edit' => EditIntegracao::route('/{record}/editar'),
        ];
    }
}
