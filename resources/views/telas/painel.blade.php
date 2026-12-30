@extends('layouts.base')

@section('titulo', 'Painel · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Painel" />

  <main class="pagina pagina-painel" id="conteudo" tabindex="-1">
    <form class="filtros-painel" id="filtros" aria-label="Recorte do painel">
      <div class="campo">
        <label for="pn-mes">Mês de competência</label>
        <select id="pn-mes" name="mes"></select>
      </div>
      <div class="campo">
        <label for="pn-centro">Centro de custo</label>
        <select id="pn-centro" name="centroCustoId"></select>
      </div>
    </form>

    <div id="painel" class="painel" aria-live="polite" aria-busy="true">
      <section aria-labelledby="ind-t">
        <h2 id="ind-t" class="sr-only">Indicadores</h2>
        <ul class="indicadores" id="indicadores"><li class="carregando">Carregando…</li></ul>
      </section>

      <section class="cartao" aria-labelledby="g-mes-t">
        <h2 id="g-mes-t">Gasto por competência</h2>
        <p class="cartao-sub">12 meses até o mês escolhido. Canceladas ficam de fora; as que aguardam valor ainda não somam.</p>
        <div class="grafico grafico-colunas" id="g-mes"></div>
      </section>

      <div class="grade-graficos">
        <section class="cartao" aria-labelledby="g-cat-t">
          <h2 id="g-cat-t">Por categoria</h2>
          <p class="cartao-sub" id="g-cat-sub">Gasto do mês escolhido; subcategorias somam na categoria de cima.</p>
          <div class="grafico grafico-barras" id="g-cat"></div>
        </section>
        <section class="cartao" aria-labelledby="g-cc-t">
          <h2 id="g-cc-t">Por centro de custo</h2>
          <p class="cartao-sub" id="g-cc-sub">Gasto do mês escolhido.</p>
          <div class="grafico grafico-barras" id="g-cc"></div>
        </section>
      </div>

      <section aria-labelledby="desemp-t">
        <div class="titulo-secao">
          <h2 id="desemp-t">Desempenho do processo</h2>
          <p class="cartao-sub" id="desemp-sub"></p>
        </div>
        <ul class="indicadores" id="desempenho"></ul>
      </section>

      <section class="cartao" aria-labelledby="g-acr-t">
        <h2 id="g-acr-t">Acréscimos por atraso</h2>
        <p class="cartao-sub">Quanto se pagou a mais que o valor da despesa (juros, multa) nos pagamentos feitos depois do vencimento, pela data do pagamento.</p>
        <div class="grafico grafico-colunas" id="g-acr"></div>
      </section>

      <section class="cartao" aria-labelledby="venc-t">
        <h2 id="venc-t">Próximos vencimentos</h2>
        <p class="cartao-sub" id="venc-sub"></p>
        <ul class="itens vencimentos" id="vencimentos"></ul>
        <p class="dica" id="venc-mais" hidden></p>
      </section>
    </div>
  </main>

  <div class="dica-grafico" id="dica-grafico" role="tooltip" hidden></div>
  @include('telas.partes.comuns', ['atual' => 'painel'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'graficos', 'painel'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
