<?php

namespace App\Http\Controllers;

use App\Cadastros\TipoDeCadastro;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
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

    /**
     * Fornecedores, categorias, centros de custo e contas de pagamento (uma aba por tipo).
     */
    public function cadastros(Request $request, string $tipo = 'fornecedores'): View
    {
        $tipo = TipoDeCadastro::daUrl($tipo);
        abort_unless($request->user()->can('viewAny', $tipo->model()), 403);

        return view('telas.cadastros', ['tipo' => $tipo]);
    }

    public function recorrencias(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Recorrencia::class), 403);

        return view('telas.recorrencias');
    }

    /**
     * Faturas recebidas pelo Drive: conferir, lançar, criar despesa, descartar.
     */
    public function faturas(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', FaturaRecebida::class), 403);

        return view('telas.faturas');
    }

    /**
     * Importar despesas de uma planilha: enviar, escolher as colunas, conferir e importar.
     */
    public function importarPlanilha(Request $request): View
    {
        abort_unless($request->user()->can('importar', Despesa::class), 403);

        return view('telas.importar-planilha');
    }

    /**
     * Integrações (CloudTalk, Google Drive, Claude): só administradores.
     */
    public function integracoes(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Integracao::class), 403);

        return view('telas.integracoes');
    }

    /**
     * Painel: indicadores do dia, gasto do mês por categoria e centro de custo, os 12 meses e os próximos vencimentos.
     */
    public function painel(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Despesa::class), 403);

        return view('telas.painel');
    }

    /**
     * Lista de despesas com abas, busca e filtros.
     */
    public function listaDeDespesas(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Despesa::class), 403);

        return view('telas.lista-de-despesas');
    }

    /**
     * Uma despesa: dados, aprovação, anexos, pagamentos e importações, com as ações.
     */
    public function despesa(Request $request, Despesa $despesa): View
    {
        abort_unless($request->user()->can('view', $despesa), 403);

        return view('telas.despesa', ['despesa' => $despesa]);
    }

    /**
     * Usuários: criar, editar, desativar e redefinir o 2FA.
     */
    public function usuarios(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', User::class), 403);

        return view('telas.usuarios');
    }

    /**
     * Perfis e permissões, e as regras de aprovação de despesas.
     */
    public function perfis(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Perfil::class), 403);

        return view('telas.perfis');
    }
}
