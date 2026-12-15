<?php

namespace App\Http\Controllers\Dados;

use App\Exceptions\OperacaoInvalida;
use App\Http\Controllers\Controller;
use App\Http\Requests\UsuarioRequest;
use App\Models\User;
use App\Support\Perfis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela de usuários: listar, criar, editar e redefinir o 2FA. Ninguém é
 * excluído (quem sai é desativado) e ninguém muda o próprio perfil nem se
 * desativa por esta tela: o servidor ignora esses dois campos para si mesmo.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);
        $eu = $request->user();

        return response()->json([
            'usuarios' => User::query()->with('roles')->orderBy('name')->get()
                ->map(fn (User $usuario): array => $this->item($usuario, $eu))
                ->values(),
            'perfis' => collect(Perfis::opcoes())
                ->map(fn (string $rotulo, string $nome): array => ['id' => $nome, 'nome' => $rotulo])
                ->values(),
        ]);
    }

    public function store(UsuarioRequest $request): JsonResponse
    {
        $dados = $request->validated();

        $usuario = User::create([
            'name' => $dados['nome'],
            'email' => $dados['email'],
            'password' => $dados['senha'],
            'ativo' => (bool) ($dados['ativo'] ?? true),
        ]);
        $usuario->definirPerfil($dados['perfil']);

        return response()->json($this->item($usuario->refresh()->load('roles'), $request->user()), 201);
    }

    public function update(UsuarioRequest $request, User $usuario): JsonResponse
    {
        $dados = $request->validated();
        $proprio = $usuario->is($request->user());

        $usuario->name = $dados['nome'];
        $usuario->email = $dados['email'];

        if (filled($dados['senha'] ?? null)) {
            $usuario->password = $dados['senha'];
        }

        // Evita que um administrador tire o próprio acesso por engano.
        if (! $proprio && array_key_exists('ativo', $dados)) {
            $usuario->ativo = (bool) $dados['ativo'];
        }

        $usuario->save();

        if (! $proprio) {
            $usuario->definirPerfil($dados['perfil']);
        }

        return response()->json($this->item($usuario->refresh()->load('roles'), $request->user()));
    }

    /**
     * Para quem perdeu o celular e os códigos de recuperação: no próximo acesso,
     * a pessoa entra com a senha e configura o aplicativo de novo.
     */
    public function redefinirDoisFatores(Request $request, User $usuario): JsonResponse
    {
        $this->authorize('update', $usuario);

        if (blank($usuario->app_authentication_secret)) {
            throw new OperacaoInvalida('Este usuário ainda não configurou o 2FA.');
        }

        $usuario->saveAppAuthenticationSecret(null);
        $usuario->saveAppAuthenticationRecoveryCodes(null);

        activity('usuarios')
            ->performedOn($usuario)
            ->event('2fa_redefinido')
            ->log('2fa_redefinido');

        return response()->json($this->item($usuario->refresh()->load('roles'), $request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function item(User $usuario, User $eu): array
    {
        return [
            'id' => $usuario->id,
            'nome' => $usuario->name,
            'email' => $usuario->email,
            'perfil' => $usuario->perfil(),
            'ativo' => (bool) $usuario->ativo,
            'doisFatores' => filled($usuario->app_authentication_secret),
            'ultimoAcesso' => $usuario->ultimo_acesso_em?->format('d/m/Y H:i'),
            'eu' => $usuario->is($eu),
        ];
    }
}
