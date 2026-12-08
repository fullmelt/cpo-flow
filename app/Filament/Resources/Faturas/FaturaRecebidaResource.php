<?php

namespace App\Filament\Resources\Faturas;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Faturas\Pages\ListFaturas;
use App\Filament\Resources\Faturas\Pages\ViewFatura;
use App\Filament\Resources\Faturas\Schemas\FaturaInfolist;
use App\Filament\Resources\Faturas\Tables\FaturasTable;
use App\Models\FaturaRecebida;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Faturas em PDF que chegaram da pasta do Drive: o que foi lido e o destino de
 * cada uma. A fila "para conferir" é onde o financeiro resolve as dúvidas.
 */
class FaturaRecebidaResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = FaturaRecebida::class;

    protected static ?string $slug = 'faturas';

    protected static ?string $modelLabel = 'fatura recebida';

    protected static ?string $pluralModelLabel = 'faturas recebidas';

    protected static ?string $recordTitleAttribute = 'nome_arquivo';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    public static function infolist(Schema $schema): Schema
    {
        return FaturaInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FaturasTable::configure($table);
    }

    /**
     * Quantas faturas esperam alguém, no menu.
     */
    public static function getNavigationBadge(): ?string
    {
        $pendentes = FaturaRecebida::query()->pendentes()->count();

        return $pendentes > 0 ? (string) $pendentes : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Faturas para conferir';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFaturas::route('/'),
            'view' => ViewFatura::route('/{record}'),
        ];
    }
}
