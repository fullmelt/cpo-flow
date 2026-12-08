<?php

namespace App\Filament\Resources\Faturas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Filament\Campos\CampoValor;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

final class CriarDespesaDaFaturaAction
{
    public static function make(): Action
    {
        return Action::make('criarDespesa')
            ->label('Criar despesa')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->color('primary')
            ->authorize('conferir')
            ->modalHeading('Criar uma despesa nova com esta fatura')
            ->modalDescription('Use quando não existe uma despesa esperando esta fatura. O PDF vira anexo da despesa criada.')
            ->modalSubmitActionLabel('Criar despesa')
            ->fillForm(fn (FaturaRecebida $record): array => [
                'descricao' => trim(($record->fornecedor?->nome ?? $record->fornecedor_nome ?? 'Fatura').' '.($record->competencia ? '('.$record->competencia->format('m/Y').')' : '')),
                'fornecedor_id' => $record->fornecedor_id,
                'valor_centavos' => $record->valor_centavos,
                'vencimento' => $record->vencimento?->toDateString(),
                'competencia' => $record->competencia?->toDateString(),
            ])
            ->schema([
                TextInput::make('descricao')
                    ->label('Descrição')
                    ->required()
                    ->maxLength(255),
                Grid::make(2)->schema([
                    Select::make('fornecedor_id')
                        ->label('Fornecedor')
                        ->options(fn (): array => Fornecedor::query()->ativos()->orderBy('nome')->pluck('nome', 'id')->all())
                        ->searchable(),
                    Select::make('categoria_id')
                        ->label('Categoria')
                        ->options(fn (): array => Categoria::opcoesParaSelecao())
                        ->searchable()
                        ->required(),
                    Select::make('centro_custo_id')
                        ->label('Centro de custo')
                        ->options(fn (): array => CentroCusto::query()->where('ativo', true)->orderBy('nome')->get()
                            ->mapWithKeys(fn (CentroCusto $centro): array => [$centro->id => $centro->rotulo()])->all())
                        ->searchable(),
                    CampoValor::make('valor_centavos')
                        ->label('Valor')
                        ->required(),
                    DatePicker::make('vencimento')
                        ->label('Vencimento')
                        ->required(),
                    DatePicker::make('competencia')
                        ->label('Competência')
                        ->displayFormat('m/Y')
                        ->helperText('Em branco, usa o mês do vencimento.'),
                ]),
            ])
            ->action(function (FaturaRecebida $record, array $data, Action $action): void {
                try {
                    $despesa = $record->criarDespesa($data, auth()->id());
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Despesa criada')->success()->send();

                $action->redirect(DespesaResource::getUrl('view', ['record' => $despesa]));
            });
    }
}
