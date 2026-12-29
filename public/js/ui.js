/**
 * CPO Flow — pedaços de HTML da tela do mês. Cada função recebe dados e
 * devolve uma string; despesas.js insere no DOM. Todo texto passa por esc().
 */
(function (root) {
  'use strict';

  const F = root.CPO.fmt;

  const esc = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');

  const ICONES = {
    seta: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10l5 5 5-5"/></svg>',
    mais: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    editar: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/></svg>',
    ver: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/></svg>',
    cancelar: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M9 9l6 6M15 9l-6 6"/></svg>',
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    aprovar: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 11v9H4v-9h3zM7 11l4-7c1.5 0 2.5 1 2.2 2.6L12.7 10H19a2 2 0 0 1 2 2.3l-1.2 6A2 2 0 0 1 17.8 20H7"/></svg>',
    integracao: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v10M8 10l4 4 4-4"/><path d="M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3"/></svg>',
    recusar: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 13V4h3v9h-3zM17 13l-4 7c-1.5 0-2.5-1-2.2-2.6l.5-3.4H5a2 2 0 0 1-2-2.3l1.2-6A2 2 0 0 1 6.2 4H17"/></svg>'
  };

  const moeda = (c) => (c == null ? '—' : F.moeda(c));
  const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;

  // ---------------- Resumo ----------------

  function resumo(r) {
    const atrasoTxt = r.qtdAtrasadas
      ? `<small class="alerta">${esc(F.moeda(r.atrasado))} em atraso (${r.qtdAtrasadas})</small>`
      : '<small>Nada em atraso</small>';
    const recusadasTxt = r.qtdRecusadas
      ? `<small class="alerta">${esc(plural(r.qtdRecusadas, 'recusada', 'recusadas'))}</small>`
      : '<small>Nenhuma recusada</small>';
    return `
      <article class="saldo">
        <div class="saldo-topo">
          <div>
            <p class="rotulo">Total do mês</p>
            <p class="saldo-valor">${esc(F.moeda(r.total))}</p>
            <p class="formula">Pago (com juros ou desconto) + o que falta pagar</p>
          </div>
          <div class="saldo-real">
            <p class="rotulo">Falta pagar</p>
            <span class="num${r.qtdAtrasadas ? ' neg' : ''}">${esc(F.moeda(r.pendente))}</span>
            <p class="formula">${esc(plural(r.qtd - r.qtdPagas, 'conta em aberto', 'contas em aberto'))}</p>
          </div>
        </div>
        <div>
          <div class="barra" role="progressbar" aria-label="Contas quitadas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${r.quitado}"><span style="width:${r.quitado}%"></span></div>
          <p class="barra-legenda"><span>${r.quitado}% das contas quitadas</span><span>${r.qtdPagas} de ${r.qtd} contas</span></p>
        </div>
      </article>
      <article class="kpi">
        <p class="rotulo">Pago</p>
        <span class="num">${esc(F.moeda(r.pago))}</span>
        <small>${esc(plural(r.qtdPagas, 'conta paga', 'contas pagas'))}</small>
      </article>
      <article class="kpi">
        <p class="rotulo">Pendente</p>
        <span class="num">${esc(F.moeda(r.pendente))}</span>
        ${atrasoTxt}
      </article>
      <article class="kpi">
        <p class="rotulo">Em aprovação</p>
        <span class="num">${r.qtdAprovacao}</span>
        ${recusadasTxt}
      </article>
      <article class="kpi">
        <p class="rotulo">Sem valor</p>
        <span class="num">${r.qtdSemValor}</span>
        <small>${r.qtdSemValor ? 'Aguardando o valor da conta' : 'Todas com valor'}</small>
      </article>`;
  }

  // ---------------- Alertas (o que conferir antes de aprovar ou pagar) ----------------

  const NIVEL_ALERTA = { alto: 'Conferir', atencao: 'Atenção' };

  /** Lista dos alertas; o nível vai escrito, não só na cor. linkOutra(id) dá o endereço da outra despesa. */
  function alertas(lista, linkOutra) {
    if (!lista || !lista.length) return '';
    return `<ul class="alertas">${lista.map((a) => `
      <li class="alerta-${esc(a.nivel)}"><strong>${esc(NIVEL_ALERTA[a.nivel] || 'Atenção')}:</strong> ${esc(a.texto)}${a.outraDespesaId && linkOutra
        ? ` <a href="${esc(linkOutra(a.outraDespesaId))}">${a.tipo === 'aumento' ? 'Ver a anterior' : 'Ver a outra'}</a>` : ''}</li>`).join('')}</ul>`;
  }

  /** Selo na linha: "Conferir" (alto) ou "Atenção", com os textos no título. */
  function seloAlerta(d) {
    if (!d.alertas || !d.alertas.length) return '';
    const textos = d.alertas.map((a) => a.texto).join(' ');
    return `<span class="selo selo-alerta-${esc(d.risco)}" title="${esc(textos)}">${esc(NIVEL_ALERTA[d.risco] || 'Atenção')}</span>`;
  }

  // ---------------- Linha de uma conta ----------------

  /**
   * ctx: { selecao: { ativo, ids:Set }, podeLancar }
   */
  function botaoMarcar(d, ctx) {
    const nome = esc(d.descricao);
    if (ctx.selecao.ativo) {
      const movivel = d.pode.editar && d.situacao !== 'paga';
      const marcado = ctx.selecao.ids.has(d.id);
      return `<button type="button" class="marcar caixa" data-acao="selecionar" data-id="${d.id}" aria-pressed="${marcado}"
          ${movivel ? '' : 'disabled title="Esta conta não muda de mês"'} aria-label="Selecionar ${nome}"><span>${ICONES.check}</span></button>`;
    }
    if (d.situacao === 'paga') {
      const quando = d.pagoEm ? `Paga em ${F.data(d.pagoEm)}` : 'Paga';
      return d.pode.estornar
        ? `<button type="button" class="marcar" data-acao="estornar" data-id="${d.id}" aria-pressed="true" title="${esc(quando)}. Clique para estornar." aria-label="Estornar pagamento de ${nome}"><span>${ICONES.check}</span></button>`
        : `<button type="button" class="marcar" aria-pressed="true" disabled title="${esc(quando)}" aria-label="${esc(quando)}"><span>${ICONES.check}</span></button>`;
    }
    if (d.pode.pagar) {
      return `<button type="button" class="marcar" data-acao="pagar" data-id="${d.id}" aria-pressed="false" title="Registrar pagamento" aria-label="Registrar pagamento de ${nome}"><span>${ICONES.check}</span></button>`;
    }
    return `<button type="button" class="marcar" aria-pressed="false" disabled title="${esc(d.motivoSemPagar)}" aria-label="${esc(d.motivoSemPagar)}"><span>${ICONES.check}</span></button>`;
  }

  /**
   * Uma conta. ctx: { selecao, urlDetalhe, nomeAbreDetalhe?, comCategoria? } — na lista de despesas
   * o nome leva ao detalhe e a coluna "Tipo" mostra a categoria.
   */
  function linha(d, ctx) {
    const tipo = ctx.comCategoria ? (d.categoria || '—') : d.tipo;
    const detalhe = [d.fornecedor, d.numeroDocumento ? `Doc. ${d.numeroDocumento}` : null].filter(Boolean).join(' · ');
    const selecionada = ctx.selecao.ativo && ctx.selecao.ids.has(d.id);
    const acoes = [];
    if (d.pode.aprovar) {
      acoes.push(`<button type="button" class="acao aprovar" data-acao="aprovar" data-id="${d.id}" title="Aprovar" aria-label="Aprovar ${esc(d.descricao)}">${ICONES.aprovar}</button>`);
      acoes.push(`<button type="button" class="acao recusar" data-acao="recusar" data-id="${d.id}" title="Recusar" aria-label="Recusar ${esc(d.descricao)}">${ICONES.recusar}</button>`);
    }
    if (d.integracao) {
      const titulo = d.pode.importarValor ? `Importar valor (${d.integracao})` : `Valor vem de ${d.integracao}`;
      acoes.push(`<button type="button" class="acao${d.pode.importarValor ? ' destaque' : ''}" data-acao="valor-integracao" data-id="${d.id}" title="${esc(titulo)}" aria-label="${esc(titulo)}: ${esc(d.descricao)}">${ICONES.integracao}</button>`);
    }
    acoes.push(d.pode.editar
      ? `<button type="button" class="acao" data-acao="editar" data-id="${d.id}" title="Editar" aria-label="Editar ${esc(d.descricao)}">${ICONES.editar}</button>`
      : `<a class="acao" href="${esc(ctx.urlDetalhe(d.id))}" title="Ver detalhes" aria-label="Ver ${esc(d.descricao)}">${ICONES.ver}</a>`);
    if (d.pode.cancelar) {
      acoes.push(`<button type="button" class="acao cancelar" data-acao="cancelar" data-id="${d.id}" title="Cancelar despesa" aria-label="Cancelar ${esc(d.descricao)}">${ICONES.cancelar}</button>`);
    }
    const nome = d.pode.editar && !ctx.nomeAbreDetalhe
      ? `<button type="button" data-acao="editar" data-id="${d.id}">${esc(d.descricao)}</button>`
      : `<a href="${esc(ctx.urlDetalhe(d.id))}">${esc(d.descricao)}</a>`;
    const valorPagoDif = d.situacao === 'paga' && d.valor != null && d.valorExibido !== d.valor;
    return `
      <li class="conta ${esc(d.situacao)}${d.situacao === 'paga' ? ' pago' : ''}${selecionada ? ' selecionado' : ''}" data-id="${d.id}">
        ${botaoMarcar(d, ctx)}
        <span class="conta-nome" title="${esc(d.observacoes || d.descricao)}">${nome}${detalhe ? `<small>${esc(detalhe)}</small>` : ''}</span>
        <span class="conta-venc">${esc(F.data(d.vencimento))}</span>
        <span class="conta-tipo" title="${esc(tipo)}">${esc(tipo)}</span>
        <span class="conta-meta">
          <span class="m-venc">Vence ${esc(F.diaMes(d.vencimento))}</span>
          <span class="selo selo-${esc(d.situacao)}" title="${esc(d.motivoRecusa ? `Motivo: ${d.motivoRecusa}` : '')}">${esc(d.situacaoRotulo)}</span>
          ${seloAlerta(d)}
          <span class="m-tipo">${esc(tipo)}</span>
        </span>
        <span class="conta-valor num">${esc(moeda(d.valorExibido))}${valorPagoDif ? `<small>valor ${esc(F.moeda(d.valor))}</small>` : ''}</span>
        <span class="conta-acoes">${acoes.join('')}</span>
      </li>`;
  }

  const cabContas = (tipo) => `<div class="contas-cab" aria-hidden="true"><span></span><span>Conta</span><span>Vencimento</span><span>${tipo || 'Tipo'}</span><span>Status</span><span>Valor</span><span></span></div>`;
  const CAB_CONTAS = cabContas();

  // ---------------- Card de categoria (com os de dentro) ----------------

  /**
   * ctx: { selecao, podeLancar, fechados:Set, filtro, urlDetalhe }
   */
  function card(c, nivel, ctx) {
    const chave = `cat-${c.id}`;
    const aberto = ctx.filtro !== 'todas' || !ctx.fechados.has(chave);
    const qtd = c.despesas.length;
    const numeros = `
      <span>Pago <b>${esc(F.moeda(c.pago))}</b></span>
      <span>Pendente <b>${esc(F.moeda(c.pendente))}</b></span>
      ${c.atrasado ? `<span class="atrasado">Atrasado <b>${esc(F.moeda(c.atrasado))}</b></span>` : ''}`;
    const ordenadas = c.diretas.slice().sort((a, b) => a.vencimento.localeCompare(b.vencimento) || a.descricao.localeCompare(b.descricao, 'pt-BR'));
    const lista = ordenadas.length ? `${CAB_CONTAS}<ul class="contas">${ordenadas.map((d) => linha(d, ctx)).join('')}</ul>` : '';
    const filhos = c.filhos.length ? `<div class="cat-filhos">${c.filhos.map((f) => card(f, nivel + 1, ctx)).join('')}</div>` : '';
    const rotuloTotal = nivel === 0 ? 'Total da categoria' : `Total de ${c.nome}`;
    const botaoConta = ctx.podeLancar && c.id
      ? `<button type="button" class="btn btn-texto" data-acao="nova" data-categoria="${c.id}">${ICONES.mais} Conta</button>`
      : '';
    return `
      <article class="cat" style="--cor:${esc(c.cor)}">
        <h3 class="cat-h"><button type="button" class="cat-cab" data-acao="alternar" data-alvo="${chave}" aria-expanded="${aberto}" aria-controls="corpo-${chave}">
          <span class="cat-nome"><span>${esc(c.nome)}</span><span class="cat-qtd">${esc(plural(qtd, 'conta', 'contas'))}</span></span>
          <span class="num cat-total">${esc(F.moeda(c.total))}</span>
          <span class="seta">${ICONES.seta}</span>
          <span class="cat-sub">
            <span class="barra"><span style="width:${c.percentualPago}%"></span></span>
            <span class="cat-numeros">${numeros}</span>
          </span>
        </button></h3>
        <div class="cat-corpo" id="corpo-${chave}" ${aberto ? '' : 'hidden'}>
          ${lista}
          ${filhos}
          <div class="cat-rodape">
            <p class="cat-total-linha"><span>${esc(rotuloTotal)}</span><b>${esc(F.moeda(c.total))}</b></p>
            ${botaoConta}
          </div>
        </div>
      </article>`;
  }

  function semContas(podeLancar) {
    return `
      <div class="vazio-geral">
        <strong>Nenhuma conta vence neste mês</strong>
        <p>As despesas lançadas e as geradas pelas recorrências aparecem aqui, agrupadas por categoria.</p>
        ${podeLancar ? `<button type="button" class="btn btn-pri" data-acao="nova">${ICONES.mais} Lançar despesa</button>` : ''}
      </div>`;
  }

  function semResultado(filtro) {
    const nomes = { pendentes: 'pendente', atrasadas: 'atrasada', pagas: 'paga', aprovacao: 'em aprovação ou recusada' };
    return `<div class="vazio-geral"><strong>Nada por aqui</strong><p>Nenhuma conta ${esc(nomes[filtro] || '')} neste mês.</p></div>`;
  }

  // ---------------- Seletor de mês ----------------

  function gradeMeses(ano, mesAtual, mesHoje, acao) {
    const mover = acao === 'mover-para';
    return F.MESES_CURTOS.map((nome, i) => {
      const mes = `${ano}-${String(i + 1).padStart(2, '0')}`;
      return `<button type="button" data-acao="${acao}" data-mes="${mes}" aria-current="${mes === mesAtual}" class="${mes === mesHoje ? 'hoje' : ''}"${mover && mes === mesAtual ? ' disabled' : ''} aria-label="${F.MESES[i]} de ${ano}">${nome}</button>`;
    }).join('');
  }

  function opcoes(lista, selecionado, vazio) {
    const itens = lista.map((o) => `<option value="${esc(o.id)}"${String(o.id) === String(selecionado) ? ' selected' : ''}>${esc(o.nome)}</option>`).join('');
    return (vazio != null ? `<option value="">${esc(vazio)}</option>` : '') + itens;
  }

  root.CPO.ui = { esc, ICONES, alertas, seloAlerta, resumo, card, linha, cabContas, semContas, semResultado, gradeMeses, opcoes };
})(window);
