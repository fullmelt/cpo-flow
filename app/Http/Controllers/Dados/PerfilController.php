<?php

namespace App\Http\Controllers\Dados;

use App\Aprovacao\Lembretes;
use App\Aprovacao\RegrasDeAprovacao;
use App\Http\Controllers\Controller;
use App\Http\Requests\PerfilRequest;
use App\Models\Perfil;
use App\Models\User;
use App\Support\Perfis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tela de perfis e permissões, e as regras de aprovação de despesas (quem
 * aprova é quem tem a permissão "Aprovar despesas"). O Administrador não se
 * edita; perfil pronto não se exclui; perfil criado na tela, só sem usuários.
 */
class PerfilController extends Controller
{
    private const VALOR_MAXIMO = 99_999_999_999;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Perfil::class);
        $eu = $request->user();
        $regras = RegrasDeAprovacao::atuais();

        return response()->json([
            'perfis' => Perfil::query()
                ->with('permissions')
                ->withCount('users')
                ->orderByRaw('case when name = ? then 0 else 1 end', [Perfis::ADMINISTRADOR])
                ->orderBy('name')
                ->get()
                ->map(fn (Perfil $perfil): array => $this->item($perfil, $eu))
                ->values(),
            'permissoes' => collect(Perfis::PERMISSOES)
                ->map(fn (string $rotulo, string $nome): array => ['id' => $nome, 'nome' => $rotulo])
                ->values(),
            'regras' => $regras->paraTela(),
            'lembretes' => Lembretes::atuais()->paraTela(),
            'pode' => ['criar' => $eu->can('create', Perfil::class)],
        ]);
    }

    public function store(PerfilRequest $request): JsonResponse
    {
        $perfil = Perfil::create([
            'name' => $request->validated('nome'),
            'guard_name' => config('auth.defaults.guard', 'web'),
            'descricao' => $request->validated('descricao') ?: null,
        ]);
        $perfil->definirPermissoes($request->permissoes());

        return response()->json($this->item($this->recarregar($perfil), $request->user()), 201);
    }

    public function update(PerfilRequest $request, Perfil $perfil): JsonResponse
    {
        $permissoes = $request->permissoes();

        // Evita que alguém tire de si mesmo o acesso a esta tela.
        if ($request->user()->hasRole($perfil->name) && ! in_array('usuarios.gerenciar', $permissoes, true)) {
            throw ValidationException::withMessages([
                'permissoes' => 'Você usa este perfil: tirar "'.Perfis::PERMISSOES['usuarios.gerenciar'].'" tiraria o seu próprio acesso a esta tela. Peça a outro administrador.',
            ]);
        }

        // O deploy procura os perfis prontos pelo nome: renomear criaria outro igual.
        if (! $perfil->ehPadrao()) {
            $perfil->name = $request->validated('nome');
        }

        $perfil->descricao = $request->validated('descricao') ?: null;
        $perfil->save();
        $perfil->definirPermissoes($permissoes);

        return response()->json($this->item($this->recarregar($perfil), $request->user()));
    }

    public function destroy(Request $request, Perfil $perfil): JsonResponse
    {
        $this->authorize('delete', $perfil);

        $perfil->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Quando uma despesa precisa de aprovação. Devolve quantas despesas que
     * esperavam aprovação foram liberadas por deixarem de precisar dela.
     */
    public function regras(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('usuarios.gerenciar'), 403);

        $dados = $request->validate([
            'exigir' => ['required', 'boolean'],
            'aPartirDeCentavos' => ['nullable', 'required_if:exigir,true', 'integer', 'min:0', 'max:'.self::VALOR_MAXIMO],
            'incluirRecorrencias' => ['sometimes', 'boolean'],
            'aprovarAutomaticamente' => ['sometimes', 'boolean'],
            'toleranciaPercentual' => ['nullable', 'required_if_accepted:aprovarAutomaticamente', 'integer', 'min:0', 'max:'.RegrasDeAprovacao::TOLERANCIA_MAXIMA],
            'tetoAutomaticoCentavos' => ['nullable', 'required_if_accepted:aprovarAutomaticamente', 'integer', 'min:1', 'max:'.self::VALOR_MAXIMO],
        ], [
            'aPartirDeCentavos.required_if' => 'Informe a partir de qual valor (0,00 para todas).',
            'toleranciaPercentual.required_if_accepted' => 'Informe a diferença aceita, em %.',
            'toleranciaPercentual.max' => 'No máximo '.RegrasDeAprovacao::TOLERANCIA_MAXIMA.'%.',
            'tetoAutomaticoCentavos.required_if_accepted' => 'Informe até que valor o sistema aprova sozinho.',
            'tetoAutomaticoCentavos.min' => 'Informe até que valor o sistema aprova sozinho.',
        ]);

        // Desligar não apaga o que estava configurado: ligar de novo traz os mesmos valores.
        $atuais = RegrasDeAprovacao::atuais();
        $exigir = (bool) $dados['exigir'];
        $recorrencias = $exigir ? (bool) ($dados['incluirRecorrencias'] ?? false) : $atuais->incluirRecorrencias;
        $automatica = $exigir && $recorrencias ? (bool) ($dados['aprovarAutomaticamente'] ?? false) : $atuais->aprovarAutomaticamente;

        $regras = new RegrasDeAprovacao(
            exigir: $exigir,
            aPartirDeCentavos: $exigir ? (int) $dados['aPartirDeCentavos'] : $atuais->aPartirDeCentavos,
            incluirRecorrencias: $recorrencias,
            aprovarAutomaticamente: $automatica,
            toleranciaPercentual: $exigir && $recorrencias && $automatica ? (int) $dados['toleranciaPercentual'] : $atuais->toleranciaPercentual,
            tetoAutomaticoCentavos: $exigir && $recorrencias && $automatica ? (int) $dados['tetoAutomaticoCentavos'] : $atuais->tetoAutomaticoCentavos,
        );

        return response()->json([
            ...$regras->salvar(),
            'regras' => $regras->paraTela(),
        ]);
    }

    /**
     * Lembretes de aprovação, aviso aos administradores e aprovação pelo link do e-mail.
     */
    public function lembretes(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('usuarios.gerenciar'), 403);

        $dados = $request->validate([
            'lembrarDepoisDeHoras' => ['required', 'integer', Rule::in(Lembretes::HORAS)],
            'avisarAdministradoresDepoisDeHoras' => ['required', 'integer', Rule::in(Lembretes::HORAS_ESCALAR)],
            'aprovarPeloEmail' => ['sometimes', 'boolean'],
            'tetoDoEmailCentavos' => ['nullable', 'integer', 'min:1', 'max:'.self::VALOR_MAXIMO],
        ], [
            'lembrarDepoisDeHoras.in' => 'Escolha uma das opções.',
            'avisarAdministradoresDepoisDeHoras.in' => 'Escolha uma das opções.',
            'tetoDoEmailCentavos.min' => 'Informe até que valor dá para decidir pelo e-mail.',
        ]);

        $atuais = Lembretes::atuais();
        $horas = (int) $dados['lembrarDepoisDeHoras'];
        // O link vai no lembrete: sem lembrete, a opção fica como estava.
        $peloEmail = $horas > 0 ? (bool) ($dados['aprovarPeloEmail'] ?? false) : $atuais->aprovarPeloEmail;

        if ($horas > 0 && $peloEmail && empty($dados['tetoDoEmailCentavos'])) {
            throw ValidationException::withMessages(['tetoDoEmailCentavos' => 'Informe até que valor dá para decidir pelo e-mail.']);
        }

        $lembretes = new Lembretes(
            lembrarDepoisDeHoras: $horas,
            avisarAdministradoresDepoisDeHoras: (int) $dados['avisarAdministradoresDepoisDeHoras'],
            aprovarPeloEmail: $peloEmail,
            tetoDoEmailCentavos: $horas > 0 && $peloEmail ? (int) $dados['tetoDoEmailCentavos'] : $atuais->tetoDoEmailCentavos,
        );
        $lembretes->salvar();

        return response()->json(['lembretes' => $lembretes->paraTela()]);
    }

    private function recarregar(Perfil $perfil): Perfil
    {
        return $perfil->refresh()->load('permissions')->loadCount('users');
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Perfil $perfil, User $eu): array
    {
        $permissoes = $perfil->ehAdministrador() ? array_keys(Perfis::PERMISSOES) : $perfil->nomesDasPermissoes();

        return [
            'id' => $perfil->id,
            'nome' => $perfil->name,
            'descricao' => $perfil->descricao,
            'administrador' => $perfil->ehAdministrador(),
            'padrao' => $perfil->ehPadrao(),
            'permissoes' => $permissoes,
            'rotulos' => Perfis::rotulos($permissoes),
            'usuarios' => (int) $perfil->users_count,
            'meu' => $eu->hasRole($perfil->name),
            'pode' => [
                'editar' => $eu->can('update', $perfil),
                'excluir' => $eu->can('delete', $perfil),
            ],
        ];
    }
}
