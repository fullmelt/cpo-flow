@extends('layouts.base')

@section('titulo', $tipo->titulo().' · CPO Flow')

@section('conteudo')
@php($painel = \Filament\Facades\Filament::getPanel('app'))
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ $painel->getLoginUrl() }}"
  data-tipo="{{ $tipo->value }}">
  <x-topo titulo="Cadastros">
    @can('create', $tipo->model())
      <button type="button" class="btn btn-pri btn-add" data-acao="novo">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Novo</span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    <nav class="abas" aria-label="Tipo de cadastro">
      @foreach (\App\Cadastros\TipoDeCadastro::cases() as $aba)
        @can('viewAny', $aba->model())
          <a href="{{ route('cadastros', $aba->value) }}" @if ($aba === $tipo) aria-current="page" @endif>{{ $aba->titulo() }}</a>
        @endcan
      @endforeach
    </nav>

    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">{{ $tipo->titulo() }}</h2>
      </div>
      <x-busca-e-filtros rotulo="Buscar {{ mb_strtolower($tipo->titulo()) }}" :filtros="$tipo === \App\Cadastros\TipoDeCadastro::Categorias || $tipo === \App\Cadastros\TipoDeCadastro::ContasDePagamento
        ? ['ativos' => 'Ativas', 'inativos' => 'Inativas', 'todos' => 'Todas']
        : ['ativos' => 'Ativos', 'inativos' => 'Inativos', 'todos' => 'Todos']" />
      @if ($tipo === \App\Cadastros\TipoDeCadastro::Categorias)
        <p class="nota-lista">Subcategorias aparecem logo abaixo da categoria de cima. Categoria é o único cadastro que se exclui; os outros se desativam.</p>
      @else
        <p class="nota-lista">Cadastro que não se usa mais é desativado: some dos formulários e as despesas antigas continuam apontando para ele.</p>
      @endif
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  @include('telas.cadastros.modais')
  @include('telas.partes.comuns', ['atual' => 'cadastros.'.$tipo->value])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'cadastros'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
