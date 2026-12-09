<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Exceptions\OperacaoInvalida;
use App\Filament\Campos\CadastroRapido;
use App\Filament\Campos\CampoValor;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Support\Arquivos;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

final class RegistrarPagamentoAction
{
    public static function make(): Action
    {
        return Action::make('registrarPagamento')
            ->label('Registrar pagamento')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize('registrarPagamento')
            ->modalHeading(fn (Despesa $record): string => 'Registrar pagamento: '.$record->descricao)
            ->modalSubmitActionLabel('Registrar')
            ->fillForm(fn (Despesa $record): array => [
                'pago_em' => today()->toDateString(),
                'valor_centavos' => $record->valor_centavos,
            ])
            ->schema([
                DatePicker::make('pago_em')
                    ->label('Data do pagamento')
                    ->maxDate(today())
                    ->required(),
                CampoValor::make('valor_centavos')
                    ->label('Valor pago')
                    ->helperText('Já vem com o valor da despesa; ajuste se houve juros ou desconto.')
                    ->required(),
                CadastroRapido::contaDePagamento(Select::make('conta_pagamento_id')
                    ->label('Pago com')
                    ->options(fn (): array => ContaPagamento::query()->ativas()->orderBy('nome')->pluck('nome', 'id')->all())
                    ->searchable()),
                FileUpload::make('comprovante')
                    ->label('Comprovante')
                    ->disk(fn (): string => config('filament.default_filesystem_disk'))
                    ->directory(Arquivos::DIRETORIO_COMPROVANTES)
                    ->visibility('private')
                    ->storeFileNamesIn('nome_comprovante')
                    ->acceptedFileTypes(Arquivos::TIPOS_ACEITOS)
                    ->maxSize(Arquivos::TAMANHO_MAXIMO)
                    ->required(),
                Textarea::make('observacoes')
                    ->label('Observações')
                    ->rows(2),
            ])
            ->action(function (Despesa $record, array $data, Action $action): void {
                try {
                    $record->registrarPagamento($data);
                } catch (OperacaoInvalida $erro) {
                    Notification::make()->title($erro->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Pagamento registrado')->success()->send();
            })
            // Atualiza o histórico de pagamentos, que é outro componente na mesma página.
            ->after(fn (Component $livewire) => $livewire->dispatch('pagamentos-alterados'));
    }
}
