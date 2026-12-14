/**
 * CPO Flow — tela de cadastros (fornecedores, categorias, centros de custo e
 * contas de pagamento; uma aba por tipo, em resources/views/telas/cadastros).
 * Como nas contas do mês: manda ao servidor, espera e recarrega a lista.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const TIPO = app.dataset.tipo;
  const CATEGORIAS = TIPO === 'categorias';
  const FEMININO = CATEGORIAS || TIPO === 'contas-de-pagamento';
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, $$, toast, limparErros, erroCampo, enviarForm } = T;

  const tela = { itens: [], pode: { criar: false, editar: false }, tipos: [], filtro: 'ativos', busca: '', carregado: false };
  const item = (id) => tela.itens.find((i) => String(i.id) === String(id));
  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

  async function carregar() {
    const dados = await api.get(`cadastros/${TIPO}`);
    tela.itens = dados.itens;
    tela.pode = dados.pode;
    tela.tipos = dados.tiposDeContaDePagamento;
    tela.carregado = true;
    render();
  }

  // ---------------- lista ----------------

  const FILTROS = {
    ativos: (i) => i.ativo,
    inativos: (i) => !i.ativo,
    todos: () => true
  };

  function textoDeBusca(i) {
    return F.normalizar([i.rotulo, i.codigo, i.documento, i.email, i.telefone, i.tipoRotulo].filter(Boolean).join(' '));
  }

  function uso(i) {
    if (TIPO === 'contas-de-pagamento') return i.pagamentos ? plural(i.pagamentos, 'pagamento', 'pagamentos') : 'Sem pagamentos';
    const partes = [];
    if (i.despesas) partes.push(plural(i.despesas, 'despesa', 'despesas'));
    if (i.recorrencias) partes.push(plural(i.recorrencias, 'recorrência', 'recorrências'));
    return partes.length ? partes.join(' · ') : 'Sem despesas';
  }

  function detalhe(i) {
    if (TIPO === 'fornecedores') return [i.documento, i.email, i.telefone].filter(Boolean).join(' · ');
    if (TIPO === 'contas-de-pagamento') return i.tipoRotulo || '';
    if (TIPO === 'centros-de-custo') return i.codigo ? `Código ${i.codigo}` : '';
    return '';
  }

  function linha(i, buscando) {
    const nome = CATEGORIAS && buscando ? i.rotulo : i.nome;
    const det = detalhe(i);
    const corpo = `
      <span class="item-nome"><span>${UI.esc(nome)}</span>${i.ativo ? '' : `<span class="selo selo-inativo">${FEMININO ? 'Inativa' : 'Inativo'}</span>`}</span>
      ${det ? `<small>${UI.esc(det)}</small>` : ''}`;
    const nivel = CATEGORIAS && !buscando ? i.nivel : 0;
    const cor = CATEGORIAS ? ` style="--cor:${UI.esc(i.cor)};--nivel:${nivel}"` : '';
    return `
      <li class="item${i.ativo ? '' : ' inativo'}${CATEGORIAS ? ' item-categoria' : ''}${nivel ? ' sub' : ''}" data-id="${i.id}"${cor}>
        ${tela.pode.editar
          ? `<button type="button" class="item-corpo" data-acao="editar" data-id="${i.id}" aria-label="Editar ${UI.esc(i.rotulo)}">${corpo}</button>`
          : `<div class="item-corpo">${corpo}</div>`}
        <span class="item-uso">${UI.esc(uso(i))}</span>
        ${CATEGORIAS && i.pode.excluir
          ? `<button type="button" class="acao excluir" data-acao="excluir" data-id="${i.id}" title="Excluir" aria-label="Excluir ${UI.esc(i.rotulo)}">${UI.ICONES.cancelar}</button>`
          : ''}
      </li>`;
  }

  function render() {
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === tela.filtro)));
    Object.keys(FILTROS).forEach((f) => {
      const el = $(`[data-cont="${f}"]`);
      if (el) el.textContent = tela.carregado ? tela.itens.filter(FILTROS[f]).length : '';
    });
    if (!tela.carregado) return;

    const termo = F.normalizar(tela.busca);
    const visiveis = tela.itens.filter(FILTROS[tela.filtro]).filter((i) => !termo || textoDeBusca(i).includes(termo));
    const lista = $('#lista');
    if (!visiveis.length) {
      const vazio = termo
        ? 'Nada encontrado com essa busca.'
        : (tela.filtro === 'inativos' ? 'Nenhum cadastro desativado.' : 'Nenhum cadastro ainda.');
      lista.innerHTML = `<li class="vazio">${UI.esc(vazio)}</li>`;
      return;
    }
    lista.innerHTML = visiveis.map((i) => linha(i, !!termo)).join('');
  }

  // ---------------- criar / editar ----------------

  const form = $('#form-item');
  let editando = null;

  /** "Dentro de": todas menos a própria e as que estão dentro dela (faria um laço). */
  function opcoesDePai(atual) {
    const fora = new Set();
    if (atual) {
      fora.add(atual.id);
      let cresceu = true;
      while (cresceu) {
        cresceu = false;
        tela.itens.forEach((c) => {
          if (c.paiId != null && fora.has(c.paiId) && !fora.has(c.id)) { fora.add(c.id); cresceu = true; }
        });
      }
    }
    const lista = tela.itens.filter((c) => !fora.has(c.id)).map((c) => ({ id: c.id, nome: c.ativo ? c.rotulo : `${c.rotulo} (inativa)` }));
    return UI.opcoes(lista, atual ? atual.paiId : '', 'Nenhuma (categoria principal)');
  }

  function abrir(id) {
    editando = id ? item(id) : null;
    form.reset();
    limparErros(form);
    const f = form.elements;
    const i = editando || {};
    $('#dlg-item-t').textContent = editando ? `Editar ${i.rotulo}` : $('#dlg-item-t').dataset.novo;
    f.nome.value = i.nome || '';
    ['documento', 'email', 'telefone', 'observacoes', 'codigo'].forEach((c) => { if (f[c]) f[c].value = i[c] || ''; });
    if (f.paiId) f.paiId.innerHTML = opcoesDePai(editando);
    if (f.tipo) f.tipo.innerHTML = UI.opcoes(tela.tipos, i.tipo || '', 'Escolha o tipo');
    f.ativo.checked = editando ? !!i.ativo : true;
    const usoEl = $('#item-uso');
    usoEl.hidden = !editando;
    if (editando) usoEl.textContent = `Usado em: ${uso(i).toLowerCase()}.`;
    const excluir = $('[data-acao="excluir-do-form"]', form);
    if (excluir) excluir.hidden = !(editando && i.pode.excluir);
    $('#dlg-item').showModal();
    f.nome.focus();
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = form.elements;
    limparErros(form);
    if (!f.nome.value.trim()) { erroCampo(form, 'nome', 'Informe o nome.'); return; }
    if (f.tipo && !f.tipo.value) { erroCampo(form, 'tipo', 'Escolha o tipo.'); return; }
    const dados = { nome: f.nome.value.trim(), ativo: f.ativo.checked };
    ['documento', 'email', 'telefone', 'observacoes', 'codigo', 'tipo'].forEach((c) => { if (f[c]) dados[c] = f[c].value.trim(); });
    if (f.paiId) dados.paiId = f.paiId.value ? Number(f.paiId.value) : null;
    enviarForm(form, async () => {
      const salvo = editando
        ? await api.enviar(`cadastros/${TIPO}/${editando.id}`, dados)
        : await api.enviar(`cadastros/${TIPO}`, dados);
      $('#dlg-item').close();
      toast(`${salvo.rotulo} ${editando ? (FEMININO ? 'salva' : 'salvo') : (FEMININO ? 'cadastrada' : 'cadastrado')}`);
      await carregar();
    });
  });

  // ---------------- excluir categoria ----------------

  const formExcluir = $('#form-excluir');
  let excluindo = null;

  async function abrirExclusao(id) {
    const c = item(id);
    if (!c) return;
    let info;
    try {
      info = await api.get(`categorias/${c.id}/exclusao`);
    } catch (e) {
      toast(e.message, true);
      return;
    }
    excluindo = c;
    formExcluir.reset();
    limparErros(formExcluir);
    $('#dlg-excluir-t').textContent = `Excluir ${c.nome}`;
    $('#excluir-txt').textContent = info.texto;
    $('#excluir-campo-destino').hidden = !info.precisaDestino;
    const destinos = tela.itens.filter((o) => o.id !== c.id && o.ativo).map((o) => ({ id: o.id, nome: o.rotulo }));
    $('#excluir-destino').innerHTML = UI.opcoes(destinos, '', 'Escolha a categoria');
    $('#excluir-destino').required = info.precisaDestino;
    $('#dlg-excluir').showModal();
  }

  if (formExcluir) {
    formExcluir.addEventListener('submit', (e) => {
      e.preventDefault();
      const destino = formExcluir.elements.destinoId;
      limparErros(formExcluir);
      if (destino.required && !destino.value) { erroCampo(formExcluir, 'destinoId', 'Escolha para onde vão as despesas e recorrências.'); return; }
      enviarForm(formExcluir, async () => {
        await api.enviar(`categorias/${excluindo.id}/exclusao`, { destinoId: destino.value ? Number(destino.value) : null });
        $('#dlg-excluir').close();
        toast(`${excluindo.nome} excluída`);
        await carregar();
      });
    });
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const filtroBtn = e.target.closest('[data-filtro]');
    if (filtroBtn) { tela.filtro = filtroBtn.dataset.filtro; render(); return; }

    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    switch (btn.dataset.acao) {
      case 'novo': abrir(null); break;
      case 'editar': abrir(btn.dataset.id); break;
      case 'excluir': abrirExclusao(btn.dataset.id); break;
      case 'excluir-do-form': {
        const alvo = editando;
        $('#dlg-item').close();
        if (alvo) abrirExclusao(alvo.id);
        break;
      }
      default: break;
    }
  });

  $('#busca').addEventListener('input', (e) => { tela.busca = e.target.value; render(); });

  // Outra pessoa pode ter cadastrado ou desativado: recarrega ao voltar para a aba.
  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !T.ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  $('#dlg-item-t').dataset.novo = $('#dlg-item-t').textContent;
  render();
  carregar().catch((e) => {
    $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
  });
})(window);
