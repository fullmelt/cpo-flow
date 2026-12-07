<?php

namespace App\Filament\Resources\Categorias;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Models\Categoria;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategoriaResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Categoria::class;

    protected static ?string $slug = 'categorias';

    protected static ?string $modelLabel = 'categoria';

    protected static ?string $pluralModelLabel = 'categorias';

    protected static ?string $recordTitleAttribute = 'nome';

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nome')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                Select::make('categoria_pai_id')
                    ->label('Dentro de')
                    ->helperText('Deixe em branco para uma categoria principal.')
                    ->placeholder('Nenhuma (categoria principal)')
                    // Só dois níveis: o pai precisa ser uma categoria principal, e não a própria.
                    ->relationship(
                        'pai',
                        'nome',
                        fn (Builder $query, ?Categoria $record) => $query
                            ->whereNull('categoria_pai_id')
                            ->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey())),
                    )
                    ->disabled(fn (?Categoria $record): bool => (bool) $record?->subcategorias()->exists())
                    ->searchable()
                    ->preload(),
                Toggle::make('ativo')
                    ->label('Ativa')
                    ->helperText('Inativa não aparece para novas despesas.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('pai')
                ->leftJoin('categorias as pais', 'pais.id', '=', 'categorias.categoria_pai_id')
                ->select('categorias.*')
                // Agrupa cada subcategoria logo abaixo da sua categoria principal.
                ->orderByRaw('coalesce(pais.nome, categorias.nome), categorias.categoria_pai_id is not null, categorias.nome'))
            ->columns([
                TextColumn::make('nome')
                    ->label('Nome')
                    ->formatStateUsing(fn (Categoria $record): string => $record->nomeCompleto())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('categorias.nome', 'like', "%{$search}%")),
                IconColumn::make('ativo')
                    ->label('Ativa')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativa')
                    ->queries(
                        true: fn (Builder $query) => $query->where('categorias.ativo', true),
                        false: fn (Builder $query) => $query->where('categorias.ativo', false),
                    ),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategorias::route('/'),
        ];
    }
}
