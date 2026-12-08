<?php

namespace App\Filament\Resources\Despesas\Pages;

use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\PlanilhaImportada;
use App\Planilhas\Campo;
use App\Planilhas\ImportadorDePlanilha;
use App\Planilhas\LeitorDePlanilha;
use App\Planilhas\ModeloDePlanilha;
use App\Planilhas\Planilha;
use App\Planilhas\Previa;
use App\Support\Arquivos;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Importar despesas de uma planilha, em três passos: enviar o arquivo, dizer
 * qual coluna é qual e conferir a prévia. Nada é gravado antes de "Importar".
 */
class ImportarDespesas extends Page
{
    protected static string $resource = DespesaResource::class;

    protected string $view = 'filament.resources.despesas.importar';

    protected static ?string $title = 'Importar planilha';

    protected static ?string $breadcrumb = 'Importar planilha';

    /** Onde a planilha guardada fica, no disco padrão. */
    public const DIRETORIO = 'planilhas';

    public ?array $dados = [];

    /** A planilha enviada, já guardada no disco padrão. */
    #[Locked]
    public ?string $arquivo = null;

    #[Locked]
    public ?string $nomeArquivo = null;

    /** @var list<string> */
    #[Locked]
    public array $cabecalhos = [];

    /** As colunas passaram pela conferência: a prévia pode ser mostrada. */
    #[Locked]
    public bool $previaPronta = false;

    /** Lida uma vez por requisição. */
    private ?Planilha $planilhaLida = null;

