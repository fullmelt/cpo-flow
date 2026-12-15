<?php

namespace App\Http\Controllers\Acesso;

use App\Acesso\DoisFatores;
use App\Avisos\AvisoDeVencimento;
use App\Http\Controllers\Controller;
use App\Models\Despesa;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as RegraDeSenha;
use Illuminate\Validation\ValidationException;

/**
 * Minha conta: nome e e-mail, aviso de vencimento por e-mail, troca de senha,
 * códigos de recuperação e troca do aplicativo autenticador. Tudo o que muda o acesso pede a senha atual (e a troca
 * de aplicativo, também o código atual); essas conferências têm limite de
 * tentativas. O perfil só o administrador muda, em Usuários.
 */
class ContaController extends Controller
{
    public function __construct(private DoisFatores $doisFatores) {}

    public function mostrar(Request $request): View
    {
        $usuario = $this->usuario($request);

        return view('telas.conta', [
            'usuario' => $usuario,
            'perfil' => $usuario->perfil(),
            'codigosRestantes' => $this->doisFatores->codigosRestantes($usuario),
            'podeTerAviso' => $usuario->can('viewAny', Despesa::class),
            'diasDeAviso' => AvisoDeVencimento::DIAS,
        ]);
    }

    public function dados(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $mudouEmail = mb_strtolower(trim((string) $request->input('email'))) !== mb_strtolower($usuario->email);

        if ($mudouEmail) {
            $this->limitar($usuario, 'dados');
        }

        $dados = $request->validateWithBag('dados', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario)],
            'senha_atual' => $mudouEmail ? ['required', 'string', 'current_password:web'] : ['nullable'],
        ], [
            'senha_atual.required' => 'Para trocar o e-mail, confirme com a sua senha atual.',
        ]);

        $usuario->update(['name' => trim($dados['name']), 'email' => trim($dados['email'])]);

        return redirect()->route('conta')->with('status', 'Dados salvos.');
    }

    /** Liga, desliga ou muda com quantos dias de antecedência chega o aviso de vencimento. */
    public function avisos(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        abort_unless($usuario->can('viewAny', Despesa::class), 403);

        $dados = $request->validateWithBag('avisos', [
            'aviso_vencimento_dias' => ['nullable', 'integer', Rule::in(AvisoDeVencimento::DIAS)],
        ], [
            'aviso_vencimento_dias.in' => 'Escolha uma das opções da lista.',
            'aviso_vencimento_dias.integer' => 'Escolha uma das opções da lista.',
        ]);

        $dias = $dados['aviso_vencimento_dias'] ?? null;
        $usuario->update(['aviso_vencimento_dias' => $dias === null ? null : (int) $dias]);

        return redirect()->route('conta')->with('status', $dias === null
            ? 'Aviso de vencimento desligado.'
            : 'Aviso de vencimento ligado. O e-mail chega nos dias úteis de manhã, quando houver conta atrasada ou a vencer.');
    }

    public function senha(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->limitar($usuario, 'senha');

        $dados = $request->validateWithBag('senha', [
            'senha_atual' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'max:255', 'different:senha_atual', RegraDeSenha::defaults()],
        ], [
            'password.different' => 'A senha nova precisa ser diferente da atual.',
        ]);

        $usuario->forceFill(['password' => $dados['password']])->save();

        // A sessão deste aparelho continua valendo; as dos outros caem no próximo acesso
        // (AuthenticateSession compara o hash da senha guardado na sessão).
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($usuario->getAuthPassword()));

        activity('usuarios')->performedOn($usuario)->event('senha_alterada')->log('senha_alterada');

        return redirect()->route('conta')->with('status', 'Senha trocada. Nos outros aparelhos, entre de novo com a senha nova.');
    }

    public function codigos(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->limitar($usuario, 'codigos');

        $request->validateWithBag('codigos', [
            'senha_atual' => ['required', 'string', 'current_password:web'],
        ]);

        $codigos = $this->doisFatores->novosCodigos($usuario);

        return redirect()->route('dois-fatores.codigos')->with('codigos', encrypt($codigos));
    }

    public function trocarAplicativo(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->limitar($usuario, 'aplicativo');

        $dados = $request->validateWithBag('aplicativo', [
            'senha_atual' => ['required', 'string', 'current_password:web'],
            'codigo' => ['required', 'string', 'max:64'],
        ]);

        // Quem perdeu o celular não tem o código do aplicativo: vale também um código de recuperação.
        $confere = $this->doisFatores->confere($usuario, $dados['codigo'])
            || $this->doisFatores->confereRecuperacao($usuario, $dados['codigo']);

        if (! $confere) {
            throw ValidationException::withMessages(['codigo' => 'Código inválido. Digite o código atual do aplicativo ou um código de recuperação.'])
                ->errorBag('aplicativo');
        }

        $this->doisFatores->desativar($usuario);

        return redirect()->route('dois-fatores');
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }

    /** 5 conferências de senha (ou código) por minuto em cada formulário. */
    private function limitar(User $usuario, string $formulario): void
    {
        $chave = "conta|{$formulario}|".$usuario->getKey();

        if (RateLimiter::tooManyAttempts($chave, 5)) {
            throw ValidationException::withMessages([
                'senha_atual' => 'Muitas tentativas. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            ])->errorBag($formulario);
        }

        RateLimiter::hit($chave, 60);
    }
}
