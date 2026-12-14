@extends('layouts.base')

@section('titulo', 'Importar planilha · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Importar planilha">
    <a class="btn btn-sec btn-add" href="{{ route('dados.planilhas.modelo') }}" download title="Planilha com as colunas que o sistema reconhece" aria-label="Baixar planilha-modelo">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
      <span>Planilha<span class="so-largo">-modelo</span></span>
    </a>
  </x-topo>

  <main class="pagina pagina-importar" id="conteudo" tabindex="-1">
    <ol class="passos-importacao" aria-label="Etapas">
      <li data-etapa="1" aria-current="step"><span>1</span> Arquivo</li>
      <li data-etapa="2"><span>2</span> Colunas</li>
      <li data-etapa="3"><span>3</span> Prévia</li>
    </ol>

    <div class="aviso-busca ok" id="resultado" role="status" aria-live="polite" hidden></div>

    {{-- 1. Arquivo --}}
    <section class="cartao" id="etapa-1" aria-labelledby="etapa-1-t">
      <h2 id="etapa-1-t">Enviar a planilha</h2>
      <p class="cartao-sub">Uma despesa por linha, com os nomes das colunas na primeira linha. Use a planilha que vocês já têm ou a planilha-modelo (botão no alto). Nada é gravado antes da última etapa.</p>
      <form id="form-arquivo" novalidate>
        <div class="campo">
          <label for="imp-arquivo">Planilha</label>
          <input id="imp-arquivo" name="planilha" type="file" accept=".xlsx,.ods,.csv,.txt" required>
          <p class="dica" id="imp-arquivo-dica">Excel (.xlsx), LibreOffice (.ods) ou CSV, até 5 MB. Só a primeira aba é lida.</p>
          <p class="erro" data-erro="planilha"></p>
        </div>
        <div class="acoes-etapa">
          <button type="submit" class="btn btn-pri">Enviar e continuar</button>
        </div>
      </form>
    </section>

    {{-- 2. Colunas --}}
    <section class="cartao" id="etapa-2" aria-labelledby="etapa-2-t" hidden>
      <h2 id="etapa-2-t">Qual coluna é qual</h2>
      <p class="cartao-sub">Já escolhemos as colunas cujos nomes reconhecemos. Confira e escolha as que faltam. Coluna em "Não importar" fica de fora.</p>
      <div>
        <h3 class="ficha-t">Primeiras linhas de <span id="imp-nome"></span></h3>
        <div class="rolagem"><table class="tabela" id="imp-amostra"></table></div>
        <p class="dica" id="imp-linhas"></p>
      </div>
      <form id="form-colunas" novalidate>
        <div class="grade-colunas" id="imp-colunas"></div>
        <fieldset class="grupo-form">
          <legend>Linhas sem categoria</legend>
          <div class="campo">
            <label for="imp-categoria">Categoria para as linhas sem categoria <span class="opcional">opcional</span></label>
            <select id="imp-categoria" name="categoriaPadraoId"></select>
            <p class="dica">Sem ela, linha sem categoria fica de fora.</p>
            <p class="erro" data-erro="categoriaPadraoId"></p>
          </div>
        </fieldset>
        <div class="acoes-etapa">
          <button type="button" class="btn btn-sec" data-acao="etapa" data-etapa="1">Trocar o arquivo</button>
          <span class="espaco"></span>
          <button type="submit" class="btn btn-pri">Ver a prévia</button>
        </div>
      </form>
    </section>

    {{-- 3. Prévia --}}
    <section class="cartao" id="etapa-3" aria-labelledby="etapa-3-t" hidden>
      <h2 id="etapa-3-t">Conferir e importar</h2>
      <div id="imp-previa"></div>
      <div class="acoes-etapa">
        <button type="button" class="btn btn-sec" data-acao="etapa" data-etapa="2">Voltar às colunas</button>
        <span class="espaco"></span>
        <button type="button" class="btn btn-pri" data-acao="importar">Importar</button>
      </div>
    </section>

    <section class="bloco" aria-labelledby="historico-t">
      <div class="bloco-cab"><h2 id="historico-t">Planilhas já importadas</h2></div>
      <p class="nota-lista">As dez mais recentes. Importar de novo a mesma planilha não duplica: o que já existe fica de fora.</p>
      <ul id="historico" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  @include('telas.partes.comuns', ['atual' => 'importar-planilha'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'importar-planilha'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
