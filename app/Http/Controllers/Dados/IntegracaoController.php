<?php

namespace App\Http\Controllers\Dados;

use App\Http\Controllers\Controller;
use App\Integracoes\CampoDeIntegracao;
use App\Integracoes\Conectores;
use App\Integracoes\FalhaNaIntegracao;
use App\Models\Importacao;
use App\Models\Integracao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Tela de integrações (só administradores, IntegracaoPolicy). Uma linha por
 * conector do código (Conectores::LISTA).
 *
 * As credenciais nunca saem do servidor: a tela só sabe se cada uma já foi
 * informada. Credencial em branco mantém a salva; preenchida, troca.
 */
class IntegracaoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Integracao::class);

        $ultimas = Importacao::query()
            ->whereIn('id', Importacao::query()->selectRaw('max(id)')->groupBy('integracao'))
            ->get()
            ->keyBy('integracao');

        return response()->json([
            'integracoes' => collect(array_keys(Conectores::LISTA))
                ->map(fn (string $chave): array => $this->json(Integracao::para($chave), $ultimas->get($chave)))
                ->values(),
        ]);
    }

    public function update(Request $request, string $chave): JsonResponse
    {
        $integracao = Integracao::para($chave);
        $this->authorize('update', $integracao);
        $conector = $integracao->conector();
        $credenciais = $conector->camposDeCredenciais();
        $configuracao = $conector->camposDeConfiguracao($integracao);

        $regras = ['ativa' => ['required', 'boolean'], 'credenciais' => ['nullable', 'array'], 'configuracao' => ['nullable', 'array']];
        $atributos = [];
        foreach ($credenciais as $campo) {
            $regras["credenciais.{$campo->nome}"] = $campo->regras(credencial: true);
            $atributos["credenciais.{$campo->nome}"] = $campo->rotulo;
        }
        foreach ($configuracao as $campo) {
            $regras["configuracao.{$campo->nome}"] = $campo->regras(credencial: false);
            $atributos["configuracao.{$campo->nome}"] = $campo->rotulo;
        }

        $dados = $request->validate($regras, [], $atributos);

        $integracao->ativa = (bool) $dados['ativa'];
        $integracao->configuracao = [
            ...($integracao->configuracao ?? []),
            ...collect($configuracao)->mapWithKeys(fn (CampoDeIntegracao $campo): array => [
                $campo->nome => $campo->normalizar($dados['configuracao'][$campo->nome] ?? null),
            ])->all(),
        ];
        $integracao->atualizarCredenciais(collect($credenciais)->mapWithKeys(fn (CampoDeIntegracao $campo): array => [
            $campo->nome => isset($dados['credenciais'][$campo->nome]) ? trim((string) $dados['credenciais'][$campo->nome]) : null,
        ])->all());

        if ($integracao->ativa && ! $integracao->estaConfigurada()) {
            throw ValidationException::withMessages(['ativa' => 'Informe as credenciais antes de ativar.']);
        }

        $integracao->save();

        return response()->json($this->json($integracao->refresh()));
    }

    /**
     * Uma chamada simples ao serviço de fora, com as credenciais já salvas.
     */
    public function testar(Request $request, string $chave): JsonResponse
    {
        $integracao = Integracao::para($chave);
        $this->authorize('update', $integracao);

        if (! $integracao->estaConfigurada()) {
            return response()->json(['message' => 'Salve as credenciais primeiro.'], 422);
        }

        // Cada teste chama o serviço de fora: no máximo 10 por minuto por pessoa.
        $limite = 'testar-integracao|'.$request->user()->getKey();
        if (RateLimiter::tooManyAttempts($limite, 10)) {
            return response()->json(['message' => 'Muitos testes seguidos. Espere um minuto.'], 429);
        }
        RateLimiter::hit($limite, 60);

        try {
            return response()->json(['mensagem' => $integracao->conector()->testarConexao($integracao)]);
        } catch (FalhaNaIntegracao $falha) {
            return response()->json(['message' => $falha->getMessage()], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Integracao $integracao, ?Importacao $ultima = null): array
    {
        $conector = $integracao->conector();
        $ultima ??= Importacao::query()->where('integracao', $integracao->chave)->latest('id')->first();

        return [
            'chave' => $integracao->chave,
            'nome' => $conector->nome(),
            'descricao' => $conector->descricao(),
            'textoAtiva' => $conector->textoAtiva(),
            'ativa' => $integracao->ativa,
            'configurada' => $integracao->estaConfigurada(),
            'credenciais' => array_map(fn (CampoDeIntegracao $campo): array => [
                ...$campo->paraTela(),
                'informada' => $integracao->credencial($campo->nome) !== null,
                'obrigatorio' => in_array($campo->nome, $conector->credenciaisObrigatorias(), true),
            ], $conector->camposDeCredenciais()),
            'configuracao' => array_map(fn (CampoDeIntegracao $campo): array => [
                ...$campo->paraTela(),
                'valor' => $integracao->config($campo->nome),
            ], $conector->camposDeConfiguracao($integracao)),
            'ultimaImportacao' => $ultima ? [
                'quando' => $ultima->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'sucesso' => $ultima->situacao->value === 'sucesso',
                'situacao' => $ultima->situacao->rotulo(),
            ] : null,
        ];
    }
}
