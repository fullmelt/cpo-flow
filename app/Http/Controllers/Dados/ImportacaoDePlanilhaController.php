<?php

namespace App\Http\Controllers\Dados;

use App\Exceptions\OperacaoInvalida;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\PlanilhaImportada;
use App\Planilhas\Cadastros;
use App\Planilhas\Campo;
use App\Planilhas\ImportadorDePlanilha;
use App\Planilhas\LeitorDePlanilha;
use App\Planilhas\LinhaDaPlanilha;
use App\Planilhas\ModeloDePlanilha;
use App\Planilhas\Planilha;
use App\Planilhas\Previa;
use App\Planilhas\Valores;
use App\Support\Arquivos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Importar despesas de uma planilha, em três passos: enviar o arquivo, dizer qual
 * coluna é qual e conferir a prévia. Nada é gravado antes de "Importar"; a análise
 * e a gravação são do ImportadorDePlanilha.
 *
 * O arquivo enviado fica no disco padrão e o caminho só na sessão: a tela recebe
 * um código (token) e nunca o caminho.
 */
class ImportacaoDePlanilhaController extends Controller
{
    /** Onde a planilha guardada fica, no disco padrão. */
    public const DIRETORIO = 'planilhas';

    /** Chave da sessão com a planilha enviada e ainda não importada. */
    private const SESSAO = 'planilha_em_importacao';

    private const HISTORICO = 10;

    private const LINHAS_NA_PREVIA = 20;

    private const LINHAS_NAS_LISTAS = 200;

    public function index(): JsonResponse
    {
        $this->authorize('importar', Despesa::class);

        return response()->json([
            'campos' => array_map(fn (Campo $campo): array => [
                'valor' => $campo->value,
                'rotulo' => $campo->rotulo(),
                'ajuda' => $campo->ajuda(),
                'obrigatorio' => $campo->obrigatorio(),
            ], Campo::cases()),
            'categorias' => collect(Categoria::opcoesParaSelecao())
                ->map(fn (string $nome, int $id): array => ['id' => $id, 'nome' => $nome])
                ->values(),
            'historico' => PlanilhaImportada::query()
                ->with('importador')
                ->latest('id')
                ->limit(self::HISTORICO)
                ->get()
                ->map(fn (PlanilhaImportada $planilha): array => $this->registro($planilha))
                ->values(),
            'maximoDeLinhas' => LeitorDePlanilha::MAXIMO_DE_LINHAS,
        ]);
    }

    public function modelo(): BinaryFileResponse
    {
        $this->authorize('importar', Despesa::class);

        return response()
            ->download((new ModeloDePlanilha)->gerar(), ModeloDePlanilha::NOME)
            ->deleteFileAfterSend();
    }

    /**
     * Primeiro passo: guarda o arquivo, lê os cabeçalhos e sugere as colunas.
     */
    public function arquivo(Request $request): JsonResponse
    {
        $this->authorize('importar', Despesa::class);

        $envio = $request->validate(
            ['planilha' => ['required', 'file', 'max:5120']],
            [
                'planilha.required' => 'Escolha a planilha.',
                'planilha.file' => 'Escolha a planilha.',
                'planilha.uploaded' => 'Não deu para enviar o arquivo. Ele tem até 5 MB?',
                'planilha.max' => 'A planilha tem mais de 5 MB.',
            ],
        )['planilha'];

        $nome = $envio->getClientOriginalName();
        $extensao = strtolower($envio->getClientOriginalExtension());

        if (! in_array($extensao, LeitorDePlanilha::EXTENSOES, true)) {
            throw ValidationException::withMessages(['planilha' => 'Envie a planilha em Excel (.xlsx), LibreOffice (.ods) ou CSV.']);
        }

        $caminho = self::DIRETORIO.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$extensao;
        Storage::put($caminho, (string) $envio->get());

        try {
            $planilha = $this->lerDoDisco($caminho, $nome);
        } catch (OperacaoInvalida $erro) {
            Storage::delete($caminho);

            throw ValidationException::withMessages(['planilha' => $erro->getMessage()]);
        }

        // Uma planilha em andamento por sessão: a anterior, não importada, sai do disco.
        $anterior = $request->session()->get(self::SESSAO);
        if (is_array($anterior) && isset($anterior['caminho'])) {
            Storage::delete($anterior['caminho']);
        }

        $token = (string) Str::uuid();
        $request->session()->put(self::SESSAO, [
            'token' => $token,
            'caminho' => $caminho,
            'nome' => $nome,
        ]);

        return response()->json([
            'token' => $token,
            'nomeArquivo' => $nome,
            'cabecalhos' => $planilha->cabecalhos,
            'linhas' => count($planilha->linhas),
            'amostra' => array_map(fn (array $linha): array => [
                'numero' => $linha['numero'],
                'valores' => array_map(
                    fn (int $indice): string => Str::limit((string) Valores::texto($linha['valores'][$indice] ?? null), 40),
                    array_keys($planilha->cabecalhos),
                ),
            ], array_slice($planilha->linhas, 0, 3)),
            'sugestao' => Campo::sugerirMapeamento($planilha->cabecalhos),
        ]);
    }

