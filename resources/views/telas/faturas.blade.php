@extends('layouts.base')

@section('titulo', 'Faturas recebidas · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-inicio="{{ route('inicio') }}">
  <x-topo titulo="Faturas recebidas">
    @can('buscar', \App\Models\FaturaRecebida::class)
      <button type="button" class="btn btn-sec btn-add" data-acao="buscar" title="Conferir a pasta do Drive agora" aria-label="Buscar no Drive">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
        <span>Buscar<span class="so-largo"> no Drive</span></span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">PDFs que chegaram pela pasta do Drive</h2>
      </div>
      <x-busca-e-filtros rotulo="Buscar fatura" :filtros="['pendentes' => 'Para conferir', 'lancadas' => 'Lançadas', 'descartadas' => 'Descartadas', 'todas' => 'Todas']" />
      <p class="nota-lista">O sistema lança sozinho quando acha a despesa aguardando valor do fornecedor e do mês; quando não tem certeza, a fatura fica aqui para conferir.</p>
      <div class="aviso-busca" id="aviso-busca" role="status" aria-live="polite" hidden></div>
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
      <p class="nota-lista" id="nota-limite" hidden></p>
    </section>
  </main>

  @include('telas.faturas.modais')
  @include('telas.partes.comuns', ['atual' => 'faturas'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'faturas'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
