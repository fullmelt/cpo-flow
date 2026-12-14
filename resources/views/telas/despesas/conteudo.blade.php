<main class="pagina" id="conteudo" tabindex="-1">

  <div id="aviso-atrasadas" class="aviso-topo" role="status" hidden></div>

  <section id="resumo" class="resumo" aria-label="Resumo do mês"><p class="carregando">Carregando…</p></section>

  <section class="bloco" aria-labelledby="t-despesas">
    <div class="bloco-cab">
      <h2 id="t-despesas">Despesas por categoria</h2>
      <div class="bloco-cab-acoes">
        @can('despesas.editar')
          <button type="button" class="btn btn-sec btn-p" data-acao="modo-selecao" aria-pressed="false"
            title="Selecionar contas para mover para outro mês">Selecionar</button>
        @endcan
      </div>
    </div>

    <div class="filtros" role="group" aria-label="Mostrar">
      <button type="button" class="chip" data-filtro="todas" aria-pressed="true">Todas <span class="cont" data-cont="todas"></span></button>
      <button type="button" class="chip" data-filtro="pendentes" aria-pressed="false">Pendentes <span class="cont" data-cont="pendentes"></span></button>
      <button type="button" class="chip" data-filtro="atrasadas" aria-pressed="false">Atrasadas <span class="cont" data-cont="atrasadas"></span></button>
      <button type="button" class="chip" data-filtro="pagas" aria-pressed="false">Pagas <span class="cont" data-cont="pagas"></span></button>
      <button type="button" class="chip" data-filtro="aprovacao" aria-pressed="false">Em aprovação <span class="cont" data-cont="aprovacao"></span></button>
    </div>

    <div id="categorias" class="categorias"></div>
  </section>

  <footer class="rodape">
    <p>Quer filtrar por fornecedor, centro de custo ou período? Use a
      <a href="{{ \App\Filament\Resources\Despesas\DespesaResource::getUrl('lista') }}">lista de despesas</a>.</p>
  </footer>
</main>

@can('despesas.editar')
<div id="barra-selecao" class="barra-selecao" role="region" aria-label="Contas selecionadas" hidden>
  <p id="sel-resumo" aria-live="polite">Toque nas contas para selecionar</p>
  <div class="barra-selecao-acoes">
    <button type="button" class="btn btn-texto btn-p" data-acao="selecionar-todas">Todas</button>
    <button type="button" class="btn btn-sec btn-p" data-acao="modo-selecao">Cancelar</button>
    <button type="button" class="btn btn-pri btn-p" data-acao="mover-selecao" disabled>Mover para outro mês</button>
  </div>
</div>
@endcan

<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
