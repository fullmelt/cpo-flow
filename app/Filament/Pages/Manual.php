<?php

namespace App\Filament\Pages;

use App\Manual\Manual as Conteudo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * O manual de utilização, para qualquer pessoa com acesso ao sistema.
 */
class Manual extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Ajuda';

    protected static ?string $navigationLabel = 'Manual';

    protected static ?string $slug = 'manual';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.manual';

    #[Url]
    public ?string $capitulo = null;

    public function getTitle(): string|Htmlable
    {
        return 'Manual de utilização';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Baixar PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(asset(Conteudo::PDF), shouldOpenInNewTab: true)
                ->visible(Conteudo::temPdf()),
        ];
    }

    protected function getViewData(): array
    {
        $atual = Conteudo::capitulo($this->capitulo);

        return [
            'capitulos' => Conteudo::capitulos(),
            'atual' => $atual,
            'html' => $atual ? Conteudo::html($atual['markdown']) : '',
        ];
    }
}
