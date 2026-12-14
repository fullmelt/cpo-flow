<?php

namespace App\Http\Controllers;

use App\Models\Despesa;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Telas novas (Blade + JavaScript puro, sem Filament). Os dados chegam pelo
 * JavaScript, nas rotas /dados/*.
 */
class TelasController extends Controller
{
    /**
     * Contas do mês. Quem não vê despesas vai para as telas antigas.
     */
    public function despesas(Request $request): View|RedirectResponse
    {
        if (! $request->user()->can('viewAny', Despesa::class)) {
            return redirect()->to(Filament::getPanel('app')->getUrl());
        }

        return view('telas.despesas');
    }
}
