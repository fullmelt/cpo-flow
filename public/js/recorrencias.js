/**
 * CPO Flow — tela de recorrências (resources/views/telas/recorrencias). Lista,
 * cria e edita; ao salvar, o servidor gera na hora as despesas que faltam (mês
 * corrente e seguinte) e a tela avisa quantas. Ninguém exclui recorrência.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const MES_HOJE = app.dataset.mesHoje || F.competenciaHoje();
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api, cadastros: () => tela.cadastros });
  const { $, $$, toast, limparErros, erroCampo, centavos, enviarForm } = T;

  const tela = {
    recorrencias: [],
    tipos: [],
    integracoes: [],
    pode: { criar: false },
    cadastros: null,
    filtro: 'ativas',
    busca: '',
    carregado: false
  };
  const recorrencia = (id) => tela.recorrencias.find((r) => String(r.id) === String(id));

  const DICAS_TIPO = {
    fixo: 'O mesmo valor todo mês.',
    variavel: 'A despesa nasce "aguardando valor" e alguém digita quando a conta chegar.',
    integracao: 'A despesa nasce "aguardando valor" e o sistema busca o valor depois que o mês fecha.'
  };

  async function carregar() {
    const dados = await api.get('recorrencias');
    tela.recorrencias = dados.recorrencias;
    tela.tipos = dados.tiposDeValor;
    tela.integracoes = dados.integracoes;
    tela.pode = dados.pode;
    tela.carregado = true;
    render();
  }

  async function carregarCadastros() {
    tela.cadastros = await api.get('cadastros');
    $$('[data-acao="cadastro-rapido"]').forEach((b) => { b.hidden = !tela.cadastros.pode.cadastrar; });
  }

  // ---------------- lista ----------------

  const FILTROS = {
    ativas: (r) => r.ativa,
    inativas: (r) => !r.ativa,
    todas: () => true
  };

  const periodo = (r) => `${F.mesAno(r.inicio)} a ${r.fim ? F.mesAno(r.fim) : 'sem fim'}`;

  function valor(r) {
    if (r.tipoValor === 'fixo') return `<span class="num">${UI.esc(F.moeda(r.valor))}</span>`;
    if (r.tipoValor === 'integracao') return `<span class="selo selo-texto selo-aprovacao">${UI.esc(r.integracaoNome || 'Integração')}</span>`;
    return `<span class="selo selo-texto selo-pendente">${UI.esc(r.tipoRotulo)}</span>`;
  }

  function linha(r) {
    const quem = [r.fornecedor, r.categoria].filter(Boolean).join(' · ');
    const corpo = `
      <span class="item-nome"><span>${UI.esc(r.descricao)}</span>${r.ativa ? '' : '<span class="selo selo-inativo">Inativa</span>'}</span>
      ${quem ? `<small>${UI.esc(quem)}</small>` : ''}
      <small>${UI.esc(r.vencimentoTexto)} · ${UI.esc(periodo(r))}</small>`;
    return `
      <li class="item${r.ativa ? '' : ' inativo'}" data-id="${r.id}">
        ${r.pode.editar
          ? `<button type="button" class="item-corpo" data-acao="editar" data-id="${r.id}" aria-label="Editar ${UI.esc(r.descricao)}">${corpo}</button>`
          : `<div class="item-corpo">${corpo}</div>`}
        <span class="item-valor">${valor(r)}</span>
      </li>`;
  }

  function render() {
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === tela.filtro)));
    Object.keys(FILTROS).forEach((f) => {
      const el = $(`[data-cont="${f}"]`);
      if (el) el.textContent = tela.carregado ? tela.recorrencias.filter(FILTROS[f]).length : '';
    });
    if (!tela.carregado) return;

    const termo = F.normalizar(tela.busca);
    const visiveis = tela.recorrencias
      .filter(FILTROS[tela.filtro])
      .filter((r) => !termo || F.normalizar([r.descricao, r.fornecedor, r.categoria, r.integracaoNome].join(' ')).includes(termo));
    const lista = $('#lista');
    if (!visiveis.length) {
      const vazio = termo ? 'Nada encontrado com essa busca.'
        : (tela.filtro === 'inativas' ? 'Nenhuma recorrência desativada.' : 'Nenhuma recorrência ainda. Aluguel, licenças e contas de consumo entram aqui.');
      lista.innerHTML = `<li class="vazio">${UI.esc(vazio)}</li>`;
      return;
    }
    lista.innerHTML = visiveis.map(linha).join('');
  }

  // ---------------- formulário ----------------

  const form = $('#form-recorrencia');
  let editando = null;
  let categoriaEscolhida = false; // a sugestão nunca troca uma escolha feita à mão
  let timerSugestao = null;

  function preencherSelects(r) {
    const cad = tela.cadastros;
    const comAtual = (lista, id, nome, desativado) => (id && !lista.some((o) => String(o.id) === String(id))
      ? lista.concat([{ id, nome: `${nome || 'Cadastro'} (${desativado})` }])
      : lista);
    $('#rec-fornecedor').innerHTML = UI.opcoes(comAtual(cad.fornecedores, r && r.fornecedorId, r && r.fornecedor, 'desativado'), r ? r.fornecedorId : '', 'Sem fornecedor');
    $('#rec-centro').innerHTML = UI.opcoes(comAtual(cad.centrosDeCusto, r && r.centroCustoId, r && r.centroCusto, 'desativado'), r ? r.centroCustoId : '', 'Sem centro de custo');
    $('#rec-categoria').innerHTML = UI.opcoes(comAtual(cad.categorias, r && r.categoriaId, r && r.categoria, 'desativada'), r ? r.categoriaId : '', 'Escolha a categoria');
    const integracoes = comAtual(tela.integracoes, r && r.integracao, r && r.integracaoNome, 'indisponível');
    $('#rec-integracao').innerHTML = UI.opcoes(integracoes, r ? r.integracao : '', 'Escolha a integração');
  }

  function tipoEscolhido() {
    const marcado = $('input[name="tipoValor"]:checked', form);
    return marcado ? marcado.value : 'fixo';
  }

  function mostrarTipo() {
    const tipo = tipoEscolhido();
    $$('[data-tipo-valor]', form).forEach((el) => { el.hidden = el.dataset.tipoValor !== tipo; });
    $('#rec-tipo-dica').textContent = DICAS_TIPO[tipo] || '';
  }

  function abrir(id) {
    editando = id ? recorrencia(id) : null;
    if (id && !editando) { toast('Recorrência não encontrada.', true); return; }
    const r = editando;
    form.reset();
    limparErros(form);
    categoriaEscolhida = !!r;
    clearTimeout(timerSugestao);
    $('#rec-sugestao').hidden = true;
    $('#dlg-recorrencia-t').textContent = r ? 'Editar recorrência' : 'Nova recorrência';
    preencherSelects(r);
    $('#rec-tipos').innerHTML = tela.tipos.map((t) => `
      <input type="radio" id="rec-tipo-${UI.esc(t.id)}" name="tipoValor" value="${UI.esc(t.id)}"${(r ? r.tipoValor : 'fixo') === t.id ? ' checked' : ''}>
      <label for="rec-tipo-${UI.esc(t.id)}">${UI.esc(t.nome)}</label>`).join('');
    const f = form.elements;
    f.descricao.value = r ? r.descricao : '';
    f.valor.value = r && r.valor ? F.numero(r.valor) : '';
    f.diaVencimento.value = r ? r.diaVencimento : '';
    f.mesesAposCompetencia.value = String(r ? r.mesesAposCompetencia : 0);
    f.inicio.value = r ? r.inicio : MES_HOJE;
    f.fim.value = r && r.fim ? r.fim : '';
    f.observacoes.value = r && r.observacoes ? r.observacoes : '';
    f.ativa.checked = r ? r.ativa : true;
    const geradas = $('#rec-geradas');
    geradas.hidden = !r;
    if (r) {
      geradas.textContent = r.despesasGeradas
        ? `Já gerou ${r.despesasGeradas === 1 ? '1 despesa' : `${r.despesasGeradas} despesas`}. Mudanças valem para as próximas; as já geradas não mudam.`
        : 'Ainda não gerou despesas.';
    }
    mostrarTipo();
    $('#dlg-recorrencia').showModal();
    f.descricao.focus();
  }

  function pedirSugestao() {
    clearTimeout(timerSugestao);
    if (categoriaEscolhida || editando) return;
    const descricao = form.elements.descricao.value.trim();
    const fornecedorId = form.elements.fornecedorId.value;
    if (descricao.length < 3 && !fornecedorId) return;
    timerSugestao = setTimeout(async () => {
      try {
        const s = await api.get(`sugestao-de-categoria?${new URLSearchParams({ descricao, fornecedorId })}`);
        if (!s || !s.categoriaId || categoriaEscolhida) return;
        const select = $('#rec-categoria');
        if (!Array.from(select.options).some((o) => o.value === String(s.categoriaId))) return;
        select.value = String(s.categoriaId);
        const dica = $('#rec-sugestao');
        dica.textContent = s.explicacao;
        dica.hidden = false;
      } catch (e) { /* sugestão é só ajuda */ }
    }, 500);
  }

  form.addEventListener('input', (e) => {
    if (e.target.name === 'descricao') pedirSugestao();
  });

  form.addEventListener('change', (e) => {
    if (e.target.name === 'tipoValor') mostrarTipo();
    if (e.target.name === 'fornecedorId') pedirSugestao();
    if (e.target.name === 'categoriaId' && e.isTrusted) { categoriaEscolhida = true; $('#rec-sugestao').hidden = true; }
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = form.elements;
    const tipo = tipoEscolhido();
    limparErros(form);
    if (!f.descricao.value.trim()) { erroCampo(form, 'descricao', 'Informe a descrição.'); return; }
    if (!f.categoriaId.value) { erroCampo(form, 'categoriaId', 'Escolha a categoria.'); return; }
    const valor = centavos(f.valor);
    if (tipo === 'fixo' && (!valor || Number.isNaN(valor))) { erroCampo(form, 'valor', 'Informe o valor mensal. Use o formato 1.234,56.'); return; }
    if (tipo === 'integracao' && !f.integracao.value) { erroCampo(form, 'integracao', 'Escolha a integração.'); return; }
    const dia = Number(f.diaVencimento.value);
    if (!Number.isInteger(dia) || dia < 1 || dia > 31) { erroCampo(form, 'diaVencimento', 'Dia do vencimento entre 1 e 31.'); return; }
    if (!f.inicio.value) { erroCampo(form, 'inicio', 'Informe o primeiro mês.'); return; }
    if (f.fim.value && f.fim.value < f.inicio.value) { erroCampo(form, 'fim', 'O último mês não pode ser antes do primeiro.'); return; }

    const dados = {
      descricao: f.descricao.value.trim(),
      fornecedorId: f.fornecedorId.value ? Number(f.fornecedorId.value) : null,
      categoriaId: Number(f.categoriaId.value),
      centroCustoId: f.centroCustoId.value ? Number(f.centroCustoId.value) : null,
      tipoValor: tipo,
      valor: tipo === 'fixo' ? valor : null,
      integracao: tipo === 'integracao' ? f.integracao.value : null,
      diaVencimento: dia,
      mesesAposCompetencia: Number(f.mesesAposCompetencia.value),
      inicio: f.inicio.value,
      fim: f.fim.value || null,
      observacoes: f.observacoes.value.trim() || null,
      ativa: f.ativa.checked
    };
    enviarForm(form, async () => {
      const resp = editando
        ? await api.enviar(`recorrencias/${editando.id}`, dados)
        : await api.enviar('recorrencias', dados);
      $('#dlg-recorrencia').close();
      const extra = resp.geradas ? ` · ${resp.geradas === 1 ? '1 despesa gerada' : `${resp.geradas} despesas geradas`} nas contas do mês` : '';
      toast(`${editando ? 'Recorrência salva' : 'Recorrência criada'}${extra}`);
      await carregar();
    });
  });

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const filtroBtn = e.target.closest('[data-filtro]');
    if (filtroBtn) { tela.filtro = filtroBtn.dataset.filtro; render(); return; }

    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    if (btn.dataset.acao === 'nova') abrir(null);
    if (btn.dataset.acao === 'editar') abrir(btn.dataset.id);
  });

  $('#busca').addEventListener('input', (e) => { tela.busca = e.target.value; render(); });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !T.ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  render();
  Promise.all([carregarCadastros(), carregar()])
    .then(() => {
      // link "?editar=ID" (vem do detalhe da despesa gerada)
      const url = new URL(root.location.href);
      const id = url.searchParams.get('editar');
      if (id) {
        url.searchParams.delete('editar');
        root.history.replaceState(null, '', url);
        const r = recorrencia(id);
        if (r && r.pode.editar) abrir(id);
      }
    })
    .catch((e) => {
      $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
    });
})(window);
