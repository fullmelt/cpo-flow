<?php

namespace App\Filament\Resources\Categorias;

use App\Categorias\Arvore;
use App\Exceptions\OperacaoInvalida;
use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Categorias\Pages\ManageCategorias;
use App\Models\Categoria;
use App\Planilhas\Campo;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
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
                    ->maxLength(255)
                    // Duas com o mesmo nome no mesmo lugar só confundem (e a planilha não saberia qual usar).
                    ->rules([fn (Get $get, ?Categoria $record): Closure => function (string $attribute, mixed $valor, Closure $falhar) use ($get, $record): void {
                        if (is_string($valor) && self::nomeRepetido($valor, filled($get('categoria_pai_id')) ? (int) $get('categoria_pai_id') : null, $record)) {
                            $falhar("Já existe uma categoria \"{$valor}\" nesse lugar. Edite a que existe ou use outro nome.");
                        }
                    }]),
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
                    // Pelo caminho inteiro: "software" traz a Software e as que estão dentro dela.
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereIn('categorias.id', Arvore::carregar()->buscar($search))),
                TextColumn::make('despesas_count')
                    ->label('Despesas')
                    ->counts('despesas')
                    ->numeric()
                    ->alignEnd(),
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
                self::acaoDeExcluir(),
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

    public static function nomeRepetido(string $nome, ?int $idPai, ?Categoria $categoria): bool
    {
        return Categoria::query()
            ->where('categoria_pai_id', $idPai)
            ->when($categoria?->exists, fn (Builder $query) => $query->whereKeyNot($categoria->getKey()))
            ->pluck('nome')
            ->contains(fn (string $outro): bool => Campo::normalizar($outro) === Campo::normalizar($nome));
    }

    /**
     * Exclui pedindo o destino das despesas e recorrências, se houver (Categoria::excluir()).
     */
    private static function acaoDeExcluir(): DeleteAction
    {
        return DeleteAction::make()
            ->modalHeading(fn (Categoria $record): string => "Excluir {$record->nome}")
            ->modalDescription(fn (Categoria $record): string => self::oQueAconteceAoExcluir($record))
            ->schema(fn (Categoria $record): array => $record->estaEmUso() ? [
                Select::make('destino')
                    ->label('Passar as despesas e recorrências para')
                    ->options(fn (): array => self::opcoesDeDestino($record))
                    ->searchable()
                    ->required(),
            ] : [])
            ->using(function (Categoria $record, array $data, DeleteAction $action): bool {
                try {
                    $record->excluir(filled($data['destino'] ?? null) ? Categoria::find($data['destino']) : null);
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                return true;
            })
            ->successNotificationTitle('Categoria excluída');
    }

    private static function oQueAconteceAoExcluir(Categoria $categoria): string
    {
        $despesas = $categoria->despesas()->count();
        $recorrencias = $categoria->recorrencias()->count();
        $filhas = $categoria->subcategorias()->count();
        $frases = [];

        $uso = array_filter([
            $despesas > 0 ? ($despesas === 1 ? '1 despesa' : "{$despesas} despesas") : null,
            $recorrencias > 0 ? ($recorrencias === 1 ? '1 recorrência' : "{$recorrencias} recorrências") : null,
        ]);
        $frases[] = $uso === []
            ? 'Ela não tem despesas nem recorrências.'
            : 'Ela tem '.implode(' e ', $uso).', que passam para a categoria escolhida abaixo (as pagas também; a aprovação não muda).';

        if ($filhas > 0) {
            $um = $filhas === 1;
            $frases[] = ($um ? 'A subcategoria dela ' : "As {$filhas} subcategorias dela ").($categoria->categoria_pai_id === null
                ? ($um ? 'vira categoria principal.' : 'viram categorias principais.')
                : ($um ? 'passa' : 'passam').' para dentro de "'.Arvore::carregar()->nomeCompleto($categoria->categoria_pai_id).'".');
        }

        $frases[] = 'Não dá para desfazer; a exclusão fica na trilha de ações. Para só tirar da lista, desative.';

        return implode(' ', $frases);
    }

    /**
     * @return array<int, string>
     */
    private static function opcoesDeDestino(Categoria $categoria): array
    {
        return collect(Categoria::opcoesParaSelecao())->except($categoria->getKey())->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategorias::route('/'),
        ];
    }
}
