<?php

namespace App\Filament\Resources\Perfis\Pages;

use App\Filament\Resources\Perfis\PerfilResource;
use App\Models\Perfil;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Perfil $record
 */
class EditPerfil extends EditRecord
{
    protected static string $resource = PerfilResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('O perfil sai da lista. Só dá para excluir perfil que ninguém usa.'),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['permissoes'] = $this->record->nomesDasPermissoes();

        return $data;
    }

    protected function beforeSave(): void
    {
        // Evita que alguém tire de si mesmo o acesso a esta tela.
        $proprioPerfil = auth()->user()?->hasRole($this->record->name);

        if ($proprioPerfil && ! in_array('usuarios.gerenciar', $this->data['permissoes'] ?? [], true)) {
            Notification::make()
                ->title('Você usa este perfil')
                ->body('Tirar "Gerenciar usuários e perfis" tiraria o seu próprio acesso a esta tela. Peça a outro administrador.')
                ->danger()
                ->send();

            $this->halt();
        }
    }

    protected function afterSave(): void
    {
        $this->record->definirPermissoes(array_values($this->data['permissoes'] ?? []));
    }
}
