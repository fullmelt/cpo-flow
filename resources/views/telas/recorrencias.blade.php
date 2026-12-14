@extends('layouts.base')

@section('titulo', 'Recorrências · CPO Flow')

@section('conteudo')
@php($painel = \Filament\Facades\Filament::getPanel('app'))
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ $painel->getLoginUrl() }}"
  data-mes-hoje="{{ now()->format('Y-m') }}">
  <x-topo titulo="Recorrências">
    @can('create', \App\Models\Recorrencia::class)
      <button type="button" class="btn btn-pri btn-add" data-acao="nova">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Recorrência</span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">Despesas que se repetem todo mês</h2>
      </div>
      <x-busca-e-filtros rotulo="Buscar recorrência" :filtros="['ativas' => 'Ativas', 'inativas' => 'Inativas', 'todas' => 'Todas']" />
      <p class="nota-lista">Cada recorrência gera uma despesa por mês, sempre o mês corrente e o seguinte, que aparecem nas contas do mês. A que acabou ganha último mês ou é desativada; as despesas já geradas continuam.</p>
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  @include('telas.recorrencias.modais')
  @include('telas.partes.comuns', ['atual' => 'recorrencias'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'recorrencias'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
