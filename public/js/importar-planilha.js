/**
 * CPO Flow — importar despesas de uma planilha (resources/views/telas/importar-planilha).
 * Três etapas: enviar o arquivo, dizer qual coluna é qual e conferir a prévia.
 * O servidor guarda o arquivo e devolve um código (token); a análise e a
 * gravação são do App\Planilhas\ImportadorDePlanilha. Nada é gravado antes de "Importar".
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, $$, toast, confirmar, limparErros, erroCampo, enviarForm } = T;

  const tela = {
    campos: [],
    categorias: [],
    historico: [],
    maximoDeLinhas: 0,
    planilha: null, // { token, nomeArquivo, cabecalhos, linhas, amostra, sugestao }
    previa: null,
    etapa: 1
  };

  const esc = UI.esc;
  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

  async function carregar() {
    const dados = await api.get('planilhas');
    tela.campos = dados.campos;
    tela.categorias = dados.categorias;
    tela.historico = dados.historico;
    tela.maximoDeLinhas = dados.maximoDeLinhas;
    $('#imp-arquivo-dica').textContent = `Excel (.xlsx), LibreOffice (.ods) ou CSV, até 5 MB e ${dados.maximoDeLinhas.toLocaleString('pt-BR')} linhas. Só a primeira aba é lida.`;
    renderHistorico();
  }

  // ---------------- etapas ----------------

  function irPara(etapa) {
    tela.etapa = etapa;
    [1, 2, 3].forEach((n) => { $(`#etapa-${n}`).hidden = n !== etapa; });
    $$('.passos-importacao li').forEach((li) => {
      const n = Number(li.dataset.etapa);
      li.classList.toggle('feita', n < etapa);
      if (n === etapa) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
    });
    const titulo = $(`#etapa-${etapa}-t`);
    titulo.setAttribute('tabindex', '-1');
    titulo.focus({ preventScroll: true });
    $(`#etapa-${etapa}`).scrollIntoView({ block: 'nearest' });
  }

  /** Erros do Laravel com o nome inteiro do campo ("colunas.descricao"). */
  function mostrarErros(form, e) {
    limparErros(form);
    if (!e.campos) return false;
    let primeiro = null;
    Object.entries(e.campos).forEach(([campo, msgs]) => {
      const p = form.querySelector(`[data-erro="${CSS.escape(campo)}"]`);
      if (!p) return;
      p.textContent = msgs[0];
      const input = form.elements[campo];
      if (input && input.setAttribute) input.setAttribute('aria-invalid', 'true');
      primeiro = primeiro || input || p;
    });
    if (primeiro && primeiro.focus) primeiro.focus();
    return primeiro !== null;
  }

  // ---------------- 1. arquivo ----------------

  const formArquivo = $('#form-arquivo');

  formArquivo.addEventListener('submit', (e) => {
    e.preventDefault();
    limparErros(formArquivo);
    const input = formArquivo.elements.planilha;
    if (!input.files.length) { erroCampo(formArquivo, 'planilha', 'Escolha a planilha.'); return; }
    if (input.files[0].size > 5 * 1024 * 1024) { erroCampo(formArquivo, 'planilha', 'A planilha tem mais de 5 MB.'); return; }
    const dados = new FormData();
    dados.append('planilha', input.files[0]);
    $('#resultado').hidden = true;
    enviarForm(formArquivo, async () => {
      tela.planilha = await api.enviar('planilhas/arquivo', dados);
      tela.previa = null;
      montarColunas();
      irPara(2);
    });
  });

  // ---------------- 2. colunas ----------------

  const formColunas = $('#form-colunas');

  function montarColunas() {
    const p = tela.planilha;
    $('#imp-nome').textContent = p.nomeArquivo;
    $('#imp-amostra').innerHTML = `
      <thead><tr><th>Linha</th>${p.cabecalhos.map((c) => `<th>${esc(c)}</th>`).join('')}</tr></thead>
      <tbody>${p.amostra.map((l) => `<tr><td class="num">${l.numero}</td>${l.valores.map((v) => `<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</tbody>`;
    $('#imp-linhas').textContent = `${plural(p.linhas, 'linha', 'linhas')} com dados.`;
    const opcoes = p.cabecalhos.map((c, i) => ({ id: i, nome: c || `Coluna ${i + 1}` }));
    $('#imp-colunas').innerHTML = tela.campos.map((c) => {
      const nome = `colunas.${c.valor}`;
      const id = `imp-col-${c.valor}`;
      const sugerida = p.sugestao[c.valor];
      return `
        <div class="campo">
          <label for="${id}">${esc(c.rotulo)}${c.obrigatorio ? '' : ' <span class="opcional">opcional</span>'}</label>
          <select id="${id}" name="${esc(nome)}">${UI.opcoes(opcoes, sugerida === null || sugerida === undefined ? '' : sugerida, 'Não importar')}</select>
          ${c.ajuda ? `<p class="dica">${esc(c.ajuda)}</p>` : ''}
          <p class="erro" data-erro="${esc(nome)}"></p>
        </div>`;
    }).join('');
    $('#imp-categoria').innerHTML = UI.opcoes(tela.categorias, '', 'Nenhuma (linha sem categoria fica de fora)');
    limparErros(formColunas);
  }

  function escolhas() {
    const colunas = {};
    tela.campos.forEach((c) => {
      const v = formColunas.elements[`colunas.${c.valor}`].value;
      colunas[c.valor] = v === '' ? null : Number(v);
    });
    const categoria = formColunas.elements.categoriaPadraoId.value;
    return { token: tela.planilha.token, colunas, categoriaPadraoId: categoria ? Number(categoria) : null };
  }

  formColunas.addEventListener('submit', async (e) => {
    e.preventDefault();
    limparErros(formColunas);
    const faltando = tela.campos.filter((c) => c.obrigatorio && formColunas.elements[`colunas.${c.valor}`].value === '');
    if (faltando.length) {
      mostrarErros(formColunas, { campos: Object.fromEntries(faltando.map((c) => [`colunas.${c.valor}`, [`Escolha a coluna de "${c.rotulo}".`]])) });
      return;
    }
    const botao = $('button[type="submit"]', formColunas);
    botao.disabled = true;
    try {
      tela.previa = await api.enviar('planilhas/previa', escolhas());
      renderPrevia();
      irPara(3);
    } catch (err) {
      if (!mostrarErros(formColunas, err)) toast(err.message || 'Não foi possível montar a prévia.', true);
    } finally {
      botao.disabled = false;
    }
  });

  // ---------------- 3. prévia ----------------

  function tabela(cabecalhos, linhas) {
    return `<div class="rolagem"><table class="tabela">
      <thead><tr>${cabecalhos.map((c) => `<th${c.num ? ' class="num"' : ''}>${esc(c.t)}</th>`).join('')}</tr></thead>
      <tbody>${linhas.join('')}</tbody></table></div>`;
  }

  function renderPrevia() {
    const p = tela.previa;
    const r = p.resumo;
    const partes = [];
    partes.push(`
      <dl class="resumo-importacao">
        <div><dt>Despesas que entram</dt><dd class="num">${r.entram}</dd></div>
        <div><dt>Já pagas</dt><dd class="num">${r.pagas}</dd></div>
        <div><dt>Valor total</dt><dd class="num">${esc(F.moeda(r.total))}</dd></div>
        <div><dt>Com erro</dt><dd class="num${r.comErro ? ' texto-neg' : ''}">${r.comErro}</dd></div>
        <div><dt>Já existiam</dt><dd class="num">${r.duplicadas}</dd></div>
      </dl>`);
    partes.push(r.entram === 0
      ? '<p class="fatura-motivo falha"><b>Nenhuma linha pode ser importada</b>Corrija a planilha com o que a lista abaixo aponta e envie de novo, ou volte e confira as colunas.</p>'
      : '<p class="folha-texto">Linhas com erro e as que já existiam no sistema ficam de fora. Despesas em aberto seguem a regra de aprovação, como as lançadas à mão. As que têm "Pago em" entram já pagas. Clique em <b>Importar</b> para gravar.</p>');

    if (p.novos.length) {
      partes.push(`
        <div class="secao-previa">
          <h3 class="ficha-t">Cadastros novos</h3>
          <p class="dica">Não existem no sistema e serão cadastrados. Se algum for só um nome escrito diferente, corrija na planilha para usar o cadastro que já existe.</p>
          <div class="novos-cadastros">${p.novos.map((n) => `
            <div><strong>${esc(n.titulo)} (${n.total})</strong>
              <ul>${n.nomes.map((nome) => `<li>${esc(nome)}</li>`).join('')}${n.total > n.nomes.length ? `<li>e mais ${n.total - n.nomes.length}</li>` : ''}</ul>
            </div>`).join('')}
          </div>
        </div>`);
    }

    if (p.deFora.length) {
      partes.push(`
        <div class="secao-previa">
          <h3 class="ficha-t">Linhas que ficam de fora (${p.totalDeFora})</h3>
          ${tabela([{ t: 'Linha', num: true }, { t: 'Descrição' }, { t: 'Motivo' }], p.deFora.map((l) => `
            <tr><td class="num">${l.linha}</td><td>${esc(l.descricao || '—')}</td><td class="${l.erro ? 'texto-neg' : ''}">${esc(l.motivo)}</td></tr>`))}
          ${p.totalDeFora > p.deFora.length ? `<p class="dica">Mostrando as ${p.deFora.length} primeiras.</p>` : ''}
        </div>`);
    }

    if (p.comAviso.length) {
      partes.push(`
        <div class="secao-previa">
          <h3 class="ficha-t">Entram com aviso (${p.totalComAviso})</h3>
          ${tabela([{ t: 'Linha', num: true }, { t: 'Descrição' }, { t: 'Aviso' }], p.comAviso.map((l) => `
            <tr><td class="num">${l.linha}</td><td>${esc(l.descricao)}</td><td class="texto-aviso">${esc(l.aviso)}</td></tr>`))}
        </div>`);
    }

    if (p.entram.length) {
      partes.push(`
        <div class="secao-previa">
          <h3 class="ficha-t">Como as despesas vão entrar</h3>
          ${r.entram > p.entram.length ? `<p class="dica">Mostrando as ${p.entram.length} primeiras de ${r.entram}.</p>` : ''}
          ${tabela([{ t: 'Linha', num: true }, { t: 'Descrição' }, { t: 'Fornecedor' }, { t: 'Categoria' }, { t: 'Valor', num: true }, { t: 'Vencimento' }, { t: 'Situação' }], p.entram.map((l) => `
            <tr>
              <td class="num">${l.linha}</td><td>${esc(l.descricao)}</td><td>${esc(l.fornecedor || '—')}</td>
              <td>${esc(l.categoria || 'Categoria escolhida')}</td>
              <td class="num">${l.valor === null ? '—' : esc(F.moeda(l.valor))}</td>
              <td class="num">${l.vencimento ? esc(F.data(l.vencimento)) : '—'}</td>
              <td>${l.pagoEm ? `Paga em ${esc(F.data(l.pagoEm))}` : (l.valor === null ? 'Aguardando valor' : 'A pagar')}</td>
            </tr>`))}
        </div>`);
    }

    $('#imp-previa').innerHTML = partes.join('');
    $('[data-acao="importar"]').disabled = r.entram === 0;
  }

  let importando = false;

  async function importar(botao) {
    if (importando || !tela.previa || tela.previa.resumo.entram === 0) return;
    const r = tela.previa.resumo;
    const ok = await confirmar({
      titulo: 'Importar a planilha',
      texto: `${plural(r.entram, 'despesa entra', 'despesas entram')}, somando ${F.moeda(r.total)}.${r.pagas ? ` ${plural(r.pagas, 'já paga', 'já pagas')}.` : ''}`,
      ok: 'Importar'
    });
    if (!ok) return;
    importando = true;
    botao.disabled = true;
    botao.textContent = 'Importando…';
    try {
      const resultado = await api.enviar('planilhas', escolhas());
      tela.historico = [resultado.registro, ...tela.historico.filter((h) => h.id !== resultado.registro.id)].slice(0, 10);
      renderHistorico();
      recomecar();
      const caixa = $('#resultado');
      caixa.className = 'aviso-busca ok';
      caixa.innerHTML = `<b>${esc(resultado.titulo)}</b><span>${esc(resultado.texto)}</span><a class="btn btn-sec btn-p" href="${esc(resultado.registro.despesas)}">Ver as despesas importadas</a>`;
      caixa.hidden = false;
      caixa.scrollIntoView({ block: 'nearest' });
      toast(resultado.titulo);
    } catch (err) {
      toast(err.message || 'A planilha não foi importada.', true);
    } finally {
      importando = false;
      botao.disabled = false;
      botao.textContent = 'Importar';
    }
  }

  function recomecar() {
    tela.planilha = null;
    tela.previa = null;
    formArquivo.reset();
    limparErros(formArquivo);
    $('#imp-previa').innerHTML = '';
    irPara(1);
  }

  // ---------------- histórico ----------------

  function renderHistorico() {
    const lista = $('#historico');
    if (!tela.historico.length) {
      lista.innerHTML = '<li class="vazio">Nenhuma planilha importada ainda.</li>';
      return;
    }
    lista.innerHTML = tela.historico.map((h) => {
      const nome = h.arquivo
        ? `<a href="${esc(h.arquivo)}" target="_blank" rel="noopener">${esc(h.nomeArquivo)}</a>`
        : esc(h.nomeArquivo);
      const ignoradas = h.ignoradas > 0
        ? `<details class="motivos"><summary>${plural(h.ignoradas, 'linha ficou de fora', 'linhas ficaram de fora')}</summary><ul>${h.motivos.map((m) => `<li>${esc(m)}</li>`).join('')}</ul></details>`
        : '';
      return `
        <li class="item item-planilha">
          <div class="item-corpo">
            <span class="item-nome"><span>${nome}</span></span>
            <small>${esc(h.quando)}${h.por ? ` · por ${esc(h.por)}` : ''} · cadastros novos: ${esc(h.cadastros)}</small>
            <small>${plural(h.criadas, 'despesa importada', 'despesas importadas')}${h.pagas ? ` (${h.pagas} já pagas)` : ''}</small>
            ${ignoradas}
          </div>
          <span class="item-valor"><a class="link-acao" href="${esc(h.despesas)}">Ver despesas</a></span>
        </li>`;
    }).join('');
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    if (btn.dataset.acao === 'etapa') {
      const etapa = Number(btn.dataset.etapa);
      if (etapa === 1) { $('#resultado').hidden = true; irPara(1); }
      if (etapa === 2 && tela.planilha) irPara(2);
    }
    if (btn.dataset.acao === 'importar') importar(btn);
  });

  // ---------------- início ----------------

  carregar().catch((e) => {
    $('#historico').innerHTML = `<li class="vazio">${esc(e.message || 'Não foi possível carregar.')}</li>`;
  });
})(window);
