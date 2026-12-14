<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Depois do login (e do código do 2FA), a pessoa vai para onde tentava ir ou,
 * sem destino, para as contas do mês, que já são a tela nova.
 */
class DepoisDoLogin implements LoginResponse
{
    public function toResponse($request): RedirectResponse
    {
        return redirect()->intended(route('inicio'));
    }
}
