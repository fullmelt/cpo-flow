/**
 * CPO Flow — detalhe de uma despesa (/despesas/{id}): dados, aprovação,
 * anexos e pagamentos, com as ações que o perfil permite (CPO.acoesDespesa).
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
  const ID = app.dataset.id;
  const urlDetalhe = (id) => app.dataset.detalhe.replace('__ID__', encodeURIComponent(id));

  const tela = { d: null, cadastros: null };

  // Volta para a lista do jeito que estava (abas e filtros), se veio de lá.
  try {
    const anterior = doc.referrer ? new URL(doc.referrer) : null;
    const lista = new URL(app.dataset.lista, root.location.href);
    if (anterior && anterior.origin === lista.origin && anterior.pathname === lista.pathname) $('#voltar').href = anterior.href;
  } catch (e) { /* fica o link padrão */ }

  async function carregar() {
    const r = await api.get(`despesas/${ID}`);
    tela.d = r.despesa;
    render();
  }

  async function carregarCadastros() {
    tela.cadastros = await api.get('cadastros');
    $$('[data-acao="cadastro-rapido"]').forEach((b) => { b.hidden = !tela.cadastros.pode.cadastrar; });
  }

  const campo = (rotulo, valor) => `<div><dt>${UI.esc(rotulo)}</dt><dd>${valor}</dd></div>`;
  const texto = (v, vazio) => (v ? UI.esc(v) : `<span class="suave">${UI.esc(vazio || '—')}</span>`);

  function botoes(d) {
    const b = [];
    const botao = (acao, rotulo, classe) => `<button type="button" class="btn ${classe || 'btn-sec'}" data-acao="${acao}" data-id="${d.id}">${rotulo}</button>`;
    if (d.pode.aprovar) { b.push(botao('aprovar', 'Aprovar', 'btn-pri')); b.push(botao('recusar', 'Recusar')); }
    if (d.pode.pagar) b.push(botao('pagar', 'Registrar pagamento', d.pode.aprovar ? 'btn-sec' : 'btn-pri'));
    if (d.integracao) b.push(botao('valor-integracao', d.pode.importarValor ? 'Importar valor' : 'Valor da integração'));
    if (d.pode.editar) b.push(botao('editar', 'Editar'));
    if (d.pode.estornar) b.push(botao('estornar', 'Estornar pagamento', 'btn-perigo-txt'));
    if (d.pode.cancelar) b.push(botao('cancelar', 'Cancelar despesa', 'btn-perigo-txt'));
    return b.join('');
  }

  function render() {
    const d = tela.d;
    doc.title = `${d.descricao} · CPO Flow`;
    const anexos = d.anexos.length
      ? `<ul class="lista-anexos">${d.anexos.map((a) => `<li><a href="${UI.esc(`${app.dataset.api}despesas/${d.id}/anexos/${a.indice}`)}" target="_blank" rel="noopener">${UI.esc(a.nome)}</a></li>`).join('')}</ul>`
      : '<span class="suave">Nenhum anexo</span>';
    const recorrencia = d.recorrencia
      ? (d.recorrencia.url ? `<a href="${UI.esc(d.recorrencia.url)}">${UI.esc(d.recorrencia.descricao)}</a>` : UI.esc(d.recorrencia.descricao))
      : '<span class="suave">Lançada avulsa</span>';
    const valorPagoDif = d.situacao === 'paga' && d.valor != null && d.valorExibido !== d.valor;

    $('#detalhe').innerHTML = `
      <section class="cartao detalhe-cab" aria-labelledby="det-t">
        <div class="detalhe-titulo">
          <h2 id="det-t">${UI.esc(d.descricao)}</h2>
          <span class="selo selo-${UI.esc(d.situacao)}">${UI.esc(d.situacaoRotulo)}</span>
        </div>
        <p class="detalhe-valor num">${d.valorExibido != null ? UI.esc(F.moeda(d.valorExibido)) : 'Sem valor'}${valorPagoDif ? `<small>valor da conta ${UI.esc(F.moeda(d.valor))}</small>` : ''}</p>
        <p class="cartao-sub">Vence ${UI.esc(F.data(d.vencimento))}${d.pagoEm ? ` · paga em ${UI.esc(F.data(d.pagoEm))}` : ''}${d.fornecedor ? ` · ${UI.esc(d.fornecedor)}` : ''}</p>
        ${d.motivoRecusa ? `<div class="nota-recusa"><b>Recusada</b>${UI.esc(d.motivoRecusa)}</div>` : ''}
        ${d.motivoCancelamento ? `<div class="nota-recusa"><b>Cancelada</b>${UI.esc(d.motivoCancelamento)}</div>` : ''}
        ${d.alertas && d.alertas.length ? `<div class="detalhe-alertas" role="note"><h3>Antes de aprovar ou pagar, confira</h3>${UI.alertas(d.alertas, urlDetalhe)}</div>` : ''}
        <div class="detalhe-acoes">${botoes(d)}</div>
      </section>

      <section class="cartao" aria-labelledby="det-dados-t">
        <h2 id="det-dados-t">Dados</h2>
        <dl class="ficha">
          ${campo('Fornecedor', texto(d.fornecedor))}
          ${campo('Categoria', texto(d.categoria))}
          ${campo('Centro de custo', texto(d.centroCusto))}
          ${campo('Valor', d.valor != null ? `<span class="num">${UI.esc(F.moeda(d.valor))}</span>` : '<span class="suave">Aguardando valor</span>')}
          ${campo('Vencimento', `<span class="num">${UI.esc(F.data(d.vencimento))}</span>`)}
          ${campo('Competência', d.competencia ? UI.esc(F.nomeCompetencia(d.competencia)) : '<span class="suave">—</span>')}
          ${campo('Recorrência', recorrencia)}
          ${campo('Nº do documento', texto(d.numeroDocumento))}
          ${campo('Lançada por', `${texto(d.criadaPor)}${d.criadaEm ? `<small>em ${UI.esc(d.criadaEm)}</small>` : ''}`)}
          ${campo('Observações', d.observacoes ? `<span class="pre">${UI.esc(d.observacoes)}</span>` : '<span class="suave">—</span>')}
          ${campo('Anexos', anexos)}
        </dl>
      </section>

      ${d.aprovacaoDetalhe ? renderAprovacao(d.aprovacaoDetalhe) : ''}

      <section class="cartao" aria-labelledby="det-pag-t">
        <h2 id="det-pag-t">Pagamentos</h2>
        ${d.pagamentos.length
          ? `<ul class="itens pagamentos">${d.pagamentos.map(linhaPagamento).join('')}</ul>`
          : '<p class="suave">Nenhum pagamento registrado.</p>'}
      </section>`;
  }

  function renderAprovacao(a) {
    const pendente = a.chave === 'pendente';
    return `
      <section class="cartao" aria-labelledby="det-apr-t">
        <h2 id="det-apr-t">Aprovação</h2>
        <dl class="ficha">
          ${campo('Situação', `<span class="selo selo-${a.chave === 'aprovada' ? 'paga' : a.chave === 'recusada' ? 'recusada' : 'aprovacao'}">${UI.esc(a.rotulo)}</span>`)}
          ${pendente
            ? campo('Aguardando', 'Só pode ser paga depois de aprovada. Quem lançou a despesa não pode aprová-la.')
            : campo(a.chave === 'recusada' ? 'Recusada por' : 'Aprovada por', `${texto(a.por)}${a.em ? `<small>em ${UI.esc(a.em)}</small>` : ''}`)}
          ${a.motivoRecusa ? campo('Motivo da recusa', UI.esc(a.motivoRecusa)) : ''}
        </dl>
      </section>`;
  }

  function linhaPagamento(p) {
    const partes = [p.conta ? `Pago com ${p.conta}` : null, p.registradoPor ? `registrado por ${p.registradoPor}` : null].filter(Boolean).join(', ');
    return `
      <li class="item${p.estorno ? ' estornado' : ''}">
        <div class="item-corpo">
          <span class="item-nome"><span>${UI.esc(F.data(p.pagoEm))}</span>
            <span class="selo selo-texto ${p.estorno ? 'selo-recusada' : 'selo-paga'}">${p.estorno ? 'Estornado' : 'Valendo'}</span></span>
          ${partes ? `<small>${UI.esc(partes)}</small>` : ''}
          ${p.comprovante ? `<small>Comprovante: <a href="${UI.esc(p.comprovante.url)}" target="_blank" rel="noopener">${UI.esc(p.comprovante.nome)}</a></small>` : ''}
          ${p.observacoes ? `<small>${UI.esc(p.observacoes)}</small>` : ''}
          ${p.estorno ? `<small class="texto-neg">Estornado em ${UI.esc(p.estorno.em)}${p.estorno.por ? ` por ${UI.esc(p.estorno.por)}` : ''}: ${UI.esc(p.estorno.motivo || '')}</small>` : ''}
        </div>
        <span class="item-valor num">${UI.esc(F.moeda(p.valor))}</span>
      </li>`;
  }

  const acoes = root.CPO.acoesDespesa.iniciar({
    T,
    api,
    base: app.dataset.api,
    despesa: (id) => (tela.d && String(tela.d.id) === String(id) ? tela.d : null),
    cadastros: () => tela.cadastros,
    recarregar: carregar,
    urlOutra: urlDetalhe,
    nomeCategoria: (d) => d.categoria
  });

  doc.addEventListener('click', (e) => {
    if (e.target.closest('[data-fechar]') || e.target.tagName === 'DIALOG') return; // tela.js fecha
    const btn = e.target.closest('[data-acao]');
    if (btn) acoes.tratar(btn.dataset.acao, btn);
  });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.d && !doc.querySelector('dialog[open]') && !acoes.ocupado()) carregar().catch(() => {});
  });

  Promise.all([carregarCadastros(), carregar()]).catch((e) => {
    $('#detalhe').innerHTML = `<p class="carregando">${UI.esc(e.message || 'Não foi possível carregar.')}</p>`;
    toast(e.message || 'Não foi possível carregar.', true);
  });
})(window);
