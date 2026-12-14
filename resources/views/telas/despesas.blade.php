@extends('layouts.base')

@section('titulo', 'Contas do mês · CPO Flow')

@section('conteudo')
@php($painel = \Filament\Facades\Filament::getPanel('app'))
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ $painel->getLoginUrl() }}"
  data-detalhe="{{ \App\Filament\Resources\Despesas\DespesaResource::getUrl('view', ['record' => '__ID__']) }}"
  data-lista="{{ \App\Filament\Resources\Despesas\DespesaResource::getUrl('lista') }}"
  data-mes-hoje="{{ now()->format('Y-m') }}">
  @include('telas.despesas.cabecalho')
  @include('telas.despesas.conteudo')
  @include('telas.despesas.modais')
  @include('telas.partes.comuns', ['atual' => 'inicio'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'contas', 'ui', 'tela', 'despesas'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
