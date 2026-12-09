<?php

namespace App\Filament\Resources\Despesas\Schemas;

use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Filament\Campos\CadastroRapido;
use App\Filament\Campos\CampoCategoria;
use App\Filament\Campos\CampoValor;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Support\Arquivos;
use App\Support\Dinheiro;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class DespesaForm
{
    private static function ajudaDoValor(): string
    {
        $ajuda = 'Se ainda não sabe o valor, deixe em branco: a despesa fica "aguardando valor".';
        $regras = RegrasDeAprovacao::atuais();

        if (! $regras->exigir) {
            return $ajuda;
        }

        return $ajuda.($regras->aPartirDeCentavos > 0
            ? ' A partir de '.Dinheiro::formatar($regras->aPartirDeCentavos).', precisa de aprovação antes do pagamento.'
            : ' Toda despesa precisa de aprovação antes do pagamento.');
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Callout::make('Despesa recusada')
                    ->description(fn (?Despesa $record): string => 'Motivo: '.$record?->motivo_recusa.' Ao salvar com as correções, ela volta para aprovação.')
                    ->danger()
                    ->columnSpanFull()
                    ->visible(fn (?Despesa $record): bool => $record?->aprovacao === SituacaoAprovacao::Recusada),
                Section::make('Despesa')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('descricao')
                            ->label('Descrição')
                            ->placeholder('Ex.: Aluguel da sede, licenças do CloudTalk')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(CampoCategoria::sugerir())
                            ->columnSpanFull(),
                        CadastroRapido::fornecedor(Select::make('fornecedor_id')
                            ->label('Fornecedor')
                            // Cadastros inativos não aparecem, a não ser o que a despesa já usa.
                            ->relationship(
                                'fornecedor',
                                'nome',
                                fn (Builder $query, ?Despesa $record) => $query
                                    ->where(fn (Builder $q) => $q->where('ativo', true)->orWhere('id', $record?->fornecedor_id))
                                    ->orderBy('nome'),
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(CampoCategoria::sugerir())),
                        CampoCategoria::make(fn (?Despesa $record): array => Categoria::opcoesParaSelecao($record?->categoria_id)),
                        CadastroRapido::centroDeCusto(Select::make('centro_custo_id')
                            ->label('Centro de custo')
                            ->relationship(
                                'centroCusto',
                                'nome',
                                fn (Builder $query, ?Despesa $record) => $query
                                    ->where(fn (Builder $q) => $q->where('ativo', true)->orWhere('id', $record?->centro_custo_id))
                                    ->orderBy('nome'),
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record): string => $record->rotulo())
                            ->searchable(['codigo', 'nome'])
                            ->preload()),
                        TextInput::make('numero_documento')
                            ->label('Nº do documento')
                            ->placeholder('Nota fiscal, boleto, fatura')
                            ->maxLength(60),
                        CampoCategoria::marcador(),
                    ]),
                Section::make('Valor e datas')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        CampoValor::make('valor_centavos')
                            ->label('Valor')
                            ->helperText(fn (): string => self::ajudaDoValor()),
                        DatePicker::make('vencimento')
                            ->label('Vencimento')
                            ->required(),
                        DatePicker::make('competencia')
                            ->label('Competência')
                            ->displayFormat('m/Y')
                            ->helperText('Mês a que a despesa se refere. Em branco, usa o mês do vencimento.'),
                    ]),
                Section::make('Observações e anexos')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('observacoes')
                            ->label('Observações')
                            ->rows(3),
                        FileUpload::make('anexos')
                            ->label('Anexos')
                            ->helperText('Nota fiscal, boleto, contrato. PDF, imagem, XML ou planilha, até 10 MB cada.')
                            ->multiple()
                            ->disk(fn (): string => config('filament.default_filesystem_disk'))
                            ->directory(Arquivos::DIRETORIO_ANEXOS)
                            ->visibility('private')
                            ->storeFileNamesIn('nomes_anexos')
                            ->acceptedFileTypes(Arquivos::TIPOS_ACEITOS)
                            ->maxSize(Arquivos::TAMANHO_MAXIMO)
                            ->downloadable()
                            ->openable(),
                    ]),
            ]);
    }
}
