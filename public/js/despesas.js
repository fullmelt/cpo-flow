/**
 * CPO Flow — tela "Contas do mês". Liga a página (resources/views/telas/despesas)
 * aos dados de /dados/*. Diferente do Sobrou, não é otimista: cada ação vai ao
 * servidor (que confere a permissão e as regras da despesa) e o mês é
 * recarregado com o que ficou gravado.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const C = root.CPO.contas;
  const UI = root.CPO.ui;
  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api, cadastros: () => tela.cadastros });
  const { $, $$, toast } = T;
  const MES_HOJE = app.dataset.mesHoje || F.competenciaHoje();
  const urlDetalhe = (id) => app.dataset.detalhe.replace('__ID__', encodeURIComponent(id));

  const CHAVE_FECHADOS = 'cpo:fechados';

  const tela = {
    mes: mesDaUrl() || MES_HOJE,
    filtro: 'todas',
    despesas: [],
    categorias: [],
    cadastros: null,
    atrasadasAnteriores: { quantidade: 0, centavos: 0 },
    carregado: false,
    selecao: { ativo: false, ids: new Set() },
    fechados: new Set(lerPreferencia(CHAVE_FECHADOS, [])),
    anoSeletor: null
  };

  function mesDaUrl() {
    const m = new URLSearchParams(root.location.search).get('mes');
    return m && /^\d{4}-(0[1-9]|1[0-2])$/.test(m) ? m : null;
  }

  function lerPreferencia(chave, padrao) {
    try {
      const v = root.localStorage.getItem(chave);
      return v ? JSON.parse(v) : padrao;
    } catch (e) { return padrao; }
  }

  function gravarPreferencia(chave, valor) {
    try { root.localStorage.setItem(chave, JSON.stringify(valor)); } catch (e) { /* ignora */ }
  }

  const despesa = (id) => tela.despesas.find((d) => String(d.id) === String(id));

  // ---------------- carregar ----------------

  async function carregarMes(mes, opcoes) {
    const op = opcoes || {};
    const dados = await api.get(`mes/${mes}`);
    if (mes !== tela.mes) return; // a pessoa já trocou de mês
    tela.despesas = dados.despesas;
    tela.categorias = dados.categorias;
    tela.atrasadasAnteriores = dados.atrasadasAnteriores || { quantidade: 0, centavos: 0 };
    tela.carregado = true;
    if (!op.manterSelecao) tela.selecao.ids.clear();
    else {
      const existentes = new Set(tela.despesas.map((d) => d.id));
      tela.selecao.ids.forEach((id) => { if (!existentes.has(id)) tela.selecao.ids.delete(id); });
    }
    render();
  }

  async function carregarCadastros() {
    tela.cadastros = await api.get('cadastros');
    $$('[data-acao="cadastro-rapido"]').forEach((b) => { b.hidden = !tela.cadastros.pode.cadastrar; });
  }

  async function irPara(mes) {
    tela.mes = mes;
    tela.carregado = false;
    sairDaSelecao();
    const url = new URL(root.location.href);
    if (mes === MES_HOJE) url.searchParams.delete('mes'); else url.searchParams.set('mes', mes);
    root.history.replaceState(null, '', url);
    render();
    try {
      await carregarMes(mes);
    } catch (e) {
      toast(e.message || 'Não foi possível carregar o mês.', true);
    }
  }

  const acoes = root.CPO.acoesDespesa.iniciar({
    T,
    api,
    base: app.dataset.api,
    despesa,
    cadastros: () => tela.cadastros,
    recarregar: () => carregarMes(tela.mes, { manterSelecao: true }),
    mesBase: () => tela.mes,
    nomeCategoria: (d) => (tela.categorias.find((c) => c.id === d.categoriaId) || {}).nome,
    urlDetalhe,
    aoSalvar: (salva) => {
      if (F.competenciaDe(salva.vencimento) !== tela.mes) {
        toast(`Despesa salva. Ela vence em ${F.nomeCompetencia(F.competenciaDe(salva.vencimento))}.`);
      }
    }
  });

  // ---------------- render ----------------

  function render() {
    $('#mes-rotulo').textContent = F.nomeCompetencia(tela.mes);
    doc.body.classList.toggle('selecionando', tela.selecao.ativo);
    const botaoSelecao = $('.bloco-cab [data-acao="modo-selecao"]');
    if (botaoSelecao) {
      botaoSelecao.setAttribute('aria-pressed', String(tela.selecao.ativo));
      botaoSelecao.textContent = tela.selecao.ativo ? 'Selecionando' : 'Selecionar';
    }

    if (!tela.carregado) {
      $('#resumo').innerHTML = '<p class="carregando">Carregando…</p>';
      $('#categorias').innerHTML = '';
      $('#aviso-atrasadas').hidden = true;
      renderSelecao();
      return;
    }

    renderAviso();
    $('#resumo').innerHTML = UI.resumo(C.resumo(tela.despesas));

    const cont = C.contagem(tela.despesas);
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === tela.filtro)));
    $$('[data-cont]').forEach((s) => { s.textContent = cont[s.dataset.cont] || ''; });

    const podeLancar = !!(tela.cadastros && tela.cadastros.pode.lancar);
    const ctx = { selecao: tela.selecao, podeLancar, fechados: tela.fechados, filtro: tela.filtro, urlDetalhe };
    let html;
    if (!tela.despesas.length) html = UI.semContas(podeLancar);
    else {
      const cards = C.cards(tela.despesas, tela.categorias, tela.filtro);
      html = cards.length ? cards.map((c) => UI.card(c, 0, ctx)).join('') : UI.semResultado(tela.filtro);
    }
    $('#categorias').innerHTML = html;
    renderSelecao();
  }

  function renderAviso() {
    const el = $('#aviso-atrasadas');
    const a = tela.atrasadasAnteriores;
    if (!a.quantidade) { el.hidden = true; return; }
    const lista = new URL(app.dataset.lista, root.location.href);
    lista.searchParams.set('aba', 'atrasadas');
    el.innerHTML = `<span>${a.quantidade === 1 ? 'Há 1 conta atrasada' : `Há ${a.quantidade} contas atrasadas`} de meses anteriores (${UI.esc(F.moeda(a.centavos))}).</span>
      <a class="btn btn-sec btn-p" href="${UI.esc(lista.toString())}">Ver atrasadas</a>`;
    el.hidden = false;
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

  function abrirMover() {
    acoes.abrirMover(Array.from(tela.selecao.ids), tela.mes, () => { sairDaSelecao(); render(); });
  }

  // ---------------- seletor de mês ----------------

  function abrirSeletorMes() {
    tela.anoSeletor = Number(tela.mes.slice(0, 4));
    renderGradeMes();
    $('#dlg-mes').showModal();
  }

  function renderGradeMes() {
    $('#mes-ano').textContent = tela.anoSeletor;
    $('#mes-grade').innerHTML = UI.gradeMeses(tela.anoSeletor, tela.mes, MES_HOJE, 'escolher-mes');
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    if (e.target.closest('[data-fechar]') || e.target.tagName === 'DIALOG') return; // tela.js fecha

    const filtroBtn = e.target.closest('[data-filtro]');
    if (filtroBtn) { tela.filtro = filtroBtn.dataset.filtro; render(); return; }

    // no modo de seleção, tocar em qualquer parte da linha seleciona
    if (tela.selecao.ativo && !e.target.closest('[data-acao]')) {
      const linha = e.target.closest('li.conta[data-id]');
      if (linha) { e.preventDefault(); alternarSelecao(linha.dataset.id); return; }
    }

    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    const { acao, id } = btn.dataset;

    switch (acao) {
      case 'mes-anterior': irPara(F.somarMeses(tela.mes, -1)); break;
      case 'mes-proximo': irPara(F.somarMeses(tela.mes, 1)); break;
      case 'abrir-seletor-mes': abrirSeletorMes(); break;
      case 'ano-anterior': tela.anoSeletor -= 1; renderGradeMes(); break;
      case 'ano-proximo': tela.anoSeletor += 1; renderGradeMes(); break;
      case 'escolher-mes': $('#dlg-mes').close(); irPara(btn.dataset.mes); break;
      case 'ir-mes-atual': $('#dlg-mes').close(); irPara(MES_HOJE); break;

      case 'alternar': {
        const chave = btn.dataset.alvo;
        const corpo = $(`#corpo-${chave}`);
        const abrir = corpo.hidden;
        corpo.hidden = !abrir;
        btn.setAttribute('aria-expanded', String(abrir));
        if (tela.filtro === 'todas') {
          if (abrir) tela.fechados.delete(chave); else tela.fechados.add(chave);
          gravarPreferencia(CHAVE_FECHADOS, Array.from(tela.fechados));
        }
        break;
      }

      case 'modo-selecao':
        if (tela.selecao.ativo) sairDaSelecao(); else tela.selecao.ativo = true;
        render();
        break;
      case 'selecionar': alternarSelecao(id); break;
      case 'selecionar-todas': {
        const visiveis = tela.despesas.filter(C.FILTROS[tela.filtro]).filter(movivel);
        const todas = visiveis.every((d) => tela.selecao.ids.has(d.id));
        visiveis.forEach((d) => { if (todas) tela.selecao.ids.delete(d.id); else tela.selecao.ids.add(d.id); });
        render();
        break;
      }
      case 'mover-selecao': abrirMover(); break;
      default: acoes.tratar(acao, btn); break;
    }
  });

  doc.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && tela.selecao.ativo && !doc.querySelector('dialog[open]')) {
      sairDaSelecao();
      render();
    }
  });

  // ---------------- atualização automática ----------------

  // A cada 20 s busca o mês de novo (outra pessoa pode ter pago ou aprovado),
  // menos com uma janela aberta, no meio de um envio ou na seleção.
  setInterval(() => {
    if (doc.hidden || acoes.ocupado() || T.ocupada() || tela.selecao.ativo) return;
    carregarMes(tela.mes, { manterSelecao: true }).catch(() => { /* tenta de novo depois */ });
  }, 20000);

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !doc.querySelector('dialog[open]')) {
      carregarMes(tela.mes, { manterSelecao: true }).catch(() => {});
    }
  });

  // ---------------- início ----------------

  render();
  Promise.all([carregarCadastros(), carregarMes(tela.mes)])
    .catch((e) => {
      $('#resumo').innerHTML = `<p class="carregando">${UI.esc(e.message || 'Não foi possível carregar.')}</p>`;
    })
    .then(() => render());
})(window);
