<?php

namespace App\Filament\Resources\Fornecedores;

use App\Filament\Concerns\RotulosEmPortugues;
use App\Filament\Resources\Fornecedores\Pages\ManageFornecedores;
use App\Models\Fornecedor;
use BackedEnum;
use Filament\Actions\EditAction;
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

class FornecedorResource extends Resource
{
    use RotulosEmPortugues;

    protected static ?string $model = Fornecedor::class;

    protected static ?string $slug = 'fornecedores';

    // Tela nova em routes/web.php; esta fica para o \"+\" dos formulários antigos e links antigos.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'fornecedor';

    protected static ?string $pluralModelLabel = 'fornecedores';

    protected static ?string $recordTitleAttribute = 'nome';

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nome')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                TextInput::make('documento')
                    ->label('CNPJ ou CPF')
                    ->maxLength(20),
                TextInput::make('email')
                    ->label('E-mail')
                    ->email()
                    ->maxLength(255),
                TextInput::make('telefone')
                    ->label('Telefone')
                    ->tel()
                    ->maxLength(30),
                Textarea::make('observacoes')
                    ->label('Observações')
                    ->columnSpanFull(),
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
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('documento')
                    ->label('CNPJ ou CPF')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->placeholder('—'),
                TextColumn::make('telefone')
                    ->label('Telefone')
                    ->placeholder('—'),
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
            'index' => ManageFornecedores::route('/'),
        ];
    }
}
