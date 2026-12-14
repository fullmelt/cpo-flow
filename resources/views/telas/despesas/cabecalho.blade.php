<header class="topo">
  <div class="topo-in">
    <a class="marca" href="{{ route('inicio') }}">
      <x-marca-simbolo />
      <span>CPO <b>Flow</b></span>
    </a>

    <nav class="mes-nav" aria-label="Mês de referência">
      <button type="button" class="icone" data-acao="mes-anterior" aria-label="Mês anterior">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
      </button>
      <button type="button" class="mes-atual" data-acao="abrir-seletor-mes" aria-haspopup="dialog">
        <span id="mes-rotulo">Mês</span>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10l5 5 5-5"/></svg>
      </button>
      <button type="button" class="icone" data-acao="mes-proximo" aria-label="Próximo mês">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>
      </button>
    </nav>

    <div class="topo-acoes">
      <button type="button" class="icone" data-acao="alternar-tema" aria-label="Mudar tema">
        <svg class="so-claro" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>
        <svg class="so-escuro" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/></svg>
      </button>
      <button type="button" class="icone" data-acao="abrir-menu" aria-haspopup="dialog" aria-label="Menu" title="Menu">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
      @can('create', \App\Models\Despesa::class)
        <button type="button" class="btn btn-pri btn-add" data-acao="nova">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          <span>Despesa</span>
        </button>
      @endcan
    </div>
  </div>
</header>
