@extends('layouts.base')

@section('titulo', 'Lista de despesas · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}"
  data-detalhe="{{ url('despesas') }}/__ID__"
  data-exportar="{{ route('despesas.exportar') }}">
  <x-topo titulo="Lista de despesas">
    @can('create', \App\Models\Despesa::class)
      <button type="button" class="btn btn-pri btn-add" data-acao="nova">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Despesa</span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab bloco-cab-quebra">
        <h2 id="lista-t">Todas as despesas</h2>
        <div class="bloco-cab-acoes">
          <details class="exportar" id="exportar">
            <summary class="btn btn-sec btn-p">Exportar</summary>
            <div class="exportar-menu">
              <a href="{{ route('despesas.exportar') }}" data-formato="xlsx" download>Excel (.xlsx)</a>
              <a href="{{ route('despesas.exportar', ['formato' => 'csv']) }}" data-formato="csv" download>CSV</a>
              <p class="dica">A aba, a busca e os filtros de agora, todas as páginas.</p>
            </div>
          </details>
          @can('importar', \App\Models\Despesa::class)
            <a class="btn btn-sec btn-p" href="{{ route('importar-planilha') }}">Importar planilha</a>
          @endcan
          @can('despesas.editar')
            <button type="button" class="btn btn-sec btn-p" data-acao="modo-selecao" aria-pressed="false"
              title="Selecionar contas para mover para outro mês">Selecionar</button>
          @endcan
        </div>
      </div>

      <form class="lista-ferramentas" id="form-lista" role="search" aria-label="Buscar e filtrar despesas">
        <div class="lista-busca">
          <label class="busca">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            <span class="sr">Buscar por descrição, fornecedor ou nº do documento</span>
            <input type="search" id="busca" name="busca" placeholder="Buscar despesa" title="Busca na descrição, no fornecedor e no nº do documento" autocomplete="off">
          </label>
          <button type="button" class="btn btn-sec" data-acao="alternar-filtros" aria-expanded="false" aria-controls="lista-filtros">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            <span>Filtros</span><span class="cont" id="filtros-cont"></span>
          </button>
        </div>

        <div class="lista-filtros" id="lista-filtros" hidden>
          <div class="campo">
            <label for="f-fornecedor">Fornecedor</label>
            <select id="f-fornecedor" name="fornecedor"></select>
          </div>
          <div class="campo">
            <label for="f-categoria">Categoria</label>
            <select id="f-categoria" name="categoria"></select>
            <p class="dica">Inclui as categorias de dentro.</p>
          </div>
          <div class="campo">
            <label for="f-centro">Centro de custo</label>
            <select id="f-centro" name="centro"></select>
          </div>
          <div class="campo">
            <label for="f-aprovacao">Aprovação</label>
            <select id="f-aprovacao" name="aprovacao"></select>
          </div>
          <div class="campo">
            <label for="f-recorrencia">Recorrência</label>
            <select id="f-recorrencia" name="recorrencia"></select>
          </div>
          <div class="campo" id="campo-planilha" hidden>
            <label for="f-planilha">Planilha importada</label>
            <select id="f-planilha" name="planilha"></select>
          </div>
          <fieldset class="campo periodo">
            <legend>Vencimento</legend>
            <div class="grade-2">
              <label><span class="sr">Vencimento de</span><input type="date" name="vencimentoDe" aria-label="Vencimento de"></label>
              <label><span class="sr">Vencimento até</span><input type="date" name="vencimentoAte" aria-label="Vencimento até"></label>
            </div>
          </fieldset>
          <fieldset class="campo periodo">
            <legend>Competência</legend>
            <div class="grade-2">
              <label><span class="sr">Competência de</span><input type="month" name="competenciaDe" aria-label="Competência de"></label>
              <label><span class="sr">Competência até</span><input type="month" name="competenciaAte" aria-label="Competência até"></label>
            </div>
          </fieldset>
          <div class="lista-filtros-acoes">
            <button type="button" class="btn btn-texto" data-acao="limpar-filtros">Limpar filtros</button>
          </div>
        </div>

        <div class="filtros" id="abas" role="group" aria-label="Mostrar"></div>
      </form>

      <div class="lista-resumo">
        <p id="lista-total" aria-live="polite"></p>
        <label class="lista-ordem">
          <span>Ordenar por</span>
          <select id="ordem" aria-label="Ordenar por">
            <option value="vencimento:asc">Vencimento (mais antigo)</option>
            <option value="vencimento:desc">Vencimento (mais recente)</option>
            <option value="valor:desc">Valor (maior)</option>
            <option value="valor:asc">Valor (menor)</option>
            <option value="descricao:asc">Descrição (A–Z)</option>
            <option value="competencia:desc">Competência (mais recente)</option>
          </select>
        </label>
      </div>

      <div class="lista-despesas" id="lista" aria-live="polite"><p class="carregando">Carregando…</p></div>
      <nav class="paginacao" id="paginacao" aria-label="Páginas" hidden></nav>
    </section>
  </main>

  @can('despesas.editar')
  <div id="barra-selecao" class="barra-selecao" role="region" aria-label="Contas selecionadas" hidden>
    <p id="sel-resumo" aria-live="polite">Toque nas contas para selecionar</p>
    <div class="barra-selecao-acoes">
      <button type="button" class="btn btn-texto btn-p" data-acao="selecionar-todas">Todas da página</button>
      <button type="button" class="btn btn-sec btn-p" data-acao="modo-selecao">Cancelar</button>
      <button type="button" class="btn btn-pri btn-p" data-acao="mover-selecao" disabled>Mover para outro mês</button>
    </div>
  </div>
  @endcan

  @include('telas.partes.despesa-janelas')
  @include('telas.partes.comuns', ['atual' => 'despesas'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'acoes-despesa', 'lista-de-despesas'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
