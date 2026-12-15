@extends('layouts.base')

@section('titulo', 'Usuários · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Usuários">
    @can('create', \App\Models\User::class)
      <button type="button" class="btn btn-pri btn-add" data-acao="novo">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Usuário</span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    @include('telas.administracao.abas', ['atual' => 'usuarios'])

    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab bloco-cab-quebra">
        <h2 id="lista-t">Quem entra no sistema</h2>
        <label class="lista-ordem">
          <span>Perfil</span>
          <select id="f-perfil"><option value="">Todos</option></select>
        </label>
      </div>
      <x-busca-e-filtros rotulo="Buscar usuário" :filtros="['ativos' => 'Ativos', 'inativos' => 'Desativados', 'todos' => 'Todos']" />
      <p class="nota-lista">Usuário não se exclui: quem sai é desativado, e a trilha de auditoria continua apontando para ele.</p>
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  {{-- Criar e editar usuário. --}}
  <dialog id="dlg-usuario" class="folha" aria-labelledby="dlg-usuario-t">
    <form id="form-usuario" novalidate>
      <x-folha-cab id="dlg-usuario" titulo="Novo usuário" />
      <div class="folha-corpo">
        <div class="grade-2">
          <div class="campo">
            <label for="usu-nome">Nome</label>
            <input id="usu-nome" name="nome" type="text" maxlength="255" autocomplete="off" required>
            <p class="erro" data-erro="nome"></p>
          </div>
          <div class="campo">
            <label for="usu-email">E-mail</label>
            <input id="usu-email" name="email" type="text" inputmode="email" maxlength="255" autocomplete="off" required>
            <p class="erro" data-erro="email"></p>
          </div>
        </div>
        <div class="campo">
          <label for="usu-senha" id="usu-senha-rotulo">Senha inicial</label>
          <div class="senha-campo">
            <input id="usu-senha" name="senha" type="password" autocomplete="new-password">
            <button type="button" class="btn btn-sec" data-acao="mostrar-senha" aria-pressed="false">Mostrar</button>
          </div>
          <p class="dica" id="usu-senha-dica">Mínimo de 12 caracteres, com letras e números. Passe à pessoa por um canal seguro; no primeiro acesso ela configura o 2FA.</p>
          <p class="erro" data-erro="senha"></p>
        </div>
        <fieldset class="campo">
          <legend>Perfil</legend>
          <div class="escolhas" id="usu-perfis"></div>
          <p class="dica" id="usu-perfil-dica" hidden>Você não muda o seu próprio perfil: peça a outro administrador.</p>
          <p class="erro" data-erro="perfil"></p>
        </fieldset>
        <div class="campo">
          <label class="caixa"><input type="checkbox" name="ativo" value="1" checked> Acesso ativo</label>
          <p class="dica" id="usu-ativo-dica">Desativar encerra a sessão da pessoa na próxima ação dela. O histórico é mantido.</p>
        </div>
        <p class="folha-nota" id="usu-situacao" hidden></p>
      </div>
      <footer class="folha-rodape">
        <button type="button" class="btn btn-perigo-txt" data-acao="redefinir-2fa" hidden>Redefinir 2FA</button>
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
        <button type="submit" class="btn btn-pri">Salvar</button>
      </footer>
    </form>
  </dialog>

  @include('telas.partes.comuns', ['atual' => 'usuarios'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'usuarios'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
