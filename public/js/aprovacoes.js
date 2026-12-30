/**
 * CPO Flow — fila de aprovações (/aprovacoes): as despesas que esperam
 * aprovação, das que têm alerta "Conferir" às sem alerta. Atalhos de teclado
 * (J/K, A, R, X, O) e aprovação de várias de uma vez. Aprovar ou recusar uma
 * só usa o CPO.acoesDespesa, como nas outras telas.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;
  const esc = UI.esc;
  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api, cadastros: () => null });
  const { $, toast, confirmar } = T;
  const urlDetalhe = (id) => app.dataset.detalhe.replace('__ID__', encodeURIComponent(id));

  const tela = { dados: null, foco: null, selecao: new Set() };

  const despesa = (id) => (tela.dados ? tela.dados.despesas.find((d) => String(d.id) === String(id)) : null);
  const decidiveis = () => (tela.dados ? tela.dados.despesas.filter((d) => d.pode.aprovar) : []);

  // ---------------- carregar ----------------

  async function carregar() {
    const dados = await api.get('aprovacoes');
    tela.dados = dados;
    // o que saiu da fila sai da seleção
    const ids = new Set(dados.despesas.filter((d) => d.pode.aprovar).map((d) => d.id));
    tela.selecao.forEach((id) => { if (!ids.has(id)) tela.selecao.delete(id); });
    render();
  }

  // ---------------- desenhar ----------------

  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

  /** "há 3 horas", "há 2 dias"; e se passou de um dia. */
  function espera(iso) {
    if (!iso) return { texto: '', demorando: false };
    const horas = Math.max(0, (Date.now() - new Date(iso).getTime()) / 36e5);
    if (horas < 1) return { texto: 'esperando há menos de 1 hora', demorando: false };
    if (horas < 24) return { texto: `esperando há ${plural(Math.floor(horas), 'hora', 'horas')}`, demorando: false };
    return { texto: `esperando há ${plural(Math.floor(horas / 24), 'dia', 'dias')}`, demorando: true };
  }

  function vencimento(iso) {
    const dias = Math.round((new Date(`${iso}T12:00:00`) - new Date(`${F.isoHoje()}T12:00:00`)) / 864e5);
    if (dias < 0) return { texto: `Venceu em ${F.data(iso)}`, classe: 'neg' };
    if (dias === 0) return { texto: 'Vence hoje', classe: 'neg' };
    if (dias <= 3) return { texto: `Vence em ${plural(dias, 'dia', 'dias')} (${F.diaMes(iso)})`, classe: 'aviso' };
    return { texto: `Vence ${F.data(iso)}`, classe: '' };
  }

  function seloRisco(d) {
    return d.risco === 'ok'
      ? '<span class="selo selo-sem-alerta">Sem alerta</span>'
      : UI.seloAlerta(d);
  }

  function item(d) {
    const venc = vencimento(d.vencimento);
    const esp = espera(d.aguardandoDesde);
    const marcada = tela.selecao.has(d.id);
    const info = [d.fornecedor, d.categoria, d.centroCusto].filter(Boolean).map(esc).join(' · ');
    const extra = [
      `Lançada por ${esc(d.lancadaPor)}`,
      esp.texto ? `<span class="${esp.demorando ? 'demorando' : ''}">${esc(esp.texto)}</span>` : '',
      d.numeroDocumento ? `Doc. ${esc(d.numeroDocumento)}` : '',
      d.anexos.length ? esc(plural(d.anexos.length, 'anexo', 'anexos')) : '<span class="aviso">sem anexo</span>'
    ].filter(Boolean).join(' · ');
    const marcar = d.pode.aprovar
      ? `<label class="fila-marcar"><input type="checkbox" data-acao="marcar" data-id="${d.id}"${marcada ? ' checked' : ''}><span class="sr">Selecionar ${esc(d.descricao)}</span></label>`
      : '<span class="fila-marcar" aria-hidden="true"></span>';
    const acoes = d.pode.aprovar
      ? `<button type="button" class="btn btn-pri btn-p" data-acao="aprovar" data-id="${d.id}" aria-label="Aprovar ${esc(d.descricao)}">Aprovar</button>
         <button type="button" class="btn btn-sec btn-p" data-acao="recusar" data-id="${d.id}" aria-label="Recusar ${esc(d.descricao)}">Recusar</button>`
      : `<p class="dica">${d.lancadaPorMim ? 'Você lançou: outra pessoa aprova.' : 'Seu perfil não decide esta.'}</p>`;
    return `
      <li class="fila-item risco-${esc(d.risco)}${marcada ? ' selecionado' : ''}${tela.foco === d.id ? ' foco' : ''}${d.pode.aprovar ? '' : ' so-ver'}" data-id="${d.id}" tabindex="-1">
        ${marcar}
        <div class="fila-corpo">
          <div class="fila-topo">
            <a class="fila-nome" href="${esc(urlDetalhe(d.id))}">${esc(d.descricao)}</a>
            ${seloRisco(d)}
            <span class="fila-valor num">${esc(d.valor != null ? F.moeda(d.valor) : 'Sem valor')}</span>
          </div>
          <p class="fila-info">${info}${info ? ' · ' : ''}<span class="${venc.classe}">${esc(venc.texto)}</span></p>
          <p class="fila-info fila-extra">${extra}</p>
          ${d.observacoes ? `<p class="fila-obs">${esc(d.observacoes)}</p>` : ''}
          ${UI.alertas(d.alertas, urlDetalhe)}
        </div>
        <div class="fila-acoes">${acoes}</div>
      </li>`;
  }

  function render() {
    const { despesas, resumo } = tela.dados;
    $('#fila-resumo').textContent = resumo.total
      ? `${plural(resumo.total, 'despesa aguardando', 'despesas aguardando')} · ${F.moeda(resumo.valor)}`
        + (resumo.paraMim !== resumo.total ? ` · ${resumo.paraMim} para você decidir` : '')
      : '';
    $('#fila-indicadores').innerHTML = resumo.paraMim ? [
      ['alto', 'Conferir', resumo.conferir],
      ['atencao', 'Atenção', resumo.atencao],
      ['ok', 'Sem alerta', resumo.semAlerta]
    ].map(([chave, rotulo, n]) => `<span class="fila-ind risco-${chave}"><b class="num">${n}</b> ${rotulo}</span>`).join('') : '';
    $('[data-acao="selecionar-sem-alerta"]').disabled = !resumo.semAlerta;

    if (!tela.foco || !despesa(tela.foco)) tela.foco = despesas.length ? despesas[0].id : null;
    $('#fila').innerHTML = despesas.length
      ? despesas.map(item).join('')
      : '<li class="vazio-geral"><strong>Nada esperando aprovação.</strong><span>Quando uma despesa precisar de aprovação, ela aparece aqui.</span></li>';
    renderLote();
  }

  function renderLote() {
    const n = tela.selecao.size;
    $('#barra-lote').hidden = n === 0;
    if (!n) return;
    const total = Array.from(tela.selecao).reduce((s, id) => s + ((despesa(id) || {}).valor || 0), 0);
    $('#lote-resumo').textContent = `${plural(n, 'selecionada', 'selecionadas')} · ${F.moeda(total)}`;
  }

  // ---------------- foco e seleção ----------------

  function focar(id, rolar = true) {
    tela.foco = id;
    doc.querySelectorAll('.fila-item.foco').forEach((li) => li.classList.remove('foco'));
    const li = doc.querySelector(`.fila-item[data-id="${id}"]`);
    if (!li) return;
    li.classList.add('foco');
    li.focus({ preventScroll: true });
    if (rolar) li.scrollIntoView({ block: 'nearest' });
  }

  function mover(passo) {
    const lista = tela.dados ? tela.dados.despesas : [];
    if (!lista.length) return;
    const i = lista.findIndex((d) => d.id === tela.foco);
    const prox = lista[Math.min(lista.length - 1, Math.max(0, (i < 0 ? 0 : i + passo)))];
    focar(prox.id);
  }

  function alternar(id) {
    const d = despesa(id);
    if (!d || !d.pode.aprovar) return;
    if (tela.selecao.has(d.id)) tela.selecao.delete(d.id); else tela.selecao.add(d.id);
    const li = doc.querySelector(`.fila-item[data-id="${d.id}"]`);
    if (li) {
      li.classList.toggle('selecionado', tela.selecao.has(d.id));
      const cb = li.querySelector('input[type=checkbox]');
      if (cb) cb.checked = tela.selecao.has(d.id);
    }
    renderLote();
  }

  // ---------------- aprovar em lote ----------------

  async function aprovarLote() {
    const escolhidas = Array.from(tela.selecao).map(despesa).filter(Boolean);
    if (!escolhidas.length) return;
    const comAlerta = escolhidas.filter((d) => d.alertas.length);
    const total = escolhidas.reduce((s, d) => s + (d.valor || 0), 0);
    const nomes = (lista) => `<ul class="lote-lista">${lista.map((d) => `<li>${esc(d.descricao)} <span class="num">${esc(d.valor != null ? F.moeda(d.valor) : 'sem valor')}</span></li>`).join('')}</ul>`;
    const ok = await confirmar({
      titulo: comAlerta.length ? 'Confira antes de aprovar' : `Aprovar ${plural(escolhidas.length, 'despesa', 'despesas')}?`,
      texto: `${plural(escolhidas.length, 'despesa', 'despesas')} · ${F.moeda(total)}. Depois de aprovadas, elas podem ser pagas.`,
      lista: comAlerta.length
        ? `<p><strong>${esc(plural(comAlerta.length, 'tem alerta', 'têm alerta'))}:</strong></p>${nomes(comAlerta)}`
        : (escolhidas.length <= 8 ? nomes(escolhidas) : ''),
      ok: comAlerta.length ? 'Aprovar mesmo assim' : 'Aprovar'
    });
    if (!ok) return;
    try {
      const r = await api.enviar('aprovacoes/lote', { despesas: escolhidas.map((d) => d.id) });
      tela.selecao.clear();
      if (r.aprovadas) toast(`${plural(r.aprovadas, 'despesa aprovada', 'despesas aprovadas')}`);
      if (r.puladas.length) {
        toast(`${plural(r.puladas.length, 'ficou de fora', 'ficaram de fora')}: ${r.puladas.map((p) => `${p.descricao} (${p.motivo})`).join('; ')}`, true);
      }
      await carregar();
    } catch (e) {
      toast(e.message || 'Não foi possível aprovar. Tente de novo.', true);
    }
  }

  // ---------------- ações ----------------

  const acoes = root.CPO.acoesDespesa.iniciar({
    T,
    api,
    base: app.dataset.api,
    despesa,
    cadastros: () => null,
    recarregar: async () => {
      // depois de decidir, o foco vai para a próxima da fila
      const lista = tela.dados.despesas;
      const i = lista.findIndex((d) => d.id === tela.foco);
      await carregar();
      const nova = tela.dados.despesas;
      if (nova.length && !despesa(tela.foco)) focar(nova[Math.min(i, nova.length - 1)].id);
      else if (tela.foco) focar(tela.foco);
    },
    urlDetalhe,
    urlOutra: urlDetalhe
  });

  doc.addEventListener('click', (e) => {
    if (e.target.closest('[data-fechar]') || e.target.tagName === 'DIALOG') return; // tela.js fecha
    const btn = e.target.closest('[data-acao]');
    const li = e.target.closest('.fila-item[data-id]');
    if (li && (!btn || btn.dataset.acao !== 'marcar')) focar(Number(li.dataset.id), false);
    if (!btn) return;
    switch (btn.dataset.acao) {
      case 'marcar': alternar(btn.dataset.id); break;
      case 'selecionar-sem-alerta':
        decidiveis().filter((d) => d.risco === 'ok').forEach((d) => tela.selecao.add(d.id));
        render();
        break;
      case 'limpar-selecao': tela.selecao.clear(); render(); break;
      case 'aprovar-lote': aprovarLote(); break;
      case 'atalhos': $('#dlg-atalhos').showModal(); break;
      default:
        if (btn.dataset.id) focar(Number(btn.dataset.id), false);
        acoes.tratar(btn.dataset.acao, btn);
        break;
    }
  });

  doc.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || doc.querySelector('dialog[open]')) return;
    const alvo = e.target;
    if (alvo.closest && alvo.closest('input:not([type=checkbox]), textarea, select, [contenteditable]')) return;
    const d = despesa(tela.foco);
    const tecla = e.key.length === 1 ? e.key.toLowerCase() : e.key;
    const usar = () => e.preventDefault();
    switch (tecla) {
      case 'j': case 'ArrowDown': usar(); mover(1); break;
      case 'k': case 'ArrowUp': usar(); mover(-1); break;
      case 'a': if (d && d.pode.aprovar) { usar(); acoes.tratar('aprovar', { dataset: { id: d.id } }); } break;
      case 'r': if (d && d.pode.aprovar) { usar(); acoes.tratar('recusar', { dataset: { id: d.id } }); } break;
      case 'x': if (d) { usar(); alternar(d.id); } break;
      case 'o': if (d) { usar(); root.location.href = urlDetalhe(d.id); } break;
      case 'Enter': if (d && alvo.classList && alvo.classList.contains('fila-item')) { usar(); root.location.href = urlDetalhe(d.id); } break;
      case '?': usar(); $('#dlg-atalhos').showModal(); break;
      case 'Escape': if (tela.selecao.size) { tela.selecao.clear(); render(); } break;
      default: break;
    }
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.dados && !doc.querySelector('dialog[open]') && !acoes.ocupado()) carregar().catch(() => {});
  });

  carregar().catch((e) => {
    $('#fila').innerHTML = `<li class="vazio-geral"><strong>Não foi possível carregar.</strong><span>${esc(e.message || '')}</span></li>`;
  });
})(window);
