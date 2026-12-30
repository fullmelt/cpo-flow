@extends('layouts.base')

@section('titulo', 'Aprovações · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-detalhe="{{ url('despesas') }}/__ID__">
  <x-topo titulo="Aprovações" />

  <main class="pagina" id="conteudo" tabindex="-1">
    <section class="bloco" aria-labelledby="fila-t">
      <div class="bloco-cab bloco-cab-quebra">
        <div>
          <h2 id="fila-t">Para aprovar</h2>
          <p class="sub" id="fila-resumo" aria-live="polite"></p>
        </div>
        <div class="bloco-cab-acoes">
          <button type="button" class="btn btn-sec btn-p" data-acao="selecionar-sem-alerta"
            title="Marca as despesas que o sistema conferiu e não achou nada">Selecionar as sem alerta</button>
          <button type="button" class="btn btn-texto btn-p" data-acao="atalhos" aria-haspopup="dialog">Atalhos do teclado</button>
        </div>
      </div>
      <div class="fila-indicadores" id="fila-indicadores" aria-label="Por alerta"></div>
      <ul class="fila" id="fila" aria-live="polite" aria-label="Despesas aguardando aprovação"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  <div id="barra-lote" class="barra-selecao" role="region" aria-label="Despesas selecionadas" hidden>
    <p id="lote-resumo" aria-live="polite"></p>
    <div class="barra-selecao-acoes">
      <button type="button" class="btn btn-sec btn-p" data-acao="limpar-selecao">Limpar</button>
      <button type="button" class="btn btn-pri btn-p" data-acao="aprovar-lote">Aprovar selecionadas</button>
    </div>
  </div>

  <dialog id="dlg-atalhos" class="folha folha-p" aria-labelledby="dlg-atalhos-t">
    <x-folha-cab id="dlg-atalhos" titulo="Atalhos do teclado" />
    <div class="folha-corpo">
      <dl class="atalhos">
        <dt><kbd>J</kbd> ou <kbd>↓</kbd></dt><dd>Próxima despesa</dd>
        <dt><kbd>K</kbd> ou <kbd>↑</kbd></dt><dd>Despesa anterior</dd>
        <dt><kbd>A</kbd></dt><dd>Aprovar (pede confirmação)</dd>
        <dt><kbd>R</kbd></dt><dd>Recusar (pede o motivo)</dd>
        <dt><kbd>X</kbd></dt><dd>Selecionar ou tirar da seleção</dd>
        <dt><kbd>O</kbd></dt><dd>Abrir a página da despesa</dd>
        <dt><kbd>?</kbd></dt><dd>Mostrar estes atalhos</dd>
      </dl>
    </div>
  </dialog>

  @include('telas.partes.despesa-janelas')
  @include('telas.partes.comuns', ['atual' => 'aprovacoes'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'acoes-despesa', 'aprovacoes'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
