<?php

namespace App\Filament\Resources\Despesas\Pages;

use App\Despesas\ContasDoMes;
use App\Filament\Resources\Categorias\CategoriaResource;
use App\Filament\Resources\Despesas\Actions\CancelarDespesaAction;
use App\Filament\Resources\Despesas\Actions\MoverDeMes;
use App\Filament\Resources\Despesas\Actions\RegistrarPagamentoAction;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Despesa;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * Tela principal de despesas: as contas que vencem no mês, com totais, abas
 * (todas, pendentes, atrasadas, pagas) e grupos por categoria. A lista
 * completa, com filtros e busca, fica em "Lista completa".
 */
class ContasDoMesPage extends Page
{
    protected static string $resource = DespesaResource::class;

    protected string $view = 'filament.resources.despesas.contas-do-mes';

    protected static ?string $title = 'Despesas';

    protected static ?string $breadcrumb = 'Contas do mês';

    /** "2026-12"; vazio é o mês atual. */
    #[Url]
    public string $mes = '';

    #[Url]
    public string $filtro = ContasDoMes::TODAS;

    /** Ids das contas marcadas para mover de mês (texto, como vêm das caixas de seleção). */
    public array $selecionadas = [];

    private ?ContasDoMes $contasCarregadas = null;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Despesa::class) ?? false;
    }

    public function mount(): void
    {
        if (! in_array($this->filtro, ContasDoMes::FILTROS, true)) {
            $this->filtro = ContasDoMes::TODAS;
        }
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.despesas.contas-do-mes-cabecalho');
    }

    public function contas(): ContasDoMes
    {
        return $this->contasCarregadas ??= ContasDoMes::doTexto($this->mes);
    }

    // Navegação

    public function irParaMes(string $mes): void
    {
        $this->mes = ContasDoMes::doTexto($mes)->mes->format('Y-m');
        $this->contasCarregadas = null;
        $this->selecionadas = [];
    }

    public function mesAnterior(): void
    {
        $this->irParaMes($this->contas()->mes->subMonth()->format('Y-m'));
    }

    public function proximoMes(): void
    {
        $this->irParaMes($this->contas()->mes->addMonth()->format('Y-m'));
    }

    public function mesAtual(): void
    {
        $this->irParaMes(CarbonImmutable::today()->format('Y-m'));
    }

    public function filtrar(string $filtro): void
    {
        $this->filtro = in_array($filtro, ContasDoMes::FILTROS, true) ? $filtro : ContasDoMes::TODAS;
        // Uma conta marcada que some da aba não pode ser movida sem a pessoa ver.
        $this->selecionadas = [];
    }

    // Seleção

    /**
     * A caixa do cabeçalho de uma categoria: marca todas as contas dela que podem
     * mudar de mês ou, se já estão todas marcadas, desmarca.
     *
     * @param  list<int|string>  $ids
     */
    public function selecionarGrupo(array $ids): void
    {
        $ids = array_map('strval', $ids);

        $this->selecionadas = array_diff($ids, $this->selecionadas) === []
            ? array_values(array_diff($this->selecionadas, $ids))
            : array_values(array_unique([...$this->selecionadas, ...$ids]));
    }

    public function limparSelecao(): void
    {
        $this->selecionadas = [];
    }

    /**
     * Quantas e quanto somam as contas marcadas, para a barra de baixo.
     *
     * @return array{quantidade: int, centavos: int}
     */
    public function resumoDaSelecao(): array
    {
        $despesas = $this->despesasSelecionadas();

        return [
            'quantidade' => $despesas->count(),
            'centavos' => (int) $despesas->sum(fn (Despesa $despesa): int => ContasDoMes::valorExibido($despesa) ?? 0),
        ];
    }

    /**
     * @return Collection<int, Despesa>
     */
    private function despesasSelecionadas(): Collection
    {
        return $this->selecionadas === []
            ? new Collection
            : Despesa::query()->with('pagamentoValido')->whereKey($this->selecionadas)->orderBy('vencimento')->get();
    }

    /**
     * Recalcula depois de pagar ou cancelar pela tela.
     */
    #[On('pagamentos-alterados')]
    public function recarregar(): void
    {
        $this->contasCarregadas = null;
    }

    // Ações

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lista')
                ->label('Lista completa')
                ->icon(Heroicon::OutlinedQueueList)
                ->color('gray')
                ->url(fn (): string => DespesaResource::getUrl('lista')),
            Action::make('importar')
                ->label('Importar planilha')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(fn (): string => DespesaResource::getUrl('importar'))
                ->visible(fn (): bool => ImportarDespesas::canAccess()),
            Action::make('nova')
                ->label('Despesa')
                ->icon(Heroicon::OutlinedPlus)
                ->url(fn (): string => DespesaResource::getUrl('create'))
                ->visible(fn (): bool => DespesaResource::canCreate()),
        ];
    }

    /**
     * O círculo da linha: abre o mesmo formulário de pagamento da despesa.
     */
    public function registrarPagamentoAction(): Action
    {
        return RegistrarPagamentoAction::make()
            ->record(fn (array $arguments): ?Despesa => Despesa::find($arguments['despesa'] ?? null));
    }

    /**
     * Botão da barra que aparece com contas marcadas.
     */
    public function moverDeMesAction(): Action
    {
        return Action::make('moverDeMes')
            ->label('Mover para outro mês')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->modalHeading(fn (): string => count($this->selecionadas) === 1
                ? 'Mover 1 conta para outro mês'
                : 'Mover '.count($this->selecionadas).' contas para outro mês')
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel('Mover')
            ->schema(MoverDeMes::campos(fn (): CarbonImmutable => $this->contas()->mes))
            ->visible(fn (): bool => auth()->user()?->can('despesas.editar') ?? false)
            ->disabled(fn (): bool => $this->selecionadas === [])
            ->action(function (array $data): void {
                MoverDeMes::executar($this->despesasSelecionadas(), $data['mes']);
                $this->selecionadas = [];
                $this->recarregar();
            });
    }

    public function cancelarAction(): Action
    {
        return CancelarDespesaAction::make()
            ->record(fn (array $arguments): ?Despesa => Despesa::find($arguments['despesa'] ?? null))
            ->after(fn () => $this->recarregar());
    }

    // Para a tela

    public function linkDaDespesa(Despesa $despesa): string
    {
        return auth()->user()->can('update', $despesa)
            ? DespesaResource::getUrl('edit', ['record' => $despesa])
            : DespesaResource::getUrl('view', ['record' => $despesa]);
    }

    public function linkNovaCategoria(): ?string
    {
        return CategoriaResource::canCreate() ? CategoriaResource::getUrl('index', ['action' => 'create']) : null;
    }

    public function linkDasAtrasadas(): string
    {
        return DespesaResource::getUrl('lista', ['tab' => 'atrasadas']);
    }
}
