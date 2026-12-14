<?php

use App\Http\Controllers\Dados\CadastrosController;
use App\Http\Controllers\Dados\DespesaController;
use App\Http\Controllers\Dados\MesController;
use App\Http\Controllers\Dados\MoverController;
use App\Http\Controllers\TelasController;
use App\Http\Middleware\AreaLogada;
use Illuminate\Support\Facades\Route;

// Telas novas: Blade + JavaScript puro (public/js), dados em JSON por /dados/*.
// O login, o 2FA e as telas que ainda não mudaram são do painel do Filament,
// em /antigo (app/Providers/Filament/AppPanelProvider.php).
Route::middleware(AreaLogada::class)->group(function () {
    Route::get('/', [TelasController::class, 'despesas'])->name('inicio');

    // API JSON da tela (sessão + CSRF, sem token separado)
    Route::prefix('dados')->name('dados.')->group(function () {
        Route::get('mes/{mes}', [MesController::class, 'show'])
            ->where('mes', '\d{4}-(0[1-9]|1[0-2])')->name('mes');

        Route::get('cadastros', [CadastrosController::class, 'index'])->name('cadastros');
        Route::post('cadastros/{tipo}', [CadastrosController::class, 'store'])->name('cadastros.store');
        Route::get('sugestao-de-categoria', [CadastrosController::class, 'sugestao'])->name('sugestao');

        Route::post('despesas', [DespesaController::class, 'store'])->name('despesas.store');
        Route::post('despesas/{despesa}', [DespesaController::class, 'update'])->name('despesas.update');
        Route::post('despesas/{despesa}/pagamento', [DespesaController::class, 'pagar'])->name('despesas.pagar');
        Route::post('despesas/{despesa}/estorno', [DespesaController::class, 'estornar'])->name('despesas.estornar');
        Route::post('despesas/{despesa}/cancelamento', [DespesaController::class, 'cancelar'])->name('despesas.cancelar');
        Route::post('despesas/{despesa}/aprovacao', [DespesaController::class, 'aprovar'])->name('despesas.aprovar');
        Route::post('despesas/{despesa}/recusa', [DespesaController::class, 'recusar'])->name('despesas.recusar');
        Route::get('despesas/{despesa}/anexos/{indice}', [DespesaController::class, 'anexo'])
            ->whereNumber('indice')->name('despesas.anexo');

        Route::post('mover', MoverController::class)->name('mover');
    });
});
