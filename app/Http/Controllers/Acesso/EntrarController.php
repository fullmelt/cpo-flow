<?php

namespace App\Http\Controllers\Acesso;

use App\Acesso\DoisFatores;
use App\Enums\EventoAcesso;
use App\Http\Controllers\Controller;
use App\Models\AuditoriaAcesso;
use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

/**
 * Login em duas etapas: e-mail e senha, depois o código do aplicativo autenticador
 * (ou um código de recuperação). A pessoa só fica logada depois do código.
 *
 * Proteções (as mesmas do login do Filament, que esta tela substitui):
 * - 5 tentativas de senha por minuto por IP e 5 de código por minuto por usuário;
 *   o bloqueio entra na trilha de acesso;
 * - a conferência da senha leva sempre o mesmo tempo (Timebox), exista o e-mail ou não;
 * - usuário desativado recebe a mesma mensagem de senha errada;
 * - entre a senha e o código guardamos só quem é e um resumo do hash da senha: se a
 *   senha mudar ou o usuário for desativado no meio, o código não completa o login;
 * - a sessão é renovada ao entrar.
 */
class EntrarController extends Controller
{
    private const GUARDA = 'web';

    private const PENDENTE = 'login.pendente';

    private const MINUTOS_PARA_O_CODIGO = 5;

    public function __construct(private DoisFatores $doisFatores) {}

    public function mostrar(): View
    {
        return view('acesso.entrar');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $chave = 'entrar|'.$request->ip();

        if (RateLimiter::tooManyAttempts($chave, 5)) {
            event(new Lockout($request));

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($chave)]),
            ]);
        }

        RateLimiter::hit($chave, 60);

        $credenciais = ['email' => $dados['email'], 'password' => $dados['password']];
        $usuario = $this->conferirSenha($credenciais);

        if (! $usuario) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->forget(self::PENDENTE);

        if ($this->doisFatores->ativo($usuario)) {
            $request->session()->put(self::PENDENTE, [
                'id' => $usuario->getKey(),
                'senha' => $this->resumoDaSenha($usuario),
                'lembrar' => $request->boolean('lembrar'),
                'ate' => now()->addMinutes(self::MINUTOS_PARA_O_CODIGO)->getTimestamp(),
            ]);

            return redirect()->route('login.codigo');
        }

        // Ainda sem 2FA: entra e o ExigirDoisFatores leva direto à configuração.
        return $this->concluir($request, $usuario, $request->boolean('lembrar'));
    }

    public function codigo(Request $request): View|RedirectResponse
    {
        if (! $this->pendente($request)) {
            return redirect()->route('login');
        }

        return view('acesso.codigo', ['recuperacao' => $request->boolean('recuperacao')]);
    }

    public function confirmarCodigo(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:64'],
            'recuperacao' => ['nullable', 'boolean'],
        ]);

        $pendente = $this->pendente($request);
        $usuario = $pendente ? User::find($pendente['id']) : null;

        if (! $pendente || ! $usuario || ! $usuario->ativo || ! hash_equals($pendente['senha'], $this->resumoDaSenha($usuario))) {
            $request->session()->forget(self::PENDENTE);

            return redirect()->route('login')->withErrors(['email' => 'Entre de novo com o e-mail e a senha.']);
        }

        $chave = 'entrar-codigo|'.$usuario->getKey();

        if (RateLimiter::tooManyAttempts($chave, 5)) {
            AuditoriaAcesso::registrar(EventoAcesso::Bloqueio, $usuario, request: $request);

            throw ValidationException::withMessages([
                'codigo' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($chave)]),
            ]);
        }

        RateLimiter::hit($chave, 60);

        $recuperacao = (bool) ($dados['recuperacao'] ?? false);
        $confere = $recuperacao
            ? $this->doisFatores->confereRecuperacao($usuario, $dados['codigo'])
            : $this->doisFatores->confere($usuario, $dados['codigo']);

        if (! $confere) {
            event(new Failed(self::GUARDA, $usuario, ['email' => $usuario->email]));

            throw ValidationException::withMessages([
                'codigo' => $recuperacao ? 'Código de recuperação inválido ou já usado.' : 'Código inválido. Confira o aplicativo e digite o código atual.',
            ]);
        }

        RateLimiter::clear($chave);
        $request->session()->forget(self::PENDENTE);

        return $this->concluir($request, $usuario, (bool) $pendente['lembrar']);
    }

    public function sair(Request $request): RedirectResponse
    {
        Auth::guard(self::GUARDA)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * @param  array{email: string, password: string}  $credenciais
     */
    private function conferirSenha(array $credenciais): ?User
    {
        $guarda = Auth::guard(self::GUARDA);
        $provedor = $guarda->getProvider();

        return (new Timebox)->call(function (Timebox $timebox) use ($credenciais, $provedor): ?User {
            event(new Attempting(self::GUARDA, $credenciais, false));

            $usuario = $provedor->retrieveByCredentials($credenciais);

            if (! $usuario instanceof User || ! $provedor->validateCredentials($usuario, $credenciais) || ! $usuario->ativo) {
                event(new Failed(self::GUARDA, $usuario, $credenciais));

                return null;
            }

            $timebox->returnEarly();

            return $usuario;
        }, (int) config('auth.timebox_duration', 200_000));
    }

    /**
     * @return array{id: int, senha: string, lembrar: bool, ate: int}|null
     */
    private function pendente(Request $request): ?array
    {
        $pendente = $request->session()->get(self::PENDENTE);

        if (! is_array($pendente) || ! isset($pendente['id'], $pendente['senha'], $pendente['ate']) || $pendente['ate'] < now()->getTimestamp()) {
            return null;
        }

        return $pendente;
    }

    private function resumoDaSenha(User $usuario): string
    {
        return hash('sha256', (string) $usuario->getAuthPassword());
    }

    private function concluir(Request $request, User $usuario, bool $lembrar): RedirectResponse
    {
        RateLimiter::clear('entrar|'.$request->ip());

        Auth::guard(self::GUARDA)->login($usuario, $lembrar);
        $request->session()->regenerate();

        return redirect()->intended(route('inicio'));
    }
}