    private ?Previa $previaCalculada = null;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('importar', Despesa::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('modelo')
                ->label('Baixar planilha-modelo')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): BinaryFileResponse => response()
                    ->download((new ModeloDePlanilha)->gerar(), ModeloDePlanilha::NOME)
                    ->deleteFileAfterSend()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('Arquivo')
                        ->description('CSV ou Excel')
                        ->icon(Heroicon::OutlinedArrowUpTray)
                        ->schema([
                            Text::make('Uma despesa por linha, com os nomes das colunas na primeira linha. Use a planilha que vocês já têm ou a planilha-modelo (botão no alto da página). Nada é gravado antes da última etapa.'),
                            FileUpload::make('planilha')
                                ->label('Planilha')
                                ->helperText('Excel (.xlsx), LibreOffice (.ods) ou CSV, até 5 MB e '.LeitorDePlanilha::MAXIMO_DE_LINHAS.' linhas. Só a primeira aba é lida.')
                                ->acceptedFileTypes([
                                    'text/csv',
                                    'text/plain',
                                    'application/csv',
                                    'application/vnd.ms-excel',
                                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                    'application/vnd.oasis.opendocument.spreadsheet',
                                ])
                                ->maxSize(5 * 1024)
                                ->storeFiles(false)
                                ->required(),
                        ])
                        ->afterValidation(fn () => $this->receberArquivo()),
                    Step::make('Colunas')
                        ->description('Qual coluna é qual')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->schema([
                            Text::make('Já escolhemos as colunas cujos nomes reconhecemos. Confira e escolha as que faltam. Coluna em "Não importar" fica de fora.'),
                            View::make('filament.resources.despesas.importar-amostra')
                                ->viewData(fn (): array => ['planilha' => $this->arquivo ? $this->planilha() : null]),
                            Grid::make(['default' => 1, 'md' => 2])
                                ->schema(array_map(fn (Campo $campo): Select => Select::make('colunas.'.$campo->value)
                                    ->label($campo->rotulo())
                                    ->helperText($campo->ajuda())
                                    ->options(fn (): array => $this->cabecalhos)
                                    ->placeholder('Não importar')
                                    ->required($campo->obrigatorio()), Campo::cases())),
                            Section::make('Linhas sem categoria')
                                ->schema([
                                    Select::make('categoria_padrao')
                                        ->label('Categoria para as linhas sem categoria')
                                        ->helperText('Opcional. Sem ela, linha sem categoria fica de fora.')
                                        ->options(fn (): array => Categoria::opcoesParaSelecao())
                                        ->searchable(),
                                ])
                                ->compact(),
                        ])
                        ->afterValidation(fn () => $this->conferirPrevia()),
                    Step::make('Prévia')
                        ->description('Conferir e importar')
                        ->icon(Heroicon::OutlinedEye)
                        ->schema([
                            View::make('filament.resources.despesas.importar-previa')
                                ->viewData(fn (): array => ['previa' => $this->previaParaMostrar()]),
                        ]),
                ])
                    ->submitAction(new HtmlString(Blade::render(<<<'BLADE'
                        <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="importar">
                            Importar
                        </x-filament::button>
                    BLADE))),
            ])
            ->statePath('dados');
    }

    public function importar(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->arquivo === null) {
            return;
        }

        try {
            $registro = app(ImportadorDePlanilha::class)->importar(
                $this->planilha(),
                $this->mapeamento(),
                $this->categoriaPadrao(),
                auth()->user(),
                (string) $this->nomeArquivo,
                $this->arquivo,
            );
        } catch (OperacaoInvalida $erro) {
            Notification::make()->danger()->title('A planilha não foi importada')->body($erro->getMessage())->send();

            return;
        }

        $pagas = $registro->despesas_pagas > 0 ? " ({$registro->despesas_pagas} já pagas)" : '';

        Notification::make()
            ->success()
            ->title($registro->despesas_criadas === 1 ? '1 despesa importada' : "{$registro->despesas_criadas} despesas importadas")
            ->body("Despesas{$pagas}. Cadastros novos: {$registro->resumoDosCadastros()}."
                .($registro->linhas_ignoradas > 0 ? " {$registro->linhas_ignoradas} linha(s) ficaram de fora." : ''))
            ->persistent()
            ->send();

        $this->redirect(DespesaResource::getUrl('index', [
            'tab' => 'todas',
            'filters' => ['planilha_importada_id' => ['value' => $registro->id]],
        ]));
    }

    /**
     * As últimas planilhas importadas, para a lista no pé da página.
     *
     * @return Collection<int, PlanilhaImportada>
     */
    public function historico(): Collection
    {
        return PlanilhaImportada::query()->with('importador')->latest('id')->limit(10)->get();
    }

    public function linkDoArquivo(PlanilhaImportada $planilha): ?string
    {
        return $planilha->arquivo ? Arquivos::link($planilha->arquivo) : null;
    }

    public function linkDasDespesas(PlanilhaImportada $planilha): string
    {
        return DespesaResource::getUrl('index', [
            'tab' => 'todas',
            'filters' => ['planilha_importada_id' => ['value' => $planilha->id]],
        ]);
    }

    /**
     * Primeira etapa: guarda o arquivo e lê os cabeçalhos.
     */
    private function receberArquivo(): void
    {
        $envio = Arr::first(Arr::wrap(data_get($this->dados, 'planilha')));

        if (! $envio instanceof TemporaryUploadedFile) {
            throw new Halt;
        }

        $nome = $envio->getClientOriginalName();
        $extensao = strtolower($envio->getClientOriginalExtension());
        $caminho = self::DIRETORIO.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extensao;

        try {
            if (! in_array($extensao, LeitorDePlanilha::EXTENSOES, true)) {
                throw new OperacaoInvalida('Envie a planilha em Excel (.xlsx), LibreOffice (.ods) ou CSV.');
            }

            Storage::put($caminho, (string) $envio->get());
            $planilha = $this->lerDoDisco($caminho, $nome);
        } catch (OperacaoInvalida $erro) {
            Storage::delete($caminho);
            Notification::make()->danger()->title('Não deu para usar esta planilha')->body($erro->getMessage())->send();

            throw new Halt;
        }

        if ($this->arquivo !== null && $this->arquivo !== $caminho) {
            Storage::delete($this->arquivo);
        }

        $this->arquivo = $caminho;
        $this->previaPronta = false;
        $this->nomeArquivo = $nome;
        $this->cabecalhos = $planilha->cabecalhos;
        $this->planilhaLida = $planilha;

        data_set($this->dados, 'colunas', Campo::sugerirMapeamento($planilha->cabecalhos));
    }

    /**
     * Segunda etapa: confere se dá para montar a prévia.
     */
    private function conferirPrevia(): void
    {
        try {
            $this->previaCalculada = null;
            $this->previa();
            $this->previaPronta = true;
        } catch (OperacaoInvalida $erro) {
            Notification::make()->danger()->title('Confira as colunas')->body($erro->getMessage())->send();

            throw new Halt;
        }
    }

    /**
     * A prévia, se as colunas já foram conferidas. O assistente desenha todas as
     * etapas a cada requisição: voltar e mudar as colunas não pode quebrar a tela.
     */
    private function previaParaMostrar(): ?Previa
    {
        if (! $this->previaPronta || $this->arquivo === null) {
            return null;
        }

        try {
            return $this->previa();
        } catch (OperacaoInvalida) {
            return null;
        }
    }

    private function previa(): Previa
    {
        return $this->previaCalculada ??= app(ImportadorDePlanilha::class)->analisar(
            $this->planilha(),
            $this->mapeamento(),
            $this->categoriaPadrao(),
            auth()->user(),
        );
    }

    private function planilha(): Planilha
    {
        return $this->planilhaLida ??= $this->lerDoDisco((string) $this->arquivo, (string) $this->nomeArquivo);
    }

    private function lerDoDisco(string $caminho, string $nome): Planilha
    {
        $local = tempnam(sys_get_temp_dir(), 'planilha');

        try {
            file_put_contents($local, (string) Storage::get($caminho));

            return app(LeitorDePlanilha::class)->ler($local, $nome);
        } finally {
            @unlink($local);
        }
    }

    /**
     * @return array<string, ?int>
     */
    private function mapeamento(): array
    {
        $colunas = (array) data_get($this->dados, 'colunas', []);
        $mapeamento = [];

        foreach (Campo::cases() as $campo) {
            $indice = $colunas[$campo->value] ?? null;
            $mapeamento[$campo->value] = is_numeric($indice) && isset($this->cabecalhos[(int) $indice]) ? (int) $indice : null;
        }

        return $mapeamento;
    }

    private function categoriaPadrao(): ?int
    {
        $categoria = data_get($this->dados, 'categoria_padrao');

        return is_numeric($categoria) ? (int) $categoria : null;
    }
}
