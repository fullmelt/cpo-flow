@extends('layouts.base')

@php($acoes = $trilha === 'acoes')
@section('titulo', ($acoes ? 'Trilha de ações' : 'Trilha de acessos').' · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-trilha="{{ $trilha }}">
  <x-topo titulo="Auditoria" />

  <main class="pagina" id="conteudo" tabindex="-1">
    <nav class="abas" aria-label="Trilhas de auditoria">
      @can('viewAny', \App\Models\AuditoriaAcesso::class)
        <a href="{{ route('auditoria.acessos') }}" @unless ($acoes) aria-current="page" @endunless>Trilha de acessos</a>
      @endcan
      @can('viewAny', \Spatie\Activitylog\Models\Activity::class)
        <a href="{{ route('auditoria.acoes') }}" @if ($acoes) aria-current="page" @endif>Trilha de ações</a>
      @endcan
    </nav>

    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">{{ $acoes ? 'Quem criou ou mudou o quê' : 'Quem entrou e quem tentou' }}</h2>
      </div>
      <p class="nota-lista">
        {{ $acoes
          ? 'Cada criação e alteração, com quem fez, quando e o valor de antes e de depois. "Sistema" é uma ação automática.'
          : 'Logins, saídas, senhas erradas, bloqueios por tentativas e sessões encerradas, com o endereço IP.' }}
        Estes registros não podem ser alterados nem apagados.
      </p>

      <form id="form-filtros" class="lista-filtros" novalidate>
        <div class="campo">
          <label for="f-evento">{{ $acoes ? 'Ação' : 'Evento' }}</label>
          <select id="f-evento" name="evento"></select>
        </div>
        @if ($acoes)
          <div class="campo">
            <label for="f-tipo">Tipo de registro</label>
            <select id="f-tipo" name="tipo"></select>
          </div>
          <div class="campo">
            <label for="f-quem">Quem</label>
            <select id="f-quem" name="quem"></select>
          </div>
        @else
          <div class="campo">
            <label for="f-usuario">Usuário</label>
            <select id="f-usuario" name="usuario"></select>
          </div>
          <div class="campo">
            <label for="f-busca">E-mail digitado ou IP</label>
            <input id="f-busca" name="busca" type="text" maxlength="100" autocomplete="off">
          </div>
        @endif
        <fieldset class="campo periodo">
          <legend>Período</legend>
          <div class="grade-2">
            <label><span class="sr">De</span><input type="date" name="de" aria-label="De"></label>
            <label><span class="sr">Até</span><input type="date" name="ate" aria-label="Até"></label>
          </div>
        </fieldset>
        <div class="lista-filtros-acoes">
          <button type="button" class="btn-link" data-acao="limpar-filtros">Limpar filtros</button>
        </div>
      </form>

      <div class="lista-resumo"><span id="lista-total" aria-live="polite"></span></div>
      <ul id="lista" class="itens lista-trilha" aria-live="polite"><li class="carregando">Carregando…</li></ul>
      <nav class="paginacao" id="paginacao" aria-label="Páginas" hidden></nav>
    </section>
  </main>

  @if ($acoes)
    {{-- Detalhe de uma ação: cada campo, com o valor de antes e o de depois. --}}
    <dialog id="dlg-acao" class="folha" aria-labelledby="dlg-acao-t">
      <x-folha-cab id="dlg-acao" titulo="Detalhe da ação" />
      <div class="folha-corpo" id="acao-corpo"></div>
      <footer class="folha-rodape">
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Fechar</button>
      </footer>
    </dialog>
  @endif

  @include('telas.partes.comuns', ['atual' => 'auditoria.'.$trilha])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'auditoria'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
