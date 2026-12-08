<?php

namespace App\Filament\Resources\Perfis\Pages;

use App\Aprovacao\RegrasDeAprovacao;
use App\Filament\Campos\CampoValor;
use App\Filament\Resources\Perfis\PerfilResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ListPerfis extends ListRecords
{
    protected static string $resource = PerfilResource::class;

    protected static ?string $title = 'Perfis e permissões';

    protected function getHeaderActions(): array
    {
        return [
            $this->regrasDeAprovacao(),
            CreateAction::make()->label('Novo perfil'),
        ];
    }

    /**
     * Quando uma despesa precisa de aprovação. Quem aprova é quem tem a permissão "Aprovar despesas".
     */
    private function regrasDeAprovacao(): Action
    {
        return Action::make('regrasDeAprovacao')
            ->label('Aprovação de despesas')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('usuarios.gerenciar') ?? false)
            ->modalHeading('Aprovação de despesas')
            ->modalDescription('Despesas que precisam de aprovação só podem ser pagas depois de aprovadas por quem tem a permissão "Aprovar despesas". Quem lançou a despesa não pode aprová-la.')
            ->modalSubmitActionLabel('Salvar')
            ->fillForm(function (): array {
                $regras = RegrasDeAprovacao::atuais();

                return [
                    'exigir' => $regras->exigir,
                    'a_partir_de_centavos' => $regras->aPartirDeCentavos,
                    'incluir_recorrencias' => $regras->incluirRecorrencias,
                ];
            })
            ->schema([
                Toggle::make('exigir')
                    ->label('Exigir aprovação antes do pagamento')
                    ->live(),
                CampoValor::make('a_partir_de_centavos', aceitaZero: true)
                    ->label('Para despesas a partir de')
                    ->helperText('Use 0,00 para exigir aprovação de todas as despesas.')
                    ->required(fn (Get $get): bool => (bool) $get('exigir'))
                    ->visible(fn (Get $get): bool => (bool) $get('exigir')),
                Toggle::make('incluir_recorrencias')
                    ->label('Incluir as despesas geradas por recorrências')
                    ->helperText('Desligado, as contas recorrentes (aluguel, assinaturas) seguem sem aprovação a cada mês.')
                    ->visible(fn (Get $get): bool => (bool) $get('exigir')),
            ])
            ->action(function (array $data): void {
                $liberadas = (new RegrasDeAprovacao(
                    exigir: (bool) $data['exigir'],
                    aPartirDeCentavos: (int) ($data['a_partir_de_centavos'] ?? 0),
                    incluirRecorrencias: (bool) ($data['incluir_recorrencias'] ?? false),
                ))->salvar();

                Notification::make()
                    ->title('Regras de aprovação salvas')
                    ->body($liberadas > 0
                        ? "{$liberadas} despesa(s) que esperavam aprovação foram liberadas, porque deixaram de precisar dela."
                        : 'Valem para as despesas lançadas ou editadas daqui em diante.')
                    ->success()
                    ->send();
            });
    }
}
