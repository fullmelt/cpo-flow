<?php

namespace App\Http\Controllers\Acesso;

use App\Acesso\DoisFatores;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Configuração do aplicativo autenticador (obrigatória para todos) e a tela que
 * mostra os códigos de recuperação uma única vez.
 *
 * Só configura quem ainda não tem 2FA: trocar de aplicativo passa por Minha conta,
 * que pede a senha e o código atual antes de apagar o segredo antigo.
 */
class DoisFatoresController extends Controller
{
    private const SEGREDO = 'dois-fatores.segredo';

    public function __construct(private DoisFatores $doisFatores) {}

    public function configurar(Request $request): View|RedirectResponse
    {
        $usuario = $this->usuario($request);

        if ($this->doisFatores->ativo($usuario)) {
            return redirect()->route('inicio');
        }

        // O mesmo segredo até salvar: recarregar a página ou errar o código não troca o QR code.
        $segredo = $request->session()->get(self::SEGREDO);

        if (! is_string($segredo) || $segredo === '') {
            $segredo = $this->doisFatores->novoSegredo();
            $request->session()->put(self::SEGREDO, $segredo);
        }

        return view('acesso.configurar-2fa', [
            'segredo' => $segredo,
            'qrCode' => $this->doisFatores->qrCode($request->user(), $segredo),
        ]);
    }

    public function salvar(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);

        if ($this->doisFatores->ativo($usuario)) {
            return redirect()->route('inicio');
        }

        $chave = 'configurar-2fa|'.$usuario->getKey();

        if (RateLimiter::tooManyAttempts($chave, 5)) {
            throw ValidationException::withMessages([
                'codigo' => 'Muitas tentativas. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            ]);
        }

        RateLimiter::hit($chave, 60);

        $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'current_password:web'],
        ]);

        $segredo = $request->session()->get(self::SEGREDO);

        if (! is_string($segredo) || ! $this->doisFatores->confereNovo($segredo, $request->string('codigo')->toString())) {
            throw ValidationException::withMessages([
                'codigo' => 'Código inválido. Confira se o aplicativo leu o QR code desta tela e digite o código atual.',
            ]);
        }

        $codigos = $this->doisFatores->ativar($usuario, $segredo);

        RateLimiter::clear($chave);
        $request->session()->forget(self::SEGREDO);

        return redirect()->route('dois-fatores.codigos')->with('codigos', encrypt($codigos));
    }

    /**
     * Os códigos chegam uma vez só (flash da sessão, criptografados); recarregar a
     * página não os mostra de novo.
     */
    public function codigos(Request $request): View|RedirectResponse
    {
        $codigos = $request->session()->get('codigos');

        if (! is_string($codigos)) {
            return redirect()->route('conta');
        }

        return view('acesso.codigos', ['codigos' => decrypt($codigos)]);
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }
}
