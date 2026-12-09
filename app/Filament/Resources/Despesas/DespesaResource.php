<?php

namespace App\Filament\Resources\Despesas;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Despesas\Pages\ContasDoMesPage;
use App\Filament\Resources\Despesas\Pages\CreateDespesa;
use App\Filament\Resources\Despesas\Pages\EditDespesa;
use App\Filament\Resources\Despesas\Pages\ImportarDespesas;
use App\Filament\Resources\Despesas\Pages\ListDespesas;
use App\Filament\Resources\Despesas\Pages\ViewDespesa;
use App\Filament\Resources\Despesas\RelationManagers\ImportacoesRelationManager;
use App\Filament\Resources\Despesas\RelationManagers\PagamentosRelationManager;
use App\Filament\Resources\Despesas\Schemas\DespesaForm;
use App\Filament\Resources\Despesas\Schemas\DespesaInfolist;
use App\Filament\Resources\Despesas\Tables\DespesasTable;
use App\Models\Despesa;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class DespesaResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Despesa::class;

    protected static ?string $slug = 'despesas';

    protected static ?string $modelLabel = 'despesa';

    protected static ?string $pluralModelLabel = 'despesas';

    protected static ?string $recordTitleAttribute = 'descricao';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    public static function form(Schema $schema): Schema
    {
        return DespesaForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DespesaInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DespesasTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PagamentosRelationManager::class,
            ImportacoesRelationManager::class,
        ];
    }

    /**
     * Quantas despesas estão atrasadas, no menu.
     */
    public static function getNavigationBadge(): ?string
    {
        $atrasadas = Despesa::query()->atrasadas()->count();

        return $atrasadas > 0 ? (string) $atrasadas : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Despesas atrasadas';
    }

    public static function getPages(): array
    {
        return [
            'index' => ContasDoMesPage::route('/'),
            'lista' => ListDespesas::route('/lista'),
            'create' => CreateDespesa::route('/nova'),
            'importar' => ImportarDespesas::route('/importar'),
            'view' => ViewDespesa::route('/{record}'),
            'edit' => EditDespesa::route('/{record}/editar'),
        ];
    }
}
