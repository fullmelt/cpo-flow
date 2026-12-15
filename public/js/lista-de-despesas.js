/**
 * CPO Flow — lista de despesas (/despesas): abas, busca, filtros, ordem e
 * páginas, tudo no endereço (?aba=&busca=&fornecedor=...) para dar para
 * voltar e mandar o link. As ações são as do CPO.acoesDespesa.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;
  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api, cadastros: () => tela.cadastros });
  const { $, $$, toast } = T;
  const urlDetalhe = (id) => app.dataset.detalhe.replace('__ID__', encodeURIComponent(id));
  const form = $('#form-lista');

  // Filtros que vão no endereço, na ordem em que aparecem lá.
  const CAMPOS = ['busca', 'fornecedor', 'categoria', 'centro', 'aprovacao', 'recorrencia', 'planilha',
    'vencimentoDe', 'vencimentoAte', 'competenciaDe', 'competenciaAte'];

  const tela = {
    params: lerEndereco(),
    dados: null,
    opcoes: null,
    cadastros: null,
    selecao: { ativo: false, ids: new Set() },
    pedido: 0
  };

  function lerEndereco() {
    const q = new URLSearchParams(root.location.search);
    const p = {};
    ['aba', 'ordem', 'direcao', 'pagina', ...CAMPOS].forEach((c) => { if (q.get(c)) p[c] = q.get(c); });
    return p;
  }

  function gravarEndereco() {
    const url = new URL(root.location.href);
    url.search = new URLSearchParams(tela.params).toString();
    root.history.replaceState(null, '', url);
    atualizarExportar();
  }

  // Os links de exportar levam a aba, a busca, os filtros e a ordem de agora (sem a página).
  function atualizarExportar() {
    $$('#exportar [data-formato]').forEach((a) => {
      const q = new URLSearchParams(tela.params);
      q.delete('pagina');
      q.set('formato', a.dataset.formato);
      a.href = `${app.dataset.exportar}?${q}`;
    });
  }

  const despesa = (id) => (tela.dados ? tela.dados.despesas.find((d) => String(d.id) === String(id)) : null);

  // ---------------- carregar ----------------

  async function carregar() {
    const pedido = ++tela.pedido;
    const q = new URLSearchParams(tela.params);
    if (!tela.opcoes) q.set('opcoes', '1');
    $('#lista').classList.add('recarregando');
    try {
      const dados = await api.get(`despesas?${q}`);
      if (pedido !== tela.pedido) return; // chegou depois de um pedido mais novo
      tela.dados = dados;
      if (dados.opcoes) { tela.opcoes = dados.opcoes; preencherFiltros(); }
      const existentes = new Set(dados.despesas.map((d) => d.id));
      tela.selecao.ids.forEach((id) => { if (!existentes.has(id)) tela.selecao.ids.delete(id); });
      render();
    } finally {
      if (pedido === tela.pedido) $('#lista').classList.remove('recarregando');
    }
  }

  async function carregarCadastros() {
    tela.cadastros = await api.get('cadastros');
    $$('[data-acao="cadastro-rapido"]').forEach((b) => { b.hidden = !tela.cadastros.pode.cadastrar; });
  }

  function mudar(params, manterPagina) {
    Object.entries(params).forEach(([k, v]) => {
      if (v === '' || v == null) delete tela.params[k]; else tela.params[k] = String(v);
    });
    if (!manterPagina) delete tela.params.pagina;
    gravarEndereco();
    carregar().catch((e) => toast(e.message || 'Não foi possível carregar a lista.', true));
  }

  // ---------------- filtros ----------------

  function preencherFiltros() {
    const o = tela.opcoes;
    const p = tela.params;
    $('#f-fornecedor').innerHTML = UI.opcoes(o.fornecedores, p.fornecedor || '', 'Todos');
    $('#f-categoria').innerHTML = UI.opcoes(o.categorias, p.categoria || '', 'Todas');
    $('#f-centro').innerHTML = UI.opcoes(o.centros, p.centro || '', 'Todos');
    $('#f-aprovacao').innerHTML = UI.opcoes(o.aprovacao, p.aprovacao || '', 'Qualquer uma');
    $('#f-recorrencia').innerHTML = UI.opcoes(o.recorrencias, p.recorrencia || '', 'Todas');
    $('#f-planilha').innerHTML = UI.opcoes(o.planilhas, p.planilha || '', 'Todas');
    $('#campo-planilha').hidden = !o.planilhas.length && !p.planilha;
    ['busca', 'vencimentoDe', 'vencimentoAte', 'competenciaDe', 'competenciaAte'].forEach((c) => {
      form.elements[c].value = p[c] || '';
    });
    $('#ordem').value = `${p.ordem || 'vencimento'}:${p.direcao || 'asc'}`;
    if (contarFiltros()) abrirFiltros(true);
  }

  /** Quantos filtros (fora a busca) estão ligados. */
  function contarFiltros() {
    return CAMPOS.filter((c) => c !== 'busca' && tela.params[c]).length;
  }

  function abrirFiltros(abrir) {
    $('#lista-filtros').hidden = !abrir;
    $('[data-acao="alternar-filtros"]').setAttribute('aria-expanded', String(abrir));
  }

  let timerBusca = null;
  form.addEventListener('input', (e) => {
    if (e.target.name !== 'busca') return;
    clearTimeout(timerBusca);
    timerBusca = setTimeout(() => mudar({ busca: e.target.value.trim() }), 350);
  });
  form.addEventListener('change', (e) => {
    const nome = e.target.name;
    if (!nome || nome === 'busca') return;
    mudar({ [nome]: e.target.value });
  });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    clearTimeout(timerBusca);
    mudar({ busca: form.elements.busca.value.trim() });
  });
  $('#ordem').addEventListener('change', (e) => {
    const [ordem, direcao] = e.target.value.split(':');
    mudar({ ordem: ordem === 'vencimento' ? '' : ordem, direcao: direcao === 'asc' ? '' : direcao });
  });

  // ---------------- render ----------------

  function render() {
    const d = tela.dados;
    doc.body.classList.toggle('selecionando', tela.selecao.ativo);
    const botaoSelecao = $('.bloco-cab [data-acao="modo-selecao"]');
    if (botaoSelecao) {
      botaoSelecao.setAttribute('aria-pressed', String(tela.selecao.ativo));
      botaoSelecao.textContent = tela.selecao.ativo ? 'Selecionando' : 'Selecionar';
    }
    if (!d) return;

    $('#abas').innerHTML = d.abas.map((a) => `
      <button type="button" class="chip" data-aba="${UI.esc(a.chave)}" aria-pressed="${a.chave === d.filtros.aba}">
        ${UI.esc(a.rotulo)}<span class="cont">${a.quantidade || ''}</span>
      </button>`).join('');

    const n = contarFiltros();
    $('#filtros-cont').textContent = n ? String(n) : '';

    $('#lista-total').innerHTML = d.quantidade
      ? `<b>${d.quantidade}</b> ${d.quantidade === 1 ? 'despesa' : 'despesas'} · total <b class="num">${UI.esc(F.moeda(d.total))}</b>`
      : '';

    const ctx = { selecao: tela.selecao, urlDetalhe, nomeAbreDetalhe: true, comCategoria: true };
    $('#lista').innerHTML = d.despesas.length
      ? `<div class="cartao-lista">${UI.cabContas('Categoria')}<ul class="contas">${d.despesas.map((x) => UI.linha(x, ctx)).join('')}</ul></div>`
      : `<div class="vazio-geral"><strong>Nenhuma despesa aqui</strong><span>${n || d.filtros.busca ? 'Nada com essa busca e esses filtros.' : 'Nenhuma despesa nesta aba.'}</span>${n || d.filtros.busca ? '<button type="button" class="btn btn-sec" data-acao="limpar-filtros">Limpar filtros</button>' : ''}</div>`;

    renderPaginacao();
    renderSelecao();
  }

  function renderPaginacao() {
    const d = tela.dados;
    const nav = $('#paginacao');
    nav.hidden = d.paginas <= 1;
    if (d.paginas <= 1) { nav.innerHTML = ''; return; }
    nav.innerHTML = `
      <button type="button" class="btn btn-sec btn-p" data-pagina="${d.pagina - 1}" ${d.pagina <= 1 ? 'disabled' : ''}>Anterior</button>
      <span>Página ${d.pagina} de ${d.paginas}</span>
      <button type="button" class="btn btn-sec btn-p" data-pagina="${d.pagina + 1}" ${d.pagina >= d.paginas ? 'disabled' : ''}>Próxima</button>`;
  }

  // ---------------- seleção (mover de mês) ----------------

  const movivel = (d) => d && d.pode.editar && d.situacao !== 'paga';

  function renderSelecao() {
    const barra = $('#barra-selecao');
    if (!barra) return;
    barra.hidden = !tela.selecao.ativo;
    if (!tela.selecao.ativo) return;
    const n = tela.selecao.ids.size;
    const total = Array.from(tela.selecao.ids).map(despesa).filter(Boolean).reduce((t, d) => t + (d.valor || 0), 0);
    $('#sel-resumo').textContent = n
      ? `${n} ${n === 1 ? 'conta selecionada' : 'contas selecionadas'} · ${F.moeda(total)}`
      : 'Toque nas contas para selecionar';
    $('[data-acao="mover-selecao"]').disabled = n === 0;
  }

  function sairDaSelecao() {
    tela.selecao.ativo = false;
    tela.selecao.ids.clear();
  }

  function alternarSelecao(id) {
    const d = despesa(id);
    if (!movivel(d)) return;
    if (tela.selecao.ids.has(d.id)) tela.selecao.ids.delete(d.id); else tela.selecao.ids.add(d.id);
    render();
  }

  // ---------------- ações ----------------

  const acoes = root.CPO.acoesDespesa.iniciar({
    T,
    api,
    base: app.dataset.api,
    despesa,
    cadastros: () => tela.cadastros,
    recarregar: carregar,
    nomeCategoria: (d) => d.categoria,
    urlDetalhe
  });

  doc.addEventListener('click', (e) => {
    const exportar = $('#exportar');
    if (exportar.open && (!exportar.contains(e.target) || e.target.closest('[data-formato]'))) exportar.open = false;
    if (e.target.closest('[data-fechar]') || e.target.tagName === 'DIALOG') return; // tela.js fecha

    const aba = e.target.closest('[data-aba]');
    if (aba) { mudar({ aba: aba.dataset.aba === 'em_aberto' ? '' : aba.dataset.aba }); return; }

    const pagina = e.target.closest('[data-pagina]');
    if (pagina) {
      mudar({ pagina: Number(pagina.dataset.pagina) > 1 ? pagina.dataset.pagina : '' }, true);
      $('#lista-t').scrollIntoView({ block: 'start' });
      return;
    }

    // no modo de seleção, tocar em qualquer parte da linha seleciona
    if (tela.selecao.ativo && !e.target.closest('[data-acao]')) {
      const linha = e.target.closest('li.conta[data-id]');
      if (linha) { e.preventDefault(); alternarSelecao(linha.dataset.id); return; }
    }

    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    const acao = btn.dataset.acao;

    switch (acao) {
      case 'alternar-filtros': abrirFiltros($('#lista-filtros').hidden); break;
      case 'limpar-filtros': {
        const limpos = {};
        CAMPOS.forEach((c) => { limpos[c] = ''; });
        mudar(limpos);
        preencherFiltros();
        break;
      }
      case 'modo-selecao':
        if (tela.selecao.ativo) sairDaSelecao(); else tela.selecao.ativo = true;
        render();
        break;
      case 'selecionar': alternarSelecao(btn.dataset.id); break;
      case 'selecionar-todas': {
        const visiveis = tela.dados.despesas.filter(movivel);
        const todas = visiveis.every((d) => tela.selecao.ids.has(d.id));
        visiveis.forEach((d) => { if (todas) tela.selecao.ids.delete(d.id); else tela.selecao.ids.add(d.id); });
        render();
        break;
      }
      case 'mover-selecao':
        acoes.abrirMover(Array.from(tela.selecao.ids), F.competenciaHoje(), () => { sairDaSelecao(); render(); });
        break;
      default: acoes.tratar(acao, btn); break;
    }
  });

  doc.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && tela.selecao.ativo && !doc.querySelector('dialog[open]')) {
      sairDaSelecao();
      render();
    }
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.dados && !doc.querySelector('dialog[open]') && !acoes.ocupado() && !tela.selecao.ativo) {
      carregar().catch(() => {});
    }
  });

  // ---------------- início ----------------

  atualizarExportar();
  render();
  Promise.all([carregarCadastros(), carregar()]).catch((e) => {
    $('#lista').innerHTML = `<p class="carregando">${UI.esc(e.message || 'Não foi possível carregar.')}</p>`;
  });
})(window);
