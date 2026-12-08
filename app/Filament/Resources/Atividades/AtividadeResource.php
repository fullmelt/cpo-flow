<?php

namespace App\Filament\Resources\Atividades;

use App\Filament\Resources\Atividades\Pages\ListAtividades;
use App\Filament\Resources\Atividades\Pages\ViewAtividade;
use App\Filament\Resources\Atividades\Schemas\AtividadeInfolist;
use App\Filament\Resources\Atividades\Tables\AtividadesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * Trilha de ações: quem mudou o quê, com valores antes e depois. Só leitura.
 */
class AtividadeResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'auditoria/acoes';

    protected static ?string $modelLabel = 'ação';

    protected static ?string $breadcrumb = 'Trilha de ações';

    protected static ?string $pluralModelLabel = 'trilha de ações';

    protected static ?string $navigationLabel = 'Trilha de ações';

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function infolist(Schema $schema): Schema
    {
        return AtividadeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AtividadesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtividades::route('/'),
            'view' => ViewAtividade::route('/{record}'),
        ];
    }
}
