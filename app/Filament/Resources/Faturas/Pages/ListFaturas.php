<?php

namespace App\Filament\Resources\Faturas\Pages;

use App\Enums\SituacaoFatura;
use App\Exceptions\OperacaoInvalida;
use App\Faturas\ReceptorDeFaturas;
use App\Filament\Resources\Faturas\FaturaRecebidaResource;
use App\Integracoes\FalhaNaIntegracao;
use App\Integracoes\GoogleDrive\GoogleDrive;
use App\Models\FaturaRecebida;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListFaturas extends ListRecords
{
    protected static string $resource = FaturaRecebidaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buscarAgora')
                ->label('Buscar no Drive agora')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->authorize(fn (): bool => auth()->user()->can('buscar', FaturaRecebida::class))
                ->action(function (ReceptorDeFaturas $receptor): void {
                    try {
                        $resultado = $receptor->buscarNoDrive();
                    } catch (OperacaoInvalida|FalhaNaIntegracao $erro) {
                        Notification::make()->title('Não foi possível buscar')->body($erro->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    // Sem novidade ou com erro, o aviso fica na tela até ser lido: a explicação está no texto.
                    $atencao = $resultado['novas'] === 0 || $resultado['erros'] !== [];
                    $linhas = [
                        $resultado['novas'] === 0 ? ReceptorDeFaturas::descrever($resultado) : GoogleDrive::descreverIgnorados($resultado),
                        ...$resultado['erros'],
                    ];

                    $aviso = Notification::make()
                        ->title($resultado['novas'] === 0 ? 'Nenhuma fatura nova' : "Faturas novas: {$resultado['novas']}")
                        ->body(implode("\n", array_filter($linhas)) ?: null)
                        ->status($atencao ? 'warning' : 'success');

                    ($atencao ? $aviso->persistent() : $aviso)->send();
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'pendentes' => Tab::make('Para conferir')
                ->modifyQueryUsing(fn (Builder $query) => $query->pendentes())
                ->badge(fn (): ?int => FaturaRecebida::query()->pendentes()->count() ?: null)
                ->badgeColor('warning'),
            'lancadas' => Tab::make('Lançadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('situacao', SituacaoFatura::Lancada)),
            'descartadas' => Tab::make('Descartadas')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('situacao', SituacaoFatura::Descartada)),
            'todas' => Tab::make('Todas'),
        ];
    }
}
