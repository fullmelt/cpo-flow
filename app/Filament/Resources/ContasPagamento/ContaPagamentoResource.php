<?php

namespace App\Filament\Resources\ContasPagamento;

use App\Enums\TipoContaPagamento;
use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\ContasPagamento\Pages\ManageContasPagamento;
use App\Models\ContaPagamento;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

class ContaPagamentoResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = ContaPagamento::class;

    protected static ?string $slug = 'contas-de-pagamento';

    // Tela nova em routes/web.php; esta fica para o \"+\" dos formulários antigos e links antigos.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'conta de pagamento';

    protected static ?string $pluralModelLabel = 'contas de pagamento';

    protected static ?string $recordTitleAttribute = 'nome';

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nome')
                    ->label('Nome')
                    ->placeholder('Ex.: Itaú conta corrente, Cartão corporativo')
                    ->required()
                    ->maxLength(255),
                Select::make('tipo')
                    ->label('Tipo')
                    ->options(TipoContaPagamento::opcoes())
                    ->required(),
                Textarea::make('observacoes')
                    ->label('Observações')
                    ->columnSpanFull(),
                Toggle::make('ativo')
                    ->label('Ativa')
                    ->helperText('Inativa não aparece para novos pagamentos.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nome')
            ->columns([
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->formatStateUsing(fn (TipoContaPagamento $state): string => $state->rotulo()),
                IconColumn::make('ativo')
                    ->label('Ativa')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativa'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContasPagamento::route('/'),
        ];
    }
}
