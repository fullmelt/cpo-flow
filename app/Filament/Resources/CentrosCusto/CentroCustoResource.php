<?php

namespace App\Filament\Resources\CentrosCusto;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\CentrosCusto\Pages\ManageCentrosCusto;
use App\Models\CentroCusto;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class CentroCustoResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = CentroCusto::class;

    protected static ?string $slug = 'centros-de-custo';

    // Tela nova em routes/web.php; esta fica para o \"+\" dos formulários antigos e links antigos.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'centro de custo';

    protected static ?string $pluralModelLabel = 'centros de custo';

    protected static ?string $recordTitleAttribute = 'nome';

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('codigo')
                    ->label('Código')
                    ->unique(ignoreRecord: true)
                    ->maxLength(30),
                TextInput::make('nome')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                Toggle::make('ativo')
                    ->label('Ativo')
                    ->helperText('Inativo não aparece para novas despesas.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nome')
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('ativo')
                    ->label('Ativo')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCentrosCusto::route('/'),
        ];
    }
}
