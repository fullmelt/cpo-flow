<?php

namespace App\Http\Controllers\Acesso;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegraDeSenha;
use Illuminate\Validation\ValidationException;

/**
 * Esqueci a senha e redefinição pelo link do e-mail (broker de senhas do Laravel).
 *
 * A resposta ao pedido é sempre a mesma, exista o e-mail ou não, e usuário
 * desativado não recebe o link. A redefinição dispara PasswordReset, que vai
 * para a trilha de acesso, e derruba as sessões abertas em outros aparelhos.
 */
class SenhaController extends Controller
{
    public function esqueci(): View
    {
        return view('acesso.esqueci-senha');
    }

    public function enviarLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $chave = 'esqueci-senha|'.$request->ip();

        if (RateLimiter::tooManyAttempts($chave, 3)) {
            throw ValidationException::withMessages([
                'email' => 'Muitos pedidos. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            ]);
        }

        RateLimiter::hit($chave, 60);

        Password::broker()->sendResetLink(
            ['email' => $request->string('email')->toString()],
            function (User $usuario, string $token): void {
                if ($usuario->ativo) {
                    $usuario->sendPasswordResetNotification($token);
                }
            },
        );

        return back()->with('status', 'Se o e-mail estiver cadastrado, você vai receber em instantes um link para criar uma senha nova.');
    }

    public function redefinir(Request $request, string $token): View
    {
        return view('acesso.redefinir-senha', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function salvar(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', 'max:255', RegraDeSenha::defaults()],
        ]);

        $situacao = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $usuario, string $senha): void {
                $usuario->forceFill([
                    'password' => $senha,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($usuario));
            },
        );

        if ($situacao !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($situacao)]);
        }

        return redirect()->route('login')->with('status', 'Senha nova salva. Entre com ela.');
    }
}
