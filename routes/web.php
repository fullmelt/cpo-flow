<?php

use App\Cadastros\TipoDeCadastro;
use App\Http\Controllers\Acesso\AprovacaoPorEmailController;
use App\Http\Controllers\Acesso\ContaController;
use App\Http\Controllers\Acesso\DoisFatoresController;
use App\Http\Controllers\Acesso\EntrarController;
use App\Http\Controllers\Acesso\SenhaController;
use App\Http\Controllers\Dados\AprovacaoController;
use App\Http\Controllers\Dados\AuditoriaController;
use App\Http\Controllers\Dados\CadastrosController;
use App\Http\Controllers\Dados\DespesaController;
use App\Http\Controllers\Dados\FaturaController;
use App\Http\Controllers\Dados\ImportacaoDePlanilhaController;
use App\Http\Controllers\Dados\IntegracaoController;
use App\Http\Controllers\Dados\ListaDeDespesasController;
use App\Http\Controllers\Dados\MesController;
use App\Http\Controllers\Dados\MoverController;
use App\Http\Controllers\Dados\PainelController;
use App\Http\Controllers\Dados\PerfilController;
use App\Http\Controllers\Dados\RecorrenciaController;
use App\Http\Controllers\Dados\RelatorioController;
use App\Http\Controllers\Dados\UsuarioController;
use App\Http\Controllers\TelasController;
use App\Http\Middleware\AreaLogada;
use App\Integracoes\Conectores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Telas: Blade + JavaScript puro (public/js), dados em JSON por /dados/*.
$tiposDeCadastro = array_column(TipoDeCadastro::cases(), 'value');
$integracoes = array_keys(Conectores::LISTA);

// Acesso: login com 2FA, esqueci a senha (App\Http\Controllers\Acesso).
Route::middleware('guest')->group(function () {
    Route::get('entrar', [EntrarController::class, 'mostrar'])->name('login');
    Route::post('entrar', [EntrarController::class, 'entrar']);
    Route::get('entrar/codigo', [EntrarController::class, 'codigo'])->name('login.codigo');
    Route::post('entrar/codigo', [EntrarController::class, 'confirmarCodigo']);

    Route::get('esqueci-a-senha', [SenhaController::class, 'esqueci'])->name('password.request');
    Route::post('esqueci-a-senha', [SenhaController::class, 'enviarLink'])->name('password.email');
    Route::get('redefinir-senha/{token}', [SenhaController::class, 'redefinir'])->name('password.reset');
    Route::post('redefinir-senha', [SenhaController::class, 'salvar'])->name('password.store');
});

// Aprovar ou recusar pelo link do lembrete, sem login: a assinatura e as regras são conferidas no controller.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('aprovar-pelo-email/{despesa}/{usuario}', [AprovacaoPorEmailController::class, 'mostrar'])
        ->whereNumber(['despesa', 'usuario'])->name('aprovacao-por-email');
    Route::post('aprovar-pelo-email/{despesa}/{usuario}', [AprovacaoPorEmailController::class, 'decidir'])
        ->whereNumber(['despesa', 'usuario']);
});

Route::post('sair', [EntrarController::class, 'sair'])->middleware('auth:web')->name('sair');

Route::middleware(AreaLogada::SEM_DOIS_FATORES)->group(function () {
    Route::get('configurar-2fa', [DoisFatoresController::class, 'configurar'])->name('dois-fatores');
    Route::post('configurar-2fa', [DoisFatoresController::class, 'salvar']);
});

// Endereços do sistema antigo, em /antigo (favoritos e links de e-mails já enviados).
Route::redirect('antigo/login', '/entrar');
Route::redirect('antigo/profile', '/minha-conta');
Route::redirect('antigo/multi-factor-authentication/set-up', '/configurar-2fa');
Route::redirect('antigo/password-reset/request', '/esqueci-a-senha');
Route::get('antigo/password-reset/reset', fn (Request $request) => redirect()->route('password.reset', [
    'token' => (string) $request->query('token'),
    'email' => (string) $request->query('email'),
]));
Route::get('antigo/despesas/{id}/{resto?}', fn (string $id) => redirect()->route('despesas.detalhe', (int) $id))
    ->whereNumber('id')->where('resto', '.*');
Route::get('antigo/manual', fn (Request $request) => redirect()->route('manual', array_filter([
    'capitulo' => is_string($request->query('capitulo')) ? $request->query('capitulo') : null,
])));
foreach ([
    'despesas' => '/despesas',
    'recorrencias' => '/recorrencias',
    'faturas' => '/faturas',
    'integracoes' => '/integracoes',
    'usuarios' => '/usuarios',
    'perfis' => '/perfis',
    'auditoria/acessos' => '/auditoria/acessos',
    'auditoria/acoes' => '/auditoria/acoes',
    'manual/completo' => '/manual/completo',
    ...array_combine($tiposDeCadastro, array_map(fn (string $tipo): string => "/cadastros/{$tipo}", $tiposDeCadastro)),
] as $antigo => $novo) {
    Route::get("antigo/{$antigo}/{resto?}", fn () => redirect($novo))->where('resto', '.*');
}
Route::get('antigo/{resto?}', fn () => redirect()->route('inicio'))->where('resto', '.*');

Route::middleware(AreaLogada::class)->group(function () use ($tiposDeCadastro, $integracoes) {
    Route::get('/', [TelasController::class, 'despesas'])->name('inicio');
    Route::get('cadastros/{tipo?}', [TelasController::class, 'cadastros'])->whereIn('tipo', $tiposDeCadastro)->name('cadastros');
    Route::get('recorrencias', [TelasController::class, 'recorrencias'])->name('recorrencias');
    Route::get('integracoes', [TelasController::class, 'integracoes'])->name('integracoes');
    Route::get('faturas', [TelasController::class, 'faturas'])->name('faturas');
    Route::get('importar-planilha', [TelasController::class, 'importarPlanilha'])->name('importar-planilha');
    Route::get('painel', [TelasController::class, 'painel'])->name('painel');
    Route::get('despesas', [TelasController::class, 'listaDeDespesas'])->name('despesas');
    Route::get('aprovacoes', [TelasController::class, 'aprovacoes'])->name('aprovacoes');
    Route::get('despesas/exportar', [ListaDeDespesasController::class, 'exportar'])->name('despesas.exportar');
    Route::get('relatorios', [TelasController::class, 'relatorios'])->name('relatorios');
    Route::get('relatorios/exportar', [RelatorioController::class, 'exportar'])->name('relatorios.exportar');
    Route::get('despesas/{despesa}', [TelasController::class, 'despesa'])->whereNumber('despesa')->name('despesas.detalhe');
    Route::get('usuarios', [TelasController::class, 'usuarios'])->name('usuarios');
    Route::get('perfis', [TelasController::class, 'perfis'])->name('perfis');
    Route::get('auditoria/acoes', [TelasController::class, 'trilhaDeAcoes'])->name('auditoria.acoes');
    Route::get('auditoria/acessos', [TelasController::class, 'trilhaDeAcessos'])->name('auditoria.acessos');
    // Manual: a versão inteira (para imprimir e gerar o PDF) e um capítulo por vez.
    Route::get('manual/completo', [TelasController::class, 'manualCompleto'])->name('manual.completo');
    Route::get('manual/{capitulo?}', [TelasController::class, 'manual'])->where('capitulo', '[a-z0-9-]+')->name('manual');

    Route::get('minha-conta', [ContaController::class, 'mostrar'])->name('conta');
    Route::post('minha-conta', [ContaController::class, 'dados'])->name('conta.dados');
    Route::post('minha-conta/avisos', [ContaController::class, 'avisos'])->name('conta.avisos');
    Route::post('minha-conta/senha', [ContaController::class, 'senha'])->name('conta.senha');
    Route::post('minha-conta/codigos-de-recuperacao', [ContaController::class, 'codigos'])->name('conta.codigos');
    Route::post('minha-conta/trocar-aplicativo', [ContaController::class, 'trocarAplicativo'])->name('conta.aplicativo');
    Route::get('codigos-de-recuperacao', [DoisFatoresController::class, 'codigos'])->name('dois-fatores.codigos');

    // API JSON da tela (sessão + CSRF, sem token separado)
    Route::prefix('dados')->name('dados.')->group(function () use ($tiposDeCadastro, $integracoes) {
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

        Route::get('despesas', [ListaDeDespesasController::class, 'index'])->name('despesas.lista');
        Route::get('aprovacoes', [AprovacaoController::class, 'index'])->name('aprovacoes');
        Route::post('aprovacoes/lote', [AprovacaoController::class, 'lote'])->name('aprovacoes.lote');
        Route::post('despesas', [DespesaController::class, 'store'])->name('despesas.store');
        Route::get('despesas/{despesa}', [ListaDeDespesasController::class, 'show'])->name('despesas.show');
        Route::get('despesas/{despesa}/pagamentos/{pagamento}/comprovante', [ListaDeDespesasController::class, 'comprovante'])
            ->name('despesas.comprovante');
        Route::post('despesas/{despesa}', [DespesaController::class, 'update'])->name('despesas.update');
        Route::post('despesas/{despesa}/pagamento', [DespesaController::class, 'pagar'])->name('despesas.pagar');
        Route::post('despesas/{despesa}/estorno', [DespesaController::class, 'estornar'])->name('despesas.estornar');
        Route::post('despesas/{despesa}/cancelamento', [DespesaController::class, 'cancelar'])->name('despesas.cancelar');
        Route::post('despesas/{despesa}/aprovacao', [DespesaController::class, 'aprovar'])->name('despesas.aprovar');
        Route::post('despesas/{despesa}/recusa', [DespesaController::class, 'recusar'])->name('despesas.recusar');
        Route::post('despesas/{despesa}/importacao-de-valor', [DespesaController::class, 'importarValor'])->name('despesas.importar-valor');
        Route::get('despesas/{despesa}/importacoes', [DespesaController::class, 'importacoes'])->name('despesas.importacoes');
        Route::get('despesas/{despesa}/anexos/{indice}', [DespesaController::class, 'anexo'])
            ->whereNumber('indice')->name('despesas.anexo');

        Route::post('mover', MoverController::class)->name('mover');

        Route::get('painel', [PainelController::class, 'index'])->name('painel');
        Route::get('relatorios', [RelatorioController::class, 'index'])->name('relatorios');
        Route::get('planilhas', [ImportacaoDePlanilhaController::class, 'index'])->name('planilhas');
        Route::get('planilhas/modelo', [ImportacaoDePlanilhaController::class, 'modelo'])->name('planilhas.modelo');
        Route::post('planilhas/arquivo', [ImportacaoDePlanilhaController::class, 'arquivo'])->name('planilhas.arquivo');
        Route::post('planilhas/previa', [ImportacaoDePlanilhaController::class, 'previa'])->name('planilhas.previa');
        Route::post('planilhas', [ImportacaoDePlanilhaController::class, 'importar'])->name('planilhas.importar');

        Route::get('recorrencias', [RecorrenciaController::class, 'index'])->name('recorrencias');
        Route::post('recorrencias', [RecorrenciaController::class, 'store'])->name('recorrencias.store');
        Route::post('recorrencias/{recorrencia}', [RecorrenciaController::class, 'update'])->name('recorrencias.update');

        Route::get('faturas', [FaturaController::class, 'index'])->name('faturas');
        Route::post('faturas/busca', [FaturaController::class, 'buscar'])->name('faturas.buscar');
        Route::get('faturas/{fatura}/pdf', [FaturaController::class, 'pdf'])->name('faturas.pdf');
        Route::get('faturas/{fatura}/despesas-em-aberto', [FaturaController::class, 'despesasEmAberto'])->name('faturas.despesas');
        Route::post('faturas/{fatura}/lancamento', [FaturaController::class, 'lancar'])->name('faturas.lancar');
        Route::post('faturas/{fatura}/despesa', [FaturaController::class, 'criarDespesa'])->name('faturas.criar-despesa');
        Route::post('faturas/{fatura}/descarte', [FaturaController::class, 'descartar'])->name('faturas.descartar');
        Route::post('faturas/{fatura}/leitura', [FaturaController::class, 'lerDeNovo'])->name('faturas.ler');

        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios');
        Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::post('usuarios/{usuario}', [UsuarioController::class, 'update'])->whereNumber('usuario')->name('usuarios.update');
        Route::post('usuarios/{usuario}/redefinicao-2fa', [UsuarioController::class, 'redefinirDoisFatores'])
            ->whereNumber('usuario')->name('usuarios.redefinir-2fa');

        Route::get('perfis', [PerfilController::class, 'index'])->name('perfis');
        Route::post('perfis', [PerfilController::class, 'store'])->name('perfis.store');
        Route::post('perfis/{perfil}', [PerfilController::class, 'update'])->whereNumber('perfil')->name('perfis.update');
        Route::post('perfis/{perfil}/exclusao', [PerfilController::class, 'destroy'])->whereNumber('perfil')->name('perfis.excluir');
        Route::post('regras-de-aprovacao', [PerfilController::class, 'regras'])->name('regras-de-aprovacao');
        Route::post('lembretes-de-aprovacao', [PerfilController::class, 'lembretes'])->name('lembretes-de-aprovacao');

        Route::get('auditoria/acoes', [AuditoriaController::class, 'acoes'])->name('auditoria.acoes');
        Route::get('auditoria/acessos', [AuditoriaController::class, 'acessos'])->name('auditoria.acessos');

        Route::get('integracoes', [IntegracaoController::class, 'index'])->name('integracoes');
        Route::post('integracoes/{chave}', [IntegracaoController::class, 'update'])->whereIn('chave', $integracoes)->name('integracoes.update');
        Route::post('integracoes/{chave}/teste', [IntegracaoController::class, 'testar'])->whereIn('chave', $integracoes)->name('integracoes.testar');
    });
});