    /**
     * Segundo passo: com as colunas escolhidas, mostra o que vai acontecer.
     */
    public function previa(Request $request, ImportadorDePlanilha $importador): JsonResponse
    {
        $this->authorize('importar', Despesa::class);

        [$planilha, $mapeamento, $categoriaPadrao] = $this->entrada($request);

        return response()->json($this->previaJson(
            $importador->analisar($planilha, $mapeamento, $categoriaPadrao, $request->user()),
        ));
    }

    /**
     * Último passo: grava. Linhas com erro e as que já existiam ficam de fora.
     */
    public function importar(Request $request, ImportadorDePlanilha $importador): JsonResponse
    {
        $this->authorize('importar', Despesa::class);

        [$planilha, $mapeamento, $categoriaPadrao, $sessao] = $this->entrada($request);

        $registro = $importador->importar(
            $planilha,
            $mapeamento,
            $categoriaPadrao,
            $request->user(),
            $sessao['nome'],
            $sessao['caminho'],
        );

        $request->session()->forget(self::SESSAO);
        $registro->load('importador');

        $pagas = match (true) {
            $registro->despesas_pagas === 1 => '1 entrou já paga. ',
            $registro->despesas_pagas > 1 => "{$registro->despesas_pagas} entraram já pagas. ",
            default => '',
        };
        $deFora = match (true) {
            $registro->linhas_ignoradas === 1 => ' 1 linha ficou de fora.',
            $registro->linhas_ignoradas > 1 => " {$registro->linhas_ignoradas} linhas ficaram de fora.",
            default => '',
        };

        return response()->json([
            'titulo' => $registro->despesas_criadas === 1 ? '1 despesa importada' : "{$registro->despesas_criadas} despesas importadas",
            'texto' => "{$pagas}Cadastros novos: {$registro->resumoDosCadastros()}.{$deFora}",
            'registro' => $this->registro($registro),
        ]);
    }

