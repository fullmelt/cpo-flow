@extends('layouts.base')

@section('titulo', 'Despesa · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-id="{{ $despesa->id }}"
  data-lista="{{ route('despesas') }}"
  data-detalhe="{{ url('despesas') }}/__ID__">
  <x-topo titulo="Despesa" />

  <main class="pagina pagina-detalhe" id="conteudo" tabindex="-1">
    <a class="voltar" href="{{ route('despesas') }}" id="voltar">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
      Lista de despesas
    </a>
    <div id="detalhe" class="detalhe" aria-live="polite"><p class="carregando">Carregando…</p></div>
  </main>

  @include('telas.partes.despesa-janelas')
  @include('telas.partes.comuns', ['atual' => 'despesas'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'acoes-despesa', 'despesa'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
