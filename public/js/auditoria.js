/**
 * CPO Flow — trilhas de auditoria (resources/views/telas/auditoria.blade.php):
 * ações (com antes e depois de cada campo) e acessos. Só leitura. Os filtros
 * ficam no endereço, para o link poder ser mandado a alguém.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const ACOES = app.dataset.trilha === 'acoes';
  const CAMINHO = ACOES ? 'auditoria/acoes' : 'auditoria/acessos';
  const CAMPOS = ACOES ? ['evento', 'tipo', 'quem', 'de', 'ate'] : ['evento', 'usuario', 'busca', 'de', 'ate'];
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, toast } = T;

  const form = $('#form-filtros');
  const tela = { dados: null, opcoes: null, pedido: 0 };
  const plural = (n, um, varios) => `${n.toLocaleString('pt-BR')} ${n === 1 ? um : varios}`;

  function params() {
    return new URLSearchParams(root.location.search);
  }

  function preencherFiltros() {
    const p = params();
    CAMPOS.forEach((c) => { if (form.elements[c]) form.elements[c].value = p.get(c) || ''; });
  }

  async function carregar() {
    const p = params();
    if (!tela.opcoes) p.set('opcoes', '1');
    const meu = ++tela.pedido;
    $('#lista').classList.add('recarregando');
    try {
      const d = await api.get(`${CAMINHO}?${p.toString()}`);
      if (meu !== tela.pedido) return;
      if (d.opcoes) {
        tela.opcoes = d.opcoes;
        montarOpcoes();
      }
      tela.dados = d;
      render();
    } catch (e) {
      if (meu !== tela.pedido) return;
      $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
    } finally {
      if (meu === tela.pedido) $('#lista').classList.remove('recarregando');
    }
  }

  function montarOpcoes() {
    const o = tela.opcoes;
    const p = params();
    $('#f-evento').innerHTML = UI.opcoes(o.eventos, p.get('evento') || '', 'Todos');
    if (ACOES) {
      $('#f-tipo').innerHTML = UI.opcoes(o.tipos, p.get('tipo') || '', 'Todos');
      $('#f-quem').innerHTML = UI.opcoes(o.usuarios, p.get('quem') || '', 'Todos');
    } else {
      $('#f-usuario').innerHTML = UI.opcoes(o.usuarios, p.get('usuario') || '', 'Todos');
    }
  }

  /** Muda os filtros no endereço (sem recarregar a página) e busca de novo. */
  function mudar(valores, manterPagina) {
    const p = params();
    Object.entries(valores).forEach(([k, v]) => { if (v) p.set(k, v); else p.delete(k); });
    if (!manterPagina) p.delete('pagina');
    const busca = p.toString();
    root.history.replaceState(null, '', busca ? `?${busca}` : root.location.pathname);
    carregar();
  }

  // ---------------- lista ----------------

  const TONS = { gray: 'selo-inativo', info: 'selo-aprovacao', warning: 'selo-pendente', danger: 'selo-atrasada' };

  function linhaAcao(a) {
    return `
      <li class="item">
        <button type="button" class="item-corpo" data-acao="ver" data-id="${a.id}" aria-label="Ver o detalhe: ${UI.esc(a.eventoRotulo)} em ${UI.esc(a.registro)}">
          <span class="item-nome"><span>${UI.esc(a.registro)}</span><span class="selo selo-texto selo-aprovacao">${UI.esc(a.eventoRotulo)}</span></span>
          <small>${UI.esc(a.quem || 'Sistema')} · ${UI.esc(a.quando)}</small>
          ${a.campos ? `<small class="trilha-campos">${UI.esc(a.campos)}</small>` : ''}
        </button>
      </li>`;
  }

  function linhaAcesso(a) {
    const quem = a.usuario || a.emailTentado || 'Desconhecido';
    const detalhe = [a.usuario && a.emailTentado && a.emailTentado !== quem ? `digitou ${a.emailTentado}` : '', a.ip ? `IP ${a.ip}` : '', a.quando]
      .filter(Boolean).join(' · ');
    return `
      <li class="item">
        <div class="item-corpo">
          <span class="item-nome"><span>${UI.esc(quem)}</span><span class="selo selo-texto ${TONS[a.tom] || 'selo-inativo'}">${UI.esc(a.eventoRotulo)}</span></span>
          <small>${UI.esc(detalhe)}</small>
          ${a.navegador ? `<small class="trilha-navegador" title="${UI.esc(a.navegador)}">${UI.esc(a.navegador)}</small>` : ''}
        </div>
      </li>`;
  }

  function render() {
    const d = tela.dados;
    $('#lista-total').innerHTML = `<b>${plural(d.quantidade, 'registro', 'registros')}</b>${d.paginas > 1 ? ` · página ${d.pagina} de ${d.paginas}` : ''}`;
    const filtrando = Object.keys(d.filtros || {}).length > 0;
    $('#lista').innerHTML = d.itens.length
      ? d.itens.map(ACOES ? linhaAcao : linhaAcesso).join('')
      : `<li class="vazio">${filtrando ? 'Nada encontrado com esses filtros.' : 'Nenhum registro ainda.'}</li>`;

    const nav = $('#paginacao');
    nav.hidden = d.paginas <= 1;
    nav.innerHTML = d.paginas <= 1 ? '' : `
      <button type="button" class="btn btn-sec btn-p" data-pagina="${d.pagina - 1}" ${d.pagina <= 1 ? 'disabled' : ''}>Mais novos</button>
      <span>Página ${d.pagina} de ${d.paginas}</span>
      <button type="button" class="btn btn-sec btn-p" data-pagina="${d.pagina + 1}" ${d.pagina >= d.paginas ? 'disabled' : ''}>Mais antigos</button>`;
  }

  // ---------------- detalhe de uma ação ----------------

  function verAcao(id) {
    const a = tela.dados && tela.dados.itens.find((i) => String(i.id) === String(id));
    if (!a) return;
    const tabela = a.alteracoes.length
      ? `<table class="tabela-alteracoes">
          <thead><tr><th scope="col">Campo</th><th scope="col">Antes</th><th scope="col">Depois</th></tr></thead>
          <tbody>${a.alteracoes.map((l) => `<tr><th scope="row">${UI.esc(l.campo)}</th><td>${UI.esc(l.antes)}</td><td>${UI.esc(l.depois)}</td></tr>`).join('')}</tbody>
        </table>`
      : '<p class="dica">Sem valores registrados.</p>';
    $('#dlg-acao-t').textContent = `${a.eventoRotulo}: ${a.registro}`;
    $('#acao-corpo').innerHTML = `
      <dl class="ficha">
        <div><dt>Quando</dt><dd>${UI.esc(a.quando)}</dd></div>
        <div><dt>Quem</dt><dd>${UI.esc(a.quem || 'Sistema (ação automática)')}</dd></div>
        <div><dt>Ação</dt><dd>${UI.esc(a.eventoRotulo)}</dd></div>
        <div><dt>Registro</dt><dd>${a.link ? `<a href="${UI.esc(a.link)}">${UI.esc(a.registro)}</a>` : UI.esc(a.registro)}</dd></div>
      </dl>
      <h3 class="ficha-t">Alterações</h3>
      ${tabela}`;
    $('#dlg-acao').showModal();
  }

  // ---------------- eventos ----------------

  form.addEventListener('change', (e) => {
    if (e.target.name === 'busca') return;
    mudar({ [e.target.name]: e.target.value });
  });
  form.addEventListener('submit', (e) => e.preventDefault());

  let espera = null;
  if (form.elements.busca) {
    form.elements.busca.addEventListener('input', (e) => {
      clearTimeout(espera);
      espera = setTimeout(() => mudar({ busca: e.target.value.trim() }), 350);
    });
  }

  doc.addEventListener('click', (e) => {
    const pagina = e.target.closest('[data-pagina]');
    if (pagina) {
      mudar({ pagina: Number(pagina.dataset.pagina) > 1 ? pagina.dataset.pagina : '' }, true);
      $('#lista-t').scrollIntoView({ block: 'start' });
      return;
    }
    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    if (btn.dataset.acao === 'ver') verAcao(btn.dataset.id);
    if (btn.dataset.acao === 'limpar-filtros') {
      form.reset();
      root.history.replaceState(null, '', root.location.pathname);
      CAMPOS.forEach((c) => { if (form.elements[c]) form.elements[c].value = ''; });
      carregar();
    }
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.dados && !T.ocupada()) carregar().catch(() => toast('Não foi possível atualizar.', true));
  });

  // ---------------- início ----------------

  preencherFiltros();
  carregar();
})(window);
