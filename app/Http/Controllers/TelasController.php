<?php

namespace App\Http\Controllers;

use App\Cadastros\TipoDeCadastro;
use App\Manual\Manual;
use App\Models\AuditoriaAcesso;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
use App\Telas\Menu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Telas (Blade + JavaScript puro). Os dados chegam pelo
 * JavaScript, nas rotas /dados/*.
 */
class TelasController extends Controller
{
    /**
     * Contas do mês. Quem não vê despesas vai para a primeira tela que o perfil abre.
     */
    public function despesas(Request $request): View|RedirectResponse
    {
        if (! $request->user()->can('viewAny', Despesa::class)) {
            $outra = collect(Menu::secoes())->flatten(1)->first(fn (array $item): bool => $item['url'] !== route('inicio'));

            return redirect()->to($outra['url'] ?? route('conta'));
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
     * Relatórios mês a mês, com exportação em planilha.
     */
    public function relatorios(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Despesa::class), 403);

        return view('telas.relatorios');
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
     * Fila de aprovações: o que espera aprovação, do mais arriscado ao sem alerta.
     */
    public function aprovacoes(Request $request): View
    {
        abort_unless($request->user()->can('despesas.aprovar'), 403);

        return view('telas.aprovacoes');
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

    /**
     * Trilha de ações: quem criou ou mudou o quê, com antes e depois. Só leitura.
     */
    public function trilhaDeAcoes(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Activity::class), 403);

        return view('telas.auditoria', ['trilha' => 'acoes']);
    }

    /**
     * Trilha de acessos: logins, falhas, saídas e bloqueios. Só leitura.
     */
    public function trilhaDeAcessos(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', AuditoriaAcesso::class), 403);

        return view('telas.auditoria', ['trilha' => 'acessos']);
    }

    /**
     * O manual, um capítulo por vez, para qualquer pessoa com acesso. Capítulo que não existe cai no primeiro.
     */
    public function manual(?string $capitulo = null): View
    {
        $capitulos = Manual::capitulos();
        $atual = Manual::capitulo($capitulo);
        $lista = $capitulos->values();
        $posicao = $atual ? $lista->search(fn (array $c): bool => $c['slug'] === $atual['slug']) : false;

        return view('telas.manual', [
            'capitulos' => $capitulos,
            'atual' => $atual,
            'html' => $atual ? Manual::html($atual['markdown']) : '',
            'anterior' => $posicao !== false && $posicao > 0 ? $lista[$posicao - 1] : null,
            'proximo' => $posicao !== false ? ($lista[$posicao + 1] ?? null) : null,
            'pdf' => Manual::temPdf() ? asset(Manual::PDF) : null,
        ]);
    }

    /**
     * Todos os capítulos numa página só, para imprimir ou gerar o PDF (scripts/manual).
     */
    public function manualCompleto(): View
    {
        return view('manual.completo', ['capitulos' => Manual::capitulos()]);
    }
}
