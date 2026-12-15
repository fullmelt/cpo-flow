@extends('layouts.base')

@section('titulo', 'Relatórios · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Relatórios" />

  <main class="pagina pagina-relatorios" id="conteudo" tabindex="-1">
    <form class="filtros-painel filtros-relatorio" id="filtros" aria-label="O que o relatório mostra">
      <div class="campo">
        <label for="rl-base">Somar</label>
        <select id="rl-base" name="base"></select>
      </div>
      <div class="campo">
        <label for="rl-agrupar">Agrupar por</label>
        <select id="rl-agrupar" name="agrupar"></select>
      </div>
      <div class="campo campo-mes">
        <label for="rl-de">De</label>
        <select id="rl-de" name="de"></select>
      </div>
      <div class="campo campo-mes">
        <label for="rl-ate">Até</label>
        <select id="rl-ate" name="ate"></select>
      </div>
    </form>

    <div id="relatorio" class="relatorio" aria-live="polite" aria-busy="true">
      <ul class="indicadores" id="indicadores"><li class="carregando">Carregando…</li></ul>

      <section class="cartao cartao-relatorio" aria-labelledby="rl-titulo">
        <div class="bloco-cab bloco-cab-quebra">
          <div>
            <h2 id="rl-titulo">Relatório</h2>
            <p class="cartao-sub" id="rl-sub"></p>
          </div>
          <div class="bloco-cab-acoes" id="rl-exportar" hidden>
            <a class="btn btn-sec btn-p" id="rl-xlsx" href="#" download>Baixar Excel</a>
            <a class="btn btn-sec btn-p" id="rl-csv" href="#" download>Baixar CSV</a>
          </div>
        </div>
        <div class="tabela-relatorio" id="rl-tabela" tabindex="0" role="region" aria-labelledby="rl-titulo"></div>
      </section>
    </div>
  </main>

  @include('telas.partes.comuns', ['atual' => 'relatorios'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'relatorios'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