    /**
     * A planilha da sessão, as colunas e a categoria para as linhas sem categoria.
     *
     * @return array{0: Planilha, 1: array<string, ?int>, 2: ?int, 3: array{token: string, caminho: string, nome: string}}
     */
    private function entrada(Request $request): array
    {
        $dados = $request->validate([
            'token' => ['required', 'string'],
            'colunas' => ['array'],
            'colunas.*' => ['nullable', 'integer', 'min:0'],
            'categoriaPadraoId' => ['nullable', 'integer'],
        ]);

        $sessao = $request->session()->get(self::SESSAO);

        if (! is_array($sessao) || ($sessao['token'] ?? null) !== $dados['token'] || ! Storage::exists($sessao['caminho'])) {
            throw new OperacaoInvalida('A planilha enviada não está mais disponível. Envie o arquivo de novo.');
        }

        $planilha = $this->lerDoDisco($sessao['caminho'], $sessao['nome']);
        $colunas = $dados['colunas'] ?? [];
        $mapeamento = [];
        $faltando = [];

        foreach (Campo::cases() as $campo) {
            $indice = $colunas[$campo->value] ?? null;
            $indice = is_numeric($indice) ? (int) $indice : null;
            $mapeamento[$campo->value] = $indice !== null && isset($planilha->cabecalhos[$indice]) ? $indice : null;

            if ($campo->obrigatorio() && $mapeamento[$campo->value] === null) {
                $faltando['colunas.'.$campo->value] = "Escolha a coluna de \"{$campo->rotulo()}\".";
            }
        }

        if ($faltando !== []) {
            throw ValidationException::withMessages($faltando);
        }

        $categoriaPadrao = $dados['categoriaPadraoId'] ?? null;

        if ($categoriaPadrao !== null && ! Categoria::query()->whereKey($categoriaPadrao)->where('ativo', true)->exists()) {
            throw ValidationException::withMessages(['categoriaPadraoId' => 'Categoria não encontrada ou desativada.']);
        }

        return [$planilha, $mapeamento, $categoriaPadrao, $sessao];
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
     * @return array<string, mixed>
     */
    private function previaJson(Previa $previa): array
    {
        $entram = $previa->queEntram();
        $deFora = $previa->queFicamDeFora();
        $comAviso = array_values(array_filter($entram, fn (LinhaDaPlanilha $linha): bool => $linha->avisos !== []));
        $titulos = [
            Cadastros::FORNECEDORES => 'Fornecedores',
            Cadastros::CATEGORIAS => 'Categorias',
            Cadastros::CENTROS_CUSTO => 'Centros de custo',
            Cadastros::CONTAS => 'Contas de pagamento',
        ];

        $novos = [];
        foreach ($titulos as $tipo => $titulo) {
            $nomes = $previa->novos[$tipo] ?? [];
            if ($nomes !== []) {
                $novos[] = ['titulo' => $titulo, 'total' => count($nomes), 'nomes' => array_slice($nomes, 0, 30)];
            }
        }

        return [
            'resumo' => [
                'entram' => $previa->quantasEntram(),
                'pagas' => $previa->quantasPagas(),
                'total' => $previa->totalCentavos(),
                'comErro' => $previa->quantasComErro(),
                'duplicadas' => $previa->quantasDuplicadas(),
            ],
            'novos' => $novos,
            'deFora' => array_map(fn (LinhaDaPlanilha $linha): array => [
                'linha' => $linha->numero,
                'descricao' => $linha->descricao,
                'motivo' => (string) $linha->motivo(),
                'erro' => $linha->erros !== [],
            ], array_slice($deFora, 0, self::LINHAS_NAS_LISTAS)),
            'totalDeFora' => count($deFora),
            'comAviso' => array_map(fn (LinhaDaPlanilha $linha): array => [
                'linha' => $linha->numero,
                'descricao' => $linha->descricao,
                'aviso' => implode(' ', $linha->avisos),
            ], array_slice($comAviso, 0, self::LINHAS_NAS_LISTAS)),
            'totalComAviso' => count($comAviso),
            'entram' => array_map(fn (LinhaDaPlanilha $linha): array => [
                'linha' => $linha->numero,
                'descricao' => $linha->descricao,
                'fornecedor' => $linha->fornecedor,
                'categoria' => $linha->categoria,
                'valor' => $linha->valorCentavos,
                'vencimento' => $linha->vencimento?->toDateString(),
                'pagoEm' => $linha->paga() ? $linha->pagoEm?->toDateString() : null,
            ], array_slice($entram, 0, self::LINHAS_NA_PREVIA)),
        ];
    }

    /**
     * Uma planilha já importada, para o histórico.
     *
     * @return array<string, mixed>
     */
    private function registro(PlanilhaImportada $planilha): array
    {
        return [
            'id' => $planilha->id,
            'nomeArquivo' => $planilha->nome_arquivo,
            'arquivo' => $planilha->arquivo ? Arquivos::link($planilha->arquivo) : null,
            'quando' => $planilha->created_at?->format('d/m/Y H:i'),
            'por' => $planilha->importador?->name,
            'criadas' => $planilha->despesas_criadas,
            'pagas' => $planilha->despesas_pagas,
            'ignoradas' => $planilha->linhas_ignoradas,
            'motivos' => array_map(
                fn (array $ignorada): string => "Linha {$ignorada['linha']}: {$ignorada['motivo']}",
                array_slice($planilha->ignoradas ?? [], 0, 50),
            ),
            'cadastros' => $planilha->resumoDosCadastros(),
            'despesas' => DespesaResource::getUrl('lista', [
                'tab' => 'todas',
                'filters' => ['planilha_importada_id' => ['value' => $planilha->id]],
            ]),
        ];
    }
}
