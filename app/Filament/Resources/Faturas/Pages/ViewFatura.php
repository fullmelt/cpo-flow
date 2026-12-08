<?php

namespace App\Filament\Resources\Faturas\Pages;

use App\Filament\Resources\Faturas\Actions\CriarDespesaDaFaturaAction;
use App\Filament\Resources\Faturas\Actions\DescartarFaturaAction;
use App\Filament\Resources\Faturas\Actions\LancarEmDespesaAction;
use App\Filament\Resources\Faturas\Actions\LerDeNovoAction;
use App\Filament\Resources\Faturas\FaturaRecebidaResource;
use App\Models\FaturaRecebida;
use App\Support\Arquivos;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property FaturaRecebida $record
 */
class ViewFatura extends ViewRecord
{
    protected static string $resource = FaturaRecebidaResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->nome_arquivo;
    }

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->situacao->pendente() ? 'Conferir' : 'Ver';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('abrirPdf')
                ->label('Abrir PDF')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->url(fn (FaturaRecebida $record): ?string => $record->caminho ? Arquivos::link($record->caminho) : null)
                ->openUrlInNewTab()
                ->visible(fn (FaturaRecebida $record): bool => $record->caminho !== null),
            LancarEmDespesaAction::make(),
            CriarDespesaDaFaturaAction::make(),
            ActionGroup::make([
                LerDeNovoAction::make(),
                DescartarFaturaAction::make(),
            ]),
        ];
    }
}
