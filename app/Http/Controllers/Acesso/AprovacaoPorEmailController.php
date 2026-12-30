<?php

namespace App\Http\Controllers\Acesso;

use App\Aprovacao\Alerta;
use App\Aprovacao\Alertas;
use App\Aprovacao\Lembretes;
use App\Aprovacao\LinkDeAprovacao;
use App\Exceptions\OperacaoInvalida;
use App\Http\Controllers\Controller;
use App\Models\Despesa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Aprovar ou recusar pelo link do lembrete, sem entrar no sistema
 * (App\Aprovacao\LinkDeAprovacao). Abrir só mostra; decidir é o POST do
 * formulário da página. Tudo é conferido de novo nas duas vezes.
 */
class AprovacaoPorEmailController extends Controller
{
    public function mostrar(Request $request, int $despesa, int $usuario): Response
    {
        [$despesa, $usuario, $problema, $alertas] = $this->conferir($request, $despesa, $usuario);

        return response()->view('acesso.aprovacao-por-email', [
            'despesa' => $despesa,
            'usuario' => $usuario,
            'problema' => $problema,
            'alertas' => $alertas,
            'acao' => $request->fullUrl(),
            'feito' => null,
        ], $problema ? 410 : 200);
    }

    public function decidir(Request $request, int $despesa, int $usuario): Response
    {
        [$despesa, $usuario, $problema, $alertas] = $this->conferir($request, $despesa, $usuario);

        if ($problema === null) {
            $dados = $request->validate([
                'decisao' => ['required', 'in:aprovar,recusar'],
                'motivo' => ['nullable', 'required_if:decisao,recusar', 'string', 'max:1000'],
            ], [
                'motivo.required_if' => 'Informe o motivo da recusa.',
            ]);

            // Só nesta requisição, sem sessão: a decisão e a trilha ficam no nome da pessoa do link.
            Auth::onceUsingId($usuario->id);

            try {
                $dados['decisao'] === 'aprovar' ? $despesa->aprovar() : $despesa->recusar(trim((string) $dados['motivo']));
            } catch (OperacaoInvalida $erro) {
                $problema = $erro->getMessage();
            } finally {
                Auth::forgetUser();
            }

            if ($problema === null) {
                activity()
                    ->performedOn($despesa)
                    ->causedBy($usuario)
                    ->event('decidida_por_email')
                    ->withProperties(['attributes' => [
                        'decisao' => $dados['decisao'] === 'aprovar' ? 'Aprovada' : 'Recusada',
                        'canal' => 'Link do lembrete por e-mail',
                    ]])
                    ->log('decidida_por_email');

                return response()->view('acesso.aprovacao-por-email', [
                    'despesa' => $despesa,
                    'usuario' => $usuario,
                    'problema' => null,
                    'alertas' => [],
                    'acao' => null,
                    'feito' => $dados['decisao'] === 'aprovar' ? 'aprovada' : 'recusada',
                ]);
            }
        }

        return response()->view('acesso.aprovacao-por-email', [
            'despesa' => $despesa,
            'usuario' => $usuario,
            'problema' => $problema,
            'alertas' => $alertas,
            'acao' => null,
            'feito' => null,
        ], 410);
    }

    /**
     * @return array{0: ?Despesa, 1: ?User, 2: ?string, 3: list<Alerta>}
     */
    private function conferir(Request $request, int $despesaId, int $usuarioId): array
    {
        $despesa = Despesa::query()->with(['fornecedor', 'categoria', 'centroCusto', 'criador'])->find($despesaId);
        $usuario = User::query()->find($usuarioId);

        if (! $request->hasValidSignature() || $despesa === null || $usuario === null) {
            return [null, null, 'Este link venceu ou não é válido.', []];
        }

        $alertas = Alertas::da($despesa);
        $problema = LinkDeAprovacao::problema($despesa, $usuario, Lembretes::atuais(), $alertas, (string) $request->query('versao', ''));

        return [$despesa, $usuario, $problema, $alertas];
    }
}
