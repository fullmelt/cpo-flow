/**
 * CPO Flow — tela de integrações (resources/views/telas/integracoes). Lista os
 * conectores e abre a folha de configuração, montada com os campos que o
 * servidor manda (App\Integracoes\CampoDeIntegracao).
 *
 * Credencial nunca vem do servidor: o campo aparece vazio, com "salva" quando
 * já existe. Em branco mantém a salva; preenchida, troca.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, $$, toast, limparErros, centavos } = T;

  const tela = { integracoes: [], carregado: false };
  const integracao = (chave) => tela.integracoes.find((i) => i.chave === chave);

  async function carregar() {
    const dados = await api.get('integracoes');
    tela.integracoes = dados.integracoes;
    tela.carregado = true;
    render();
  }

  // ---------------- lista ----------------

  function linha(i) {
    const selos = [
      i.ativa ? '<span class="selo selo-pago">Ativa</span>' : '<span class="selo selo-inativo">Inativa</span>',
      i.configurada ? '' : '<span class="selo selo-pendente">Faltam credenciais</span>'
    ].join('');
    const ultima = i.ultimaImportacao
      ? `<small>Última importação: ${UI.esc(i.ultimaImportacao.quando)} · <span class="${i.ultimaImportacao.sucesso ? 'texto-pos' : 'texto-neg'}">${UI.esc(i.ultimaImportacao.situacao)}</span></small>`
      : '';
    return `
      <li class="item${i.ativa ? '' : ' inativo'}" data-chave="${UI.esc(i.chave)}">
        <button type="button" class="item-corpo" data-acao="configurar" data-chave="${UI.esc(i.chave)}" aria-label="Configurar ${UI.esc(i.nome)}">
          <span class="item-nome"><span>${UI.esc(i.nome)}</span>${selos}</span>
          <small>${UI.esc(i.descricao)}</small>
          ${ultima}
        </button>
        <span class="item-valor"><span class="link-acao" aria-hidden="true">Configurar</span></span>
      </li>`;
  }

  function render() {
    if (!tela.carregado) return;
    $('#lista').innerHTML = tela.integracoes.map(linha).join('');
  }

  // ---------------- formulário ----------------

  const form = $('#form-integracao');
  let editando = null;

  /** Nome do campo no formulário e na chave de erro do Laravel ("credenciais.api_key"). */
  const nomeDe = (grupo, campo) => `${grupo}.${campo.nome}`;

  function campoHtml(grupo, campo) {
    const nome = nomeDe(grupo, campo);
    const id = `int-${grupo}-${campo.nome}`;
    const credencial = grupo === 'credenciais';
    const salva = credencial && campo.informada;
    const placeholder = salva ? 'Salva (em branco, mantém)' : (campo.exemplo || '');
    const atrib = `id="${id}" name="${UI.esc(nome)}" placeholder="${UI.esc(placeholder)}" autocomplete="off" spellcheck="false"`;
    let entrada;
    if (campo.tipo === 'texto_longo') {
      entrada = `<textarea ${atrib} rows="4"></textarea>`;
    } else if (campo.tipo === 'escolha') {
      entrada = `<select id="${id}" name="${UI.esc(nome)}">${UI.opcoes(campo.opcoes, campo.valor || '', campo.obrigatorio ? null : 'Nenhuma')}</select>`;
    } else if (campo.tipo === 'dinheiro') {
      entrada = `<input ${atrib} type="text" inputmode="decimal" data-moeda value="${UI.esc(F.numero(Number(campo.valor) || 0))}">`;
    } else if (campo.tipo === 'percentual') {
      const v = campo.valor === null || campo.valor === undefined ? '0' : String(campo.valor).replace('.', ',');
      entrada = `<input ${atrib} type="text" inputmode="decimal" value="${UI.esc(v)}">`;
    } else {
      const tipo = campo.tipo === 'senha' ? 'password' : 'text';
      const valor = credencial ? '' : (campo.valor || '');
      entrada = `<input ${atrib} type="${tipo}" maxlength="1000" value="${UI.esc(valor)}">`;
    }
    const estado = credencial
      ? ` <span class="selo selo-texto ${salva ? 'selo-pago' : 'selo-pendente'}">${salva ? 'salva' : 'falta'}</span>`
      : '';
    return `
      <div class="campo">
        <label for="${id}">${UI.esc(campo.rotulo)}${estado}</label>
        ${entrada}
        ${campo.ajuda ? `<p class="dica">${UI.esc(campo.ajuda)}</p>` : ''}
        <p class="erro" data-erro="${UI.esc(nome)}"></p>
      </div>`;
  }

  function abrir(chave) {
    editando = integracao(chave);
    if (!editando) { toast('Integração não encontrada.', true); return; }
    const i = editando;
    form.reset();
    limparErros(form);
    $('#dlg-integracao-t').textContent = `Configurar ${i.nome}`;
    $('#int-descricao').textContent = i.descricao;
    $('#int-texto-ativa').textContent = i.textoAtiva;
    form.elements.ativa.checked = i.ativa;
    $('#int-cred-dica').textContent = i.configurada
      ? 'Salvas e criptografadas. Deixe em branco para manter; preencha só para trocar.'
      : 'Ainda não informadas.';
    $('#int-credenciais').innerHTML = i.credenciais.map((c) => campoHtml('credenciais', c)).join('');
    $('#int-configuracao').innerHTML = i.configuracao.map((c) => campoHtml('configuracao', c)).join('');
    $('#int-config-grupo').hidden = i.configuracao.length === 0;
    mostrarTeste(null);
    atualizarBotaoTeste();
    $('#dlg-integracao').showModal();
    form.elements.ativa.focus();
  }

  function atualizarBotaoTeste() {
    const botao = $('[data-acao="testar"]', form);
    botao.disabled = !editando || !editando.configurada;
    botao.title = botao.disabled ? 'Salve as credenciais primeiro.' : '';
  }

  function mostrarTeste(resultado) {
    const caixa = $('#int-teste');
    if (!resultado) { caixa.hidden = true; caixa.textContent = ''; return; }
    caixa.hidden = false;
    caixa.className = `teste-conexao ${resultado.ok ? 'ok' : 'falha'}`;
    caixa.textContent = resultado.texto;
  }

  /** Erros do Laravel vêm com o nome inteiro do campo ("configuracao.moeda"). */
  function mostrarErros(e) {
    limparErros(form);
    if (!e.campos) return false;
    let primeiro = null;
    Object.entries(e.campos).forEach(([campo, msgs]) => {
      const p = form.querySelector(`[data-erro="${CSS.escape(campo)}"]`);
      if (!p) return;
      p.textContent = msgs[0];
      const input = form.elements[campo];
      if (input && input.setAttribute) { input.setAttribute('aria-invalid', 'true'); primeiro = primeiro || input; }
      if (!primeiro) primeiro = p;
    });
    if (primeiro && primeiro.focus) primeiro.focus();
    return primeiro !== null;
  }

  function dadosDoForm() {
    const i = editando;
    const dados = { ativa: form.elements.ativa.checked, credenciais: {}, configuracao: {} };
    const erros = {};
    i.credenciais.forEach((c) => {
      const v = form.elements[nomeDe('credenciais', c)].value.trim();
      if (v) dados.credenciais[c.nome] = v;
    });
    i.configuracao.forEach((c) => {
      const nome = nomeDe('configuracao', c);
      const input = form.elements[nome];
      if (c.tipo === 'dinheiro') {
        const v = centavos(input);
        if (Number.isNaN(v)) erros[nome] = ['Valor inválido. Use o formato 1.234,56.'];
        dados.configuracao[c.nome] = v === null ? 0 : v;
      } else if (c.tipo === 'percentual') {
        const texto = input.value.trim().replace(/\s|%/g, '').replace(',', '.');
        if (texto && !/^\d+(\.\d{1,2})?$/.test(texto)) erros[nome] = ['Use um número de 0 a 100, com até duas casas (ex.: 6,38).'];
        dados.configuracao[c.nome] = texto || '0';
      } else {
        dados.configuracao[c.nome] = input.value.trim() || null;
      }
    });
    return { dados, erros };
  }

  let salvando = false;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (salvando || !editando) return;
    const { dados, erros } = dadosDoForm();
    if (Object.keys(erros).length) { mostrarErros({ campos: erros }); return; }
    salvando = true;
    const botao = $('button[type="submit"]', form);
    botao.disabled = true;
    try {
      const salva = await api.enviar(`integracoes/${editando.chave}`, dados);
      tela.integracoes = tela.integracoes.map((i) => (i.chave === salva.chave ? salva : i));
      render();
      $('#dlg-integracao').close();
      toast(`${salva.nome}: configuração salva${salva.configurada && !salva.ativa ? ' (inativa)' : ''}`);
    } catch (err) {
      if (!mostrarErros(err)) toast(err.message || 'Não foi possível salvar.', true);
    } finally {
      salvando = false;
      botao.disabled = false;
    }
  });

  async function testar() {
    if (!editando || !editando.configurada) return;
    const botao = $('[data-acao="testar"]', form);
    botao.disabled = true;
    mostrarTeste({ ok: true, texto: 'Testando a conexão…' });
    try {
      const r = await api.enviar(`integracoes/${editando.chave}/teste`);
      mostrarTeste({ ok: true, texto: r.mensagem });
    } catch (err) {
      mostrarTeste({ ok: false, texto: err.message || 'Não foi possível testar agora.' });
    } finally {
      atualizarBotaoTeste();
    }
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    if (btn.dataset.acao === 'configurar') abrir(btn.dataset.chave);
    if (btn.dataset.acao === 'testar') testar();
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !T.ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  carregar()
    .then(() => {
      // link "?configurar=cloudtalk" (vem dos avisos das outras telas)
      const url = new URL(root.location.href);
      const chave = url.searchParams.get('configurar');
      if (chave) {
        url.searchParams.delete('configurar');
        root.history.replaceState(null, '', url);
        if (integracao(chave)) abrir(chave);
      }
    })
    .catch((e) => {
      $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
    });
})(window);
