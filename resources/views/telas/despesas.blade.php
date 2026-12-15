@extends('layouts.base')

@section('titulo', 'Contas do mês · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-detalhe="{{ url('despesas') }}/__ID__"
  data-lista="{{ route('despesas') }}"
  data-mes-hoje="{{ now()->format('Y-m') }}">
  @include('telas.despesas.cabecalho')
  @include('telas.despesas.conteudo')
  @include('telas.despesas.modais')
  @include('telas.partes.comuns', ['atual' => 'inicio'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'contas', 'ui', 'tela', 'acoes-despesa', 'despesas'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
