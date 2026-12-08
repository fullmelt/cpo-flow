<?php

namespace App\Filament\Resources\Integracoes\Pages;

use App\Filament\Resources\Integracoes\IntegracaoResource;
use App\Integracoes\FalhaNaIntegracao;
use App\Models\Integracao;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Integracao $record
 */
class EditIntegracao extends EditRecord
{
    protected static string $resource = IntegracaoResource::class;

    public function getTitle(): string
    {
        return 'Configurar '.$this->record->conector()->nome();
    }

    public function getBreadcrumb(): string
    {
        return 'Configurar';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testarConexao')
                ->label('Testar conexão')
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->disabled(fn (): bool => ! $this->record->estaConfigurada())
                ->tooltip(fn (): ?string => $this->record->estaConfigurada() ? null : 'Salve as credenciais primeiro.')
                ->action(function (): void {
                    try {
                        $mensagem = $this->record->conector()->testarConexao($this->record);
                        Notification::make()->title($mensagem)->success()->send();
                    } catch (FalhaNaIntegracao $falha) {
                        Notification::make()->title($falha->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }

    /**
     * Credenciais nunca voltam para a tela.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['credenciais']);
        $data['credenciais_novas'] = [];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Integracao $record */
        $record->ativa = (bool) ($data['ativa'] ?? false);
        $record->configuracao = $data['configuracao'] ?? [];
        $record->atualizarCredenciais($data['credenciais_novas'] ?? []);

        if ($record->ativa && ! $record->estaConfigurada()) {
            Notification::make()
                ->title('Informe as credenciais antes de ativar.')
                ->danger()
                ->send();

            $record->refresh();
            $this->halt();
        }

        $record->save();

        return $record;
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }

    protected function afterSave(): void
    {
        // Esvazia os campos de credencial depois de salvar.
        $this->form->fill($this->mutateFormDataBeforeFill($this->record->attributesToArray()));
    }
}
