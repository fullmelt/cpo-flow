<?php

namespace App\Filament\Resources\Categorias;

use App\Categorias\Arvore;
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
                    ->helperText('Deixe em branco para uma categoria principal. Pode pôr uma categoria com subcategorias dentro de outra: elas vão junto.')
                    ->placeholder('Nenhuma (categoria principal)')
                    // Qualquer nível, menos ela mesma e as que estão dentro dela (faria um laço).
                    ->options(fn (?Categoria $record): array => self::opcoesDePai($record))
                    ->searchable(),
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
                ->with('pai.pai')
                // Cada categoria logo abaixo da de cima, como uma árvore.
                ->when(Arvore::carregar()->emOrdem(), fn (Builder $q, array $ordem) => $q->orderByRaw(
                    'case categorias.id '.collect($ordem)->map(fn (int $id, int $posicao): string => "when {$id} then {$posicao}")->implode(' ').' else '.count($ordem).' end',
                )))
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

    /**
     * Para o "Dentro de": todas as categorias pelo caminho inteiro, menos a própria e as de dentro dela.
     *
     * @return array<int, string>
     */
    public static function opcoesDePai(?Categoria $categoria): array
    {
        $arvore = Arvore::carregar();
        $fora = $categoria?->exists ? $arvore->comDescendentes($categoria->getKey()) : [];

        return collect($arvore->emOrdem())
            ->reject(fn (int $id): bool => in_array($id, $fora, true))
            ->mapWithKeys(fn (int $id): array => [$id => $arvore->nomeCompleto($id)])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategorias::route('/'),
        ];
    }
}
