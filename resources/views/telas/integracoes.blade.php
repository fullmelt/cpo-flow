@extends('layouts.base')

@section('titulo', 'Integrações · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Integrações" />

  <main class="pagina" id="conteudo" tabindex="-1">
    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">Sistemas de fora</h2>
      </div>
      <p class="nota-lista">As chaves ficam guardadas criptografadas e nunca voltam para a tela. Nunca mande uma chave por e-mail ou chat: cole direto aqui.</p>
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  @include('telas.integracoes.modais')
  @include('telas.partes.comuns', ['atual' => 'integracoes'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'integracoes'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
