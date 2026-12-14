<?php

use App\Cadastros\TipoDeCadastro;
use App\Http\Controllers\Dados\CadastrosController;
use App\Http\Controllers\Dados\DespesaController;
use App\Http\Controllers\Dados\MesController;
use App\Http\Controllers\Dados\MoverController;
use App\Http\Controllers\Dados\RecorrenciaController;
use App\Http\Controllers\TelasController;
use App\Http\Middleware\AreaLogada;
use Illuminate\Support\Facades\Route;

// Telas novas: Blade + JavaScript puro (public/js), dados em JSON por /dados/*.
// O login, o 2FA e as telas que ainda não mudaram são do painel do Filament,
// em /antigo (app/Providers/Filament/AppPanelProvider.php).
$tiposDeCadastro = array_column(TipoDeCadastro::cases(), 'value');

Route::middleware(AreaLogada::class)->group(function () use ($tiposDeCadastro) {
    Route::get('/', [TelasController::class, 'despesas'])->name('inicio');
    Route::get('cadastros/{tipo?}', [TelasController::class, 'cadastros'])->whereIn('tipo', $tiposDeCadastro)->name('cadastros');
    Route::get('recorrencias', [TelasController::class, 'recorrencias'])->name('recorrencias');

    // API JSON da tela (sessão + CSRF, sem token separado)
    Route::prefix('dados')->name('dados.')->group(function () use ($tiposDeCadastro) {
        Route::get('mes/{mes}', [MesController::class, 'show'])
            ->where('mes', '\d{4}-(0[1-9]|1[0-2])')->name('mes');

        Route::get('cadastros', [CadastrosController::class, 'index'])->name('cadastros');
        Route::get('cadastros/{tipo}', [CadastrosController::class, 'lista'])->whereIn('tipo', $tiposDeCadastro)->name('cadastros.lista');
        Route::post('cadastros/{tipo}', [CadastrosController::class, 'store'])->whereIn('tipo', $tiposDeCadastro)->name('cadastros.store');
        Route::post('cadastros/{tipo}/{id}', [CadastrosController::class, 'update'])
            ->whereIn('tipo', $tiposDeCadastro)->whereNumber('id')->name('cadastros.update');
        Route::get('categorias/{categoria}/exclusao', [CadastrosController::class, 'consequencias'])->name('categorias.consequencias');
        Route::post('categorias/{categoria}/exclusao', [CadastrosController::class, 'excluirCategoria'])->name('categorias.excluir');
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

        Route::get('recorrencias', [RecorrenciaController::class, 'index'])->name('recorrencias');
        Route::post('recorrencias', [RecorrenciaController::class, 'store'])->name('recorrencias.store');
        Route::post('recorrencias/{recorrencia}', [RecorrenciaController::class, 'update'])->name('recorrencias.update');
    });
});
