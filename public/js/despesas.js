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
  const $ = (sel, el) => (el || doc).querySelector(sel);
  const $$ = (sel, el) => Array.from((el || doc).querySelectorAll(sel));

  const app = $('#app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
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
    anoSeletor: null,
    anoMover: null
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

  // ---------------- toast ----------------

  let timerToast = null;
  function toast(msg, erro) {
    const el = $('#toast');
    el.textContent = msg;
    el.classList.toggle('erro-toast', !!erro);
    el.hidden = false;
    clearTimeout(timerToast);
    timerToast = setTimeout(() => { el.hidden = true; }, erro ? 6000 : 2800);
  }

  // ---------------- carregar ----------------

  let ocupado = 0;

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

  /** Roda uma ação no servidor e recarrega o mês. */
  async function executar(fn, sucesso) {
    ocupado += 1;
    try {
      const resultado = await fn();
      const msg = typeof sucesso === 'function' ? sucesso(resultado) : sucesso;
      if (msg) toast(msg);
      await carregarMes(tela.mes, { manterSelecao: true });
      return resultado;
    } catch (e) {
      toast(e.message || 'Não foi possível salvar. Tente de novo.', true);
      throw e;
    } finally {
      ocupado -= 1;
    }
  }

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
    lista.searchParams.set('tab', 'atrasadas');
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
    if (!tela.selecao.ids.size) return;
    const n = tela.selecao.ids.size;
    tela.anoMover = Number(F.somarMeses(tela.mes, 1).slice(0, 4)); // abre no ano do mês seguinte
    $('#mover-txt').textContent = `${n} ${n === 1 ? 'conta vai' : 'contas vão'} para o mês escolhido. Muda só o vencimento (o dia fica o mesmo); a competência não muda.`;
    renderGradeMover();
    $('#dlg-mover').showModal();
  }

  function renderGradeMover() {
    $('#mover-ano').textContent = tela.anoMover;
    $('#mover-grade').innerHTML = UI.gradeMeses(tela.anoMover, tela.mes, MES_HOJE, 'mover-para');
  }

  async function moverPara(mes) {
    $('#dlg-mover').close();
    const ids = Array.from(tela.selecao.ids);
    try {
      await executar(() => api.enviar('mover', { mes, despesas: ids }), (r) => {
        const partes = [`${r.movidas} ${r.movidas === 1 ? 'conta movida' : 'contas movidas'} para ${F.nomeCompetencia(mes)}`];
        const ignoradas = r.ignoradas || [];
        if (ignoradas.length) partes.push(`Não mudaram: ${ignoradas.join('; ')}`);
        return partes.join('. ');
      });
      sairDaSelecao();
      render();
    } catch (e) { /* toast já mostrou */ }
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

  // ---------------- confirmação e motivo ----------------

  function confirmar({ titulo, texto, ok }) {
    const dlg = $('#dlg-confirmar');
    $('#dlg-confirmar-t').textContent = titulo;
    $('#dlg-confirmar-txt').textContent = texto;
    $('#dlg-confirmar-ok').textContent = ok || 'Confirmar';
    return new Promise((resolve) => {
      const responder = (e) => {
        const btn = e.target.closest('[data-resposta]');
        if (!btn) return;
        limpar();
        dlg.close();
        resolve(btn.dataset.resposta === 'sim');
      };
      const fechar = () => { limpar(); resolve(false); };
      function limpar() {
        dlg.removeEventListener('click', responder);
        dlg.removeEventListener('close', fechar);
      }
      dlg.addEventListener('click', responder);
      dlg.addEventListener('close', fechar);
      dlg.showModal();
      $('[data-resposta="nao"]', dlg).focus();
    });
  }

  let acaoMotivo = null;

  function pedirMotivo({ titulo, texto, ok, enviar, sucesso }) {
    const form = $('#form-motivo');
    form.reset();
    limparErros(form);
    $('#dlg-motivo-t').textContent = titulo;
    $('#motivo-txt').textContent = texto;
    $('#motivo-ok').textContent = ok;
    acaoMotivo = { enviar, sucesso };
    $('#dlg-motivo').showModal();
    $('#motivo-campo').focus();
  }

  // ---------------- formulários: erros ----------------

  function limparErros(form) {
    $$('[data-erro]', form).forEach((p) => { p.textContent = ''; });
    $$('[aria-invalid]', form).forEach((i) => i.removeAttribute('aria-invalid'));
  }

  /** Mostra os erros de validação do Laravel nos campos (anexos.0 vai para anexos). */
  function mostrarErros(form, e) {
    limparErros(form);
    if (!e.campos) return false;
    let algum = false;
    Object.entries(e.campos).forEach(([campo, msgs]) => {
      const chave = campo.split('.')[0];
      const p = $(`[data-erro="${chave}"]`, form);
      if (!p) return;
      p.textContent = msgs[0];
      algum = true;
      const input = form.elements[chave] || form.elements[`${chave}[]`];
      if (input && input.setAttribute) input.setAttribute('aria-invalid', 'true');
    });
    return algum;
  }

  function erroCampo(form, campo, msg) {
    const p = $(`[data-erro="${campo}"]`, form);
    if (p) p.textContent = msg;
    const input = form.elements[campo];
    if (input && input.setAttribute) { input.setAttribute('aria-invalid', 'true'); input.focus(); }
  }

  /** Centavos do campo em reais; null se vazio, NaN se inválido. */
  function centavos(input) {
    const texto = input.value.trim();
    if (!texto) return null;
    const v = F.parseMoeda(texto);
    return v === null ? NaN : v;
  }

  let salvando = false;

  async function enviarForm(form, fn) {
    if (salvando) return;
    salvando = true;
    const botao = $('button[type="submit"]', form);
    if (botao) botao.disabled = true;
    try {
      await fn();
    } catch (e) {
      if (!mostrarErros(form, e)) toast(e.message || 'Não foi possível salvar.', true);
    } finally {
      salvando = false;
      if (botao) botao.disabled = false;
    }
  }

  // ---------------- despesa (nova / editar) ----------------

  const formDespesa = $('#form-despesa');
  let anexosRemovidos = new Set();
  let categoriaEscolhida = false; // a sugestão nunca troca uma escolha feita à mão
  let editando = null;

  function preencherSelects(d) {
    const cad = tela.cadastros;
    const comAtual = (lista, id, nome) => (id && !lista.some((o) => String(o.id) === String(id)) && nome
      ? lista.concat([{ id, nome: `${nome} (desativado)` }])
      : lista);
    $('#desp-fornecedor').innerHTML = UI.opcoes(comAtual(cad.fornecedores, d && d.fornecedorId, d && d.fornecedor), d ? d.fornecedorId : '', 'Sem fornecedor');
    $('#desp-centro').innerHTML = UI.opcoes(comAtual(cad.centrosDeCusto, d && d.centroCustoId, d && d.centroCusto), d ? d.centroCustoId : '', 'Sem centro de custo');
    const categoriaAtual = d && d.categoriaId && !cad.categorias.some((c) => c.id === d.categoriaId)
      ? cad.categorias.concat([{ id: d.categoriaId, nome: `${(tela.categorias.find((c) => c.id === d.categoriaId) || {}).nome || 'Categoria'} (desativada)` }])
      : cad.categorias;
    $('#desp-categoria').innerHTML = UI.opcoes(categoriaAtual, d ? d.categoriaId : '', 'Escolha a categoria');
  }

  function vencimentoPadrao() {
    const hoje = F.isoHoje();
    return F.competenciaDe(hoje) === tela.mes ? hoje : F.dataNaCompetencia(tela.mes, Number(hoje.slice(8, 10)));
  }

  function abrirDespesa(id, categoriaId) {
    if (!tela.cadastros) return;
    const d = id ? despesa(id) : null;
    editando = d;
    anexosRemovidos = new Set();
    categoriaEscolhida = !!(d || categoriaId);
    formDespesa.reset();
    limparErros(formDespesa);
    preencherSelects(d);
    $('#dlg-despesa-t').textContent = d ? 'Editar despesa' : 'Nova despesa';
    formDespesa.elements.id.value = d ? d.id : '';
    formDespesa.elements.descricao.value = d ? d.descricao : '';
    formDespesa.elements.valor.value = d && d.valor != null ? F.numero(d.valor) : '';
    formDespesa.elements.vencimento.value = d ? d.vencimento : vencimentoPadrao();
    formDespesa.elements.numeroDocumento.value = d ? d.numeroDocumento || '' : '';
    formDespesa.elements.competencia.value = d ? d.competencia || '' : '';
    formDespesa.elements.observacoes.value = d ? d.observacoes || '' : '';
    if (!d && categoriaId) $('#desp-categoria').value = String(categoriaId);

    const recusa = $('#desp-recusa');
    recusa.hidden = !(d && d.motivoRecusa);
    if (d && d.motivoRecusa) recusa.innerHTML = `<b>Recusada</b>${UI.esc(d.motivoRecusa)}. Corrija e salve para voltar à aprovação.`;

    renderAnexos();
    $('#desp-sugestao').hidden = true;
    const detalhes = $('#desp-detalhes');
    detalhes.hidden = !d;
    if (d) detalhes.href = urlDetalhe(d.id);
    $('[data-acao="cancelar-do-form"]', formDespesa).hidden = !(d && d.pode.cancelar);
    $('#dlg-despesa').showModal();
    if (!d) formDespesa.elements.descricao.focus();
  }

  function renderAnexos() {
    const lista = $('#desp-anexos-lista');
    const anexos = editando ? editando.anexos : [];
    lista.innerHTML = anexos.map((a) => {
      const removido = anexosRemovidos.has(a.indice);
      const href = `${app.dataset.api}despesas/${editando.id}/anexos/${a.indice}`;
      return `<li class="${removido ? 'removido' : ''}">
        <a href="${UI.esc(href)}" target="_blank" rel="noopener">${UI.esc(a.nome)}</a>
        <button type="button" class="btn btn-texto btn-p" data-acao="alternar-anexo" data-indice="${a.indice}">${removido ? 'Manter' : 'Remover'}</button>
      </li>`;
    }).join('');
    lista.hidden = !anexos.length;
  }

  let timerSugestao = null;
  function pedirSugestao() {
    clearTimeout(timerSugestao);
    if (categoriaEscolhida || editando) return;
    const descricao = formDespesa.elements.descricao.value.trim();
    const fornecedorId = formDespesa.elements.fornecedorId.value;
    if (descricao.length < 3 && !fornecedorId) return;
    timerSugestao = setTimeout(async () => {
      try {
        const q = new URLSearchParams({ descricao, fornecedorId });
        const s = await api.get(`sugestao-de-categoria?${q}`);
        if (!s || !s.categoriaId || categoriaEscolhida) return;
        const select = $('#desp-categoria');
        if (!Array.from(select.options).some((o) => o.value === String(s.categoriaId))) return;
        select.value = String(s.categoriaId);
        const dica = $('#desp-sugestao');
        dica.textContent = s.explicacao;
        dica.hidden = false;
      } catch (e) { /* sugestão é só ajuda */ }
    }, 500);
  }

  formDespesa.addEventListener('input', (e) => {
    if (e.target.name === 'descricao') pedirSugestao();
  });
  formDespesa.addEventListener('change', (e) => {
    if (e.target.name === 'fornecedorId') pedirSugestao();
    if (e.target.name === 'categoriaId') { categoriaEscolhida = true; $('#desp-sugestao').hidden = true; }
  });

  formDespesa.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formDespesa.elements;
    limparErros(formDespesa);
    if (!f.descricao.value.trim()) { erroCampo(formDespesa, 'descricao', 'Informe a descrição.'); return; }
    if (!f.categoriaId.value) { erroCampo(formDespesa, 'categoriaId', 'Escolha a categoria.'); return; }
    const valor = centavos(f.valor);
    if (Number.isNaN(valor) || valor === 0) { erroCampo(formDespesa, 'valor', 'Valor inválido. Use o formato 1.234,56.'); return; }
    if (!F.dataValida(f.vencimento.value)) { erroCampo(formDespesa, 'vencimento', 'Informe o vencimento.'); return; }

    const dados = new FormData();
    dados.append('descricao', f.descricao.value.trim());
    dados.append('fornecedorId', f.fornecedorId.value);
    dados.append('categoriaId', f.categoriaId.value);
    dados.append('centroCustoId', f.centroCustoId.value);
    dados.append('numeroDocumento', f.numeroDocumento.value.trim());
    dados.append('valor', valor == null ? '' : String(valor));
    dados.append('vencimento', f.vencimento.value);
    dados.append('competencia', f.competencia.value);
    dados.append('observacoes', f.observacoes.value);
    if (editando) {
      editando.anexos.filter((a) => !anexosRemovidos.has(a.indice)).forEach((a) => dados.append('anexosMantidos[]', a.indice));
    }
    Array.from(f['anexos[]'].files).forEach((arq) => dados.append('anexos[]', arq));

    const id = f.id.value;
    enviarForm(formDespesa, async () => {
      const salva = await executar(() => api.enviar(id ? `despesas/${id}` : 'despesas', dados), id ? 'Despesa salva' : 'Despesa lançada');
      $('#dlg-despesa').close();
      if (salva && F.competenciaDe(salva.vencimento) !== tela.mes) {
        toast(`Despesa salva. Ela vence em ${F.nomeCompetencia(F.competenciaDe(salva.vencimento))}.`);
      }
    });
  });

  // ---------------- pagar ----------------

  const formPagar = $('#form-pagar');

  function abrirPagar(id) {
    const d = despesa(id);
    if (!d || !d.pode.pagar) return;
    formPagar.reset();
    limparErros(formPagar);
    formPagar.elements.id.value = d.id;
    $('#dlg-pagar-t').textContent = 'Registrar pagamento';
    $('#pagar-nota').textContent = `${d.descricao} · vence ${F.data(d.vencimento)} · ${d.valor != null ? F.moeda(d.valor) : 'sem valor'}`;
    formPagar.elements.pagoEm.value = F.isoHoje();
    formPagar.elements.pagoEm.max = F.isoHoje();
    formPagar.elements.valor.value = d.valor != null ? F.numero(d.valor) : '';
    $('#pagar-conta').innerHTML = UI.opcoes(tela.cadastros.contasDePagamento, '', 'Não informar');
    $('#dlg-pagar').showModal();
  }

  formPagar.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formPagar.elements;
    limparErros(formPagar);
    if (!F.dataValida(f.pagoEm.value)) { erroCampo(formPagar, 'pagoEm', 'Informe a data do pagamento.'); return; }
    if (f.pagoEm.value > F.isoHoje()) { erroCampo(formPagar, 'pagoEm', 'A data do pagamento não pode ser no futuro.'); return; }
    const valor = centavos(f.valor);
    if (!valor || Number.isNaN(valor)) { erroCampo(formPagar, 'valor', 'Informe o valor pago, maior que zero.'); return; }
    if (!f.comprovante.files.length) { erroCampo(formPagar, 'comprovante', 'Anexe o comprovante do pagamento.'); return; }

    const dados = new FormData();
    dados.append('pagoEm', f.pagoEm.value);
    dados.append('valor', String(valor));
    dados.append('contaPagamentoId', f.contaPagamentoId.value);
    dados.append('comprovante', f.comprovante.files[0]);
    dados.append('observacoes', f.observacoes.value);
    enviarForm(formPagar, async () => {
      await executar(() => api.enviar(`despesas/${f.id.value}/pagamento`, dados), 'Pagamento registrado');
      $('#dlg-pagar').close();
    });
  });

  // ---------------- motivo (estornar, cancelar, recusar) ----------------

  $('#form-motivo').addEventListener('submit', (e) => {
    e.preventDefault();
    const form = e.target;
    const motivo = form.elements.motivo.value.trim();
    if (!motivo) { erroCampo(form, 'motivo', 'Informe o motivo.'); return; }
    const acao = acaoMotivo;
    enviarForm(form, async () => {
      await executar(() => acao.enviar(motivo), acao.sucesso);
      $('#dlg-motivo').close();
    });
  });

  function estornar(id) {
    const d = despesa(id);
    if (!d) return;
    pedirMotivo({
      titulo: 'Estornar pagamento',
      texto: `O pagamento de “${d.descricao}” fica registrado como estornado e a conta volta a ficar em aberto.`,
      ok: 'Estornar',
      enviar: (motivo) => api.enviar(`despesas/${d.id}/estorno`, { motivo }),
      sucesso: 'Pagamento estornado'
    });
  }

  function cancelar(id) {
    const d = despesa(id);
    if (!d) return;
    pedirMotivo({
      titulo: 'Cancelar despesa',
      texto: `“${d.descricao}” sai das contas do mês. O histórico fica guardado.`,
      ok: 'Cancelar despesa',
      enviar: (motivo) => api.enviar(`despesas/${d.id}/cancelamento`, { motivo }),
      sucesso: 'Despesa cancelada'
    });
  }

  function recusar(id) {
    const d = despesa(id);
    if (!d) return;
    pedirMotivo({
      titulo: 'Recusar despesa',
      texto: `Quem lançou “${d.descricao}” vê o motivo e pode corrigir.`,
      ok: 'Recusar',
      enviar: (motivo) => api.enviar(`despesas/${d.id}/recusa`, { motivo }),
      sucesso: 'Despesa recusada'
    });
  }

  async function aprovar(id) {
    const d = despesa(id);
    if (!d) return;
    const ok = await confirmar({
      titulo: 'Aprovar despesa?',
      texto: `${d.descricao} · ${d.valor != null ? F.moeda(d.valor) : 'sem valor'} · vence ${F.data(d.vencimento)}. Depois de aprovada, ela pode ser paga.`,
      ok: 'Aprovar'
    });
    if (!ok) return;
    try { await executar(() => api.enviar(`despesas/${d.id}/aprovacao`), 'Despesa aprovada'); } catch (e) { /* toast */ }
  }

  // ---------------- cadastro rápido ----------------

  const formCadastro = $('#form-cadastro');
  const TITULOS_CADASTRO = {
    fornecedores: 'Novo fornecedor',
    'centros-de-custo': 'Novo centro de custo',
    'contas-de-pagamento': 'Nova conta de pagamento'
  };
  const LISTAS_CADASTRO = {
    fornecedores: 'fornecedores',
    'centros-de-custo': 'centrosDeCusto',
    'contas-de-pagamento': 'contasDePagamento'
  };
  let alvoCadastro = null;

  function abrirCadastro(tipo, alvo) {
    alvoCadastro = alvo;
    formCadastro.reset();
    limparErros(formCadastro);
    formCadastro.elements.cadastro.value = tipo;
    $('#dlg-cadastro-t').textContent = TITULOS_CADASTRO[tipo];
    $$('[data-so]', formCadastro).forEach((el) => { el.hidden = el.dataset.so !== tipo; });
    $('#cad-tipo').innerHTML = UI.opcoes(tela.cadastros.tiposDeContaDePagamento, '', 'Escolha o tipo');
    $('#dlg-cadastro').showModal();
    formCadastro.elements.nome.focus();
  }

  formCadastro.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formCadastro.elements;
    const tipo = f.cadastro.value;
    limparErros(formCadastro);
    if (!f.nome.value.trim()) { erroCampo(formCadastro, 'nome', 'Informe o nome.'); return; }
    const dados = { nome: f.nome.value.trim() };
    if (tipo === 'fornecedores') dados.documento = f.documento.value.trim();
    if (tipo === 'centros-de-custo') dados.codigo = f.codigo.value.trim();
    if (tipo === 'contas-de-pagamento') dados.tipo = f.tipo.value;
    enviarForm(formCadastro, async () => {
      const novo = await api.enviar(`cadastros/${tipo}`, dados);
      const lista = tela.cadastros[LISTAS_CADASTRO[tipo]];
      lista.push({ id: novo.id, nome: novo.nome });
      lista.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR', { sensitivity: 'base' }));
      const select = $(`#${alvoCadastro}`);
      if (select) {
        const opt = doc.createElement('option');
        opt.value = novo.id;
        opt.textContent = novo.nome;
        select.appendChild(opt);
        select.value = String(novo.id);
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
      $('#dlg-cadastro').close();
      toast(`${novo.nome} cadastrado`);
    });
  });

  // ---------------- máscara de moeda ----------------

  doc.addEventListener('focusout', (e) => {
    const input = e.target;
    if (!input.matches || !input.matches('[data-moeda]')) return;
    const v = F.parseMoeda(input.value);
    if (v !== null && !Number.isNaN(v)) input.value = F.numero(v);
  });

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const fechar = e.target.closest('[data-fechar]');
    if (fechar) { fechar.closest('dialog').close(); return; }

    // clique no fundo escuro fecha a folha
    if (e.target.tagName === 'DIALOG' && e.target.id !== 'dlg-confirmar') {
      const r = e.target.getBoundingClientRect();
      const dentro = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
      if (!dentro) e.target.close();
      return;
    }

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
      case 'abrir-menu': $('#dlg-menu').showModal(); break;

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

      case 'nova': abrirDespesa(null, btn.dataset.categoria ? Number(btn.dataset.categoria) : null); break;
      case 'editar': abrirDespesa(id); break;
      case 'pagar': abrirPagar(id); break;
      case 'estornar': estornar(id); break;
      case 'cancelar': cancelar(id); break;
      case 'cancelar-do-form': {
        const alvo = editando;
        $('#dlg-despesa').close();
        if (alvo) cancelar(alvo.id);
        break;
      }
      case 'aprovar': aprovar(id); break;
      case 'recusar': recusar(id); break;
      case 'alternar-anexo': {
        const i = Number(btn.dataset.indice);
        if (anexosRemovidos.has(i)) anexosRemovidos.delete(i); else anexosRemovidos.add(i);
        renderAnexos();
        break;
      }
      case 'cadastro-rapido': abrirCadastro(btn.dataset.tipo, btn.dataset.alvo); break;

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
      case 'mover-ano-anterior': tela.anoMover -= 1; renderGradeMover(); break;
      case 'mover-ano-proximo': tela.anoMover += 1; renderGradeMover(); break;
      case 'mover-para': moverPara(btn.dataset.mes); break;
      default: break;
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
    if (doc.hidden || ocupado || salvando || tela.selecao.ativo || doc.querySelector('dialog[open]')) return;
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
