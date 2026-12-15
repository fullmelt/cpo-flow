/**
 * CPO Flow — tela de perfis e permissões (resources/views/telas/perfis.blade.php),
 * com as regras de aprovação de despesas. O Administrador não se edita; perfil
 * pronto não se exclui; perfil criado na tela, só quando ninguém o usa.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, $$, toast, confirmar, limparErros, erroCampo, centavos, enviarForm } = T;

  const tela = { perfis: [], permissoes: [], regras: null, carregado: false };
  const perfil = (id) => tela.perfis.find((p) => String(p.id) === String(id));
  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

  async function carregar() {
    const dados = await api.get('perfis');
    tela.perfis = dados.perfis;
    tela.permissoes = dados.permissoes;
    tela.regras = dados.regras;
    tela.carregado = true;
    render();
  }

  // ---------------- regras de aprovação ----------------

  function resumoDasRegras(r) {
    if (!r.exigir) return 'Desligada: as despesas podem ser pagas sem aprovação.';
    const valor = r.aPartirDeCentavos > 0 ? `a partir de ${F.moeda(r.aPartirDeCentavos)}` : 'de qualquer valor';
    const recorrencias = r.incluirRecorrencias ? 'inclusive as geradas por recorrências' : 'menos as geradas por recorrências';
    return `Ligada: despesas ${valor}, ${recorrencias}, só podem ser pagas depois de aprovadas por quem tem a permissão "Aprovar despesas".`;
  }

  const formRegras = $('#form-regras');

  function mostrarDetalhesDasRegras() {
    $('#regras-detalhes').hidden = !formRegras.elements.exigir.checked;
  }

  function abrirRegras() {
    const r = tela.regras;
    if (!r) return;
    formRegras.reset();
    limparErros(formRegras);
    const f = formRegras.elements;
    f.exigir.checked = r.exigir;
    f.aPartirDeCentavos.value = F.numero(r.aPartirDeCentavos);
    f.incluirRecorrencias.checked = r.incluirRecorrencias;
    mostrarDetalhesDasRegras();
    $('#dlg-regras').showModal();
  }

  formRegras.elements.exigir.addEventListener('change', mostrarDetalhesDasRegras);

  formRegras.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formRegras.elements;
    limparErros(formRegras);
    const dados = { exigir: f.exigir.checked, incluirRecorrencias: f.incluirRecorrencias.checked, aPartirDeCentavos: null };
    if (dados.exigir) {
      const valor = centavos(f.aPartirDeCentavos);
      if (valor === null || Number.isNaN(valor)) { erroCampo(formRegras, 'aPartirDeCentavos', 'Informe a partir de qual valor (0,00 para todas).'); return; }
      dados.aPartirDeCentavos = valor;
    }
    enviarForm(formRegras, async () => {
      const r = await api.enviar('regras-de-aprovacao', dados);
      $('#dlg-regras').close();
      toast(r.liberadas > 0
        ? `Regras salvas. ${plural(r.liberadas, 'despesa que esperava aprovação foi liberada', 'despesas que esperavam aprovação foram liberadas')}.`
        : 'Regras salvas');
      await carregar();
    });
  });

  // ---------------- lista ----------------

  function linha(p) {
    const selos = [
      p.administrador ? '<span class="selo selo-texto selo-paga">Todas as permissões, sempre</span>' : '',
      p.padrao && !p.administrador ? '<span class="selo selo-texto selo-inativo">Pronto do sistema</span>' : '',
      p.meu ? '<span class="selo selo-texto selo-aprovacao">Seu perfil</span>' : ''
    ].join('');
    const permissoes = p.administrador
      ? ''
      : (p.rotulos.length
        ? `<ul class="permissoes">${p.rotulos.map((r) => `<li>${UI.esc(r)}</li>`).join('')}</ul>`
        : '<small>Nenhuma permissão.</small>');
    const corpo = `
      <span class="item-nome"><span>${UI.esc(p.nome)}</span>${selos}</span>
      ${p.descricao ? `<small>${UI.esc(p.descricao)}</small>` : ''}
      ${permissoes}`;
    return `
      <li class="item item-perfil" data-id="${p.id}">
        ${p.pode.editar
          ? `<button type="button" class="item-corpo" data-acao="editar" data-id="${p.id}" aria-label="Editar ${UI.esc(p.nome)}">${corpo}</button>`
          : `<div class="item-corpo">${corpo}</div>`}
        <span class="item-uso">${p.usuarios ? plural(p.usuarios, 'usuário', 'usuários') : 'Ninguém usa'}</span>
      </li>`;
  }

  function render() {
    if (!tela.carregado) return;
    $('#regras-resumo').textContent = resumoDasRegras(tela.regras);
    $('#lista').innerHTML = tela.perfis.length
      ? tela.perfis.map(linha).join('')
      : '<li class="vazio">Nenhum perfil.</li>';
  }

  // ---------------- criar / editar / excluir ----------------

  const form = $('#form-perfil');
  let editando = null;

  function abrir(id) {
    editando = id ? perfil(id) : null;
    const p = editando || { permissoes: [] };
    form.reset();
    limparErros(form);
    const f = form.elements;
    $('#dlg-perfil-t').textContent = editando ? `Editar ${p.nome}` : 'Novo perfil';
    f.nome.value = p.nome || '';
    f.nome.disabled = !!p.padrao;
    $('#perfil-nome-dica').hidden = !p.padrao;
    f.descricao.value = p.descricao || '';
    $('#perfil-permissoes').innerHTML = tela.permissoes.map((o) => `
      <label class="escolha">
        <input type="checkbox" name="permissoes" value="${UI.esc(o.id)}" ${p.permissoes.includes(o.id) ? 'checked' : ''}>
        <span>${UI.esc(o.nome)}</span>
      </label>`).join('');
    const uso = $('#perfil-uso');
    uso.hidden = !editando;
    if (editando) {
      uso.textContent = p.usuarios
        ? `Usado por ${plural(p.usuarios, 'pessoa', 'pessoas')}: a mudança vale na hora para todas.`
        : 'Ninguém usa este perfil ainda.';
    }
    $('[data-acao="excluir"]', form).hidden = !(editando && p.pode.excluir);
    $('#dlg-perfil').showModal();
    (p.padrao ? f.descricao : f.nome).focus();
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = form.elements;
    limparErros(form);
    if (!f.nome.disabled && !f.nome.value.trim()) { erroCampo(form, 'nome', 'Informe o nome.'); return; }
    const dados = {
      nome: f.nome.disabled ? null : f.nome.value.trim(),
      descricao: f.descricao.value.trim(),
      permissoes: $$('input[name="permissoes"]:checked', form).map((c) => c.value)
    };
    enviarForm(form, async () => {
      const salvo = editando
        ? await api.enviar(`perfis/${editando.id}`, dados)
        : await api.enviar('perfis', dados);
      $('#dlg-perfil').close();
      toast(`${salvo.nome} ${editando ? 'salvo' : 'criado'}`);
      await carregar();
    });
  });

  async function excluir() {
    const alvo = editando;
    if (!alvo) return;
    const ok = await confirmar({
      titulo: `Excluir o perfil ${alvo.nome}?`,
      texto: 'O perfil sai da lista. Só dá para excluir perfil que ninguém usa.',
      ok: 'Excluir',
      perigo: true
    });
    if (!ok) return;
    try {
      await api.enviar(`perfis/${alvo.id}/exclusao`);
      $('#dlg-perfil').close();
      toast(`${alvo.nome} excluído`);
      await carregar();
    } catch (e) {
      toast(e.message, true);
    }
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    switch (btn.dataset.acao) {
      case 'novo': abrir(null); break;
      case 'editar': abrir(btn.dataset.id); break;
      case 'excluir': excluir(); break;
      case 'regras': abrirRegras(); break;
      case 'marcar-todas': {
        const caixas = $$('input[name="permissoes"]', form);
        const todas = caixas.every((c) => c.checked);
        caixas.forEach((c) => { c.checked = !todas; });
        break;
      }
      default: break;
    }
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !T.ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  carregar().catch((e) => {
    $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
    $('#regras-resumo').textContent = '';
  });
})(window);
