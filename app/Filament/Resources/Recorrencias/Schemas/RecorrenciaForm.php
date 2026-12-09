<?php

namespace App\Filament\Resources\Recorrencias\Schemas;

use App\Enums\TipoValorRecorrencia;
use App\Filament\Campos\CadastroRapido;
use App\Filament\Campos\CampoCategoria;
use App\Filament\Campos\CampoValor;
use App\Integracoes\Conectores;
use App\Models\Categoria;
use App\Models\Recorrencia;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class RecorrenciaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Despesa')
                    ->description('Estes dados vão para cada despesa gerada.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('descricao')
                            ->label('Descrição')
                            ->placeholder('Ex.: Aluguel da sede, CloudTalk')
                            ->helperText('Cada despesa recebe o mês no fim: "Aluguel da sede (12/2026)".')
                            ->required()
                            ->maxLength(200)
                            ->live(onBlur: true)
                            ->afterStateUpdated(CampoCategoria::sugerir())
                            ->columnSpanFull(),
                        CadastroRapido::fornecedor(Select::make('fornecedor_id')
                            ->label('Fornecedor')
                            ->relationship(
                                'fornecedor',
                                'nome',
                                fn (Builder $query, ?Recorrencia $record) => $query
                                    ->where(fn (Builder $q) => $q->where('ativo', true)->orWhere('id', $record?->fornecedor_id))
                                    ->orderBy('nome'),
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(CampoCategoria::sugerir())),
                        CampoCategoria::make(fn (?Recorrencia $record): array => Categoria::opcoesParaSelecao($record?->categoria_id)),
                        CadastroRapido::centroDeCusto(Select::make('centro_custo_id')
                            ->label('Centro de custo')
                            ->relationship(
                                'centroCusto',
                                'nome',
                                fn (Builder $query, ?Recorrencia $record) => $query
                                    ->where(fn (Builder $q) => $q->where('ativo', true)->orWhere('id', $record?->centro_custo_id))
                                    ->orderBy('nome'),
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record): string => $record->rotulo())
                            ->searchable(['codigo', 'nome'])
                            ->preload()),
                        Textarea::make('observacoes')
                            ->label('Observações')
                            ->rows(2)
                            ->columnSpanFull(),
                        CampoCategoria::marcador(),
                    ]),
                Section::make('Valor')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Radio::make('tipo_valor')
                            ->label('O valor é')
                            ->options(TipoValorRecorrencia::opcoes())
                            ->descriptions([
                                TipoValorRecorrencia::Fixo->value => 'O mesmo todo mês.',
                                TipoValorRecorrencia::Variavel->value => 'A despesa nasce "aguardando valor" e alguém digita quando a conta chegar.',
                                TipoValorRecorrencia::Integracao->value => 'A despesa nasce "aguardando valor" e o sistema busca o valor depois que o mês fecha.',
                            ])
                            ->default(TipoValorRecorrencia::Fixo->value)
                            ->live()
                            ->required(),
                        CampoValor::make('valor_centavos')
                            ->label('Valor mensal')
                            ->visible(fn (Get $get): bool => self::tipo($get) === TipoValorRecorrencia::Fixo)
                            ->required(fn (Get $get): bool => self::tipo($get) === TipoValorRecorrencia::Fixo),
                        Select::make('integracao')
                            ->label('Integração')
                            ->options(Conectores::opcoes())
                            ->visible(fn (Get $get): bool => self::tipo($get) === TipoValorRecorrencia::Integracao)
                            ->required(fn (Get $get): bool => self::tipo($get) === TipoValorRecorrencia::Integracao),
                    ]),
                Section::make('Quando')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('dia_vencimento')
                            ->label('Dia do vencimento')
                            ->helperText('Em meses mais curtos, vira o último dia.')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(31)
                            ->required(),
                        Select::make('meses_apos_competencia')
                            ->label('Vence')
                            ->options([0 => 'No próprio mês', 1 => 'No mês seguinte'])
                            ->helperText('Conta de consumo (ex.: CloudTalk de novembro) costuma vencer no mês seguinte.')
                            ->default(0)
                            ->selectablePlaceholder(false)
                            ->required(),
                        DatePicker::make('inicio')
                            ->label('Primeiro mês')
                            ->displayFormat('m/Y')
                            ->default(today()->startOfMonth())
                            ->required(),
                        DatePicker::make('fim')
                            ->label('Último mês')
                            ->displayFormat('m/Y')
                            ->helperText('Em branco: sem fim.')
                            ->afterOrEqual('inicio'),
                        Toggle::make('ativa')
                            ->label('Ativa')
                            ->helperText('Inativa não gera novas despesas; as já geradas continuam.')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function tipo(Get $get): ?TipoValorRecorrencia
    {
        $valor = $get('tipo_valor');

        return $valor instanceof TipoValorRecorrencia ? $valor : TipoValorRecorrencia::tryFrom((string) $valor);
    }
}
