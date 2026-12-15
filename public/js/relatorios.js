/**
 * CPO Flow — relatórios (resources/views/telas/relatorios). Busca a tabela mês a
 * mês em /dados/relatorios (App\Relatorios\Relatorio) e mostra; os botões baixam a
 * mesma tabela em Excel ou CSV (/relatorios/exportar). Os filtros ficam no endereço.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;
  const esc = UI.esc;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, toast } = T;

  const CHAVES = ['base', 'agrupar', 'de', 'ate'];
  const area = $('#relatorio');
  let filtros = {};

  function lerUrl() {
    const q = new URLSearchParams(root.location.search);
    filtros = {};
    CHAVES.forEach((k) => { if (q.get(k)) filtros[k] = q.get(k); });
  }

  function gravarUrl() {
    const url = new URL(root.location.href);
    CHAVES.forEach((k) => url.searchParams.delete(k));
    CHAVES.forEach((k) => { if (filtros[k]) url.searchParams.set(k, filtros[k]); });
    root.history.replaceState(null, '', url);
  }

  async function carregar() {
    area.setAttribute('aria-busy', 'true');
    area.classList.add('recarregando');
    try {
      const d = await api.get(`relatorios?${new URLSearchParams(filtros)}`);
      filtros = { ...d.filtros };
      gravarUrl();
      render(d);
    } catch (e) {
      toast(e.message || 'Não foi possível carregar o relatório.', 'erro');
    } finally {
      area.classList.remove('recarregando');
      area.setAttribute('aria-busy', 'false');
    }
  }

  // ---- render ---------------------------------------------------------------

  function render(d) {
    const o = d.opcoes;
    $('#rl-base').innerHTML = UI.opcoes(o.bases, d.filtros.base);
    $('#rl-agrupar').innerHTML = UI.opcoes(o.agrupamentos, d.filtros.agrupar);
    const meses = o.meses.map((m) => ({ id: m.valor, nome: m.rotulo }));
    $('#rl-de').innerHTML = UI.opcoes(meses, d.filtros.de);
    $('#rl-ate').innerHTML = UI.opcoes(meses, d.filtros.ate);
    // Conta de pagamento só existe no que foi pago.
    $('#rl-base').disabled = d.filtros.agrupar === 'conta';
    $('#rl-base').title = d.filtros.agrupar === 'conta' ? 'Por conta de pagamento, o relatório soma o que foi pago.' : '';

    const pago = d.filtros.base === 'pagamento';
    const qtdMeses = d.meses.length;
    $('#indicadores').innerHTML = [
      indicador(pago ? 'Pago no período' : 'Gasto no período', F.moeda(d.total),
        `${qtdMeses === 1 ? '1 mês' : `${qtdMeses} meses`}, ${d.meses[0].rotulo} a ${d.meses[qtdMeses - 1].rotulo}`),
      indicador('Média por mês', F.moeda(d.media), pago ? 'Pagamentos sem os estornados' : 'Despesas não canceladas, pela competência'),
      d.semValor > 0
        ? indicador('Ainda sem valor', String(d.semValor), d.semValor === 1 ? 'despesa do período aguarda valor e não soma' : 'despesas do período aguardam valor e não somam', true)
        : '',
    ].join('');

    $('#rl-titulo').textContent = d.titulo;
    $('#rl-sub').textContent = `Valores em reais, do maior total para o menor. Até ${o.maximoDeMeses} meses por vez.`;
    $('#rl-xlsx').href = d.exportar.xlsx;
    $('#rl-csv').href = d.exportar.csv;
    $('#rl-exportar').hidden = false;

    renderTabela(d);
  }

  function indicador(rotulo, valor, texto, alerta) {
    return `<li class="indicador${alerta ? ' ind-alerta' : ''}">
      <span class="ind-rotulo">${esc(rotulo)}</span>
      <strong class="ind-valor">${esc(valor)}</strong>
      <span class="ind-texto">${esc(texto)}</span></li>`;
  }

  const valor = (centavos) => (centavos ? esc(F.numero(centavos)) : '<span class="zero" aria-label="zero">–</span>');

  function renderTabela(d) {
    const caixa = $('#rl-tabela');
    if (!d.linhas.length) {
      caixa.innerHTML = '<p class="vazio">Nada neste período. Tente outro período ou o outro jeito de somar.</p>';
      return;
    }
    const rotuloGrupo = d.opcoes.agrupamentos.find((a) => a.id === d.filtros.agrupar)?.nome || '';
    caixa.innerHTML = `
      <table class="tabela tabela-cruzada">
        <thead><tr>
          <th scope="col">${esc(rotuloGrupo)}</th>
          ${d.meses.map((m) => `<th scope="col" class="num">${esc(m.rotulo)}</th>`).join('')}
          <th scope="col" class="num col-total">Total</th>
        </tr></thead>
        <tbody>
          ${d.linhas.map((l) => `<tr>
            <th scope="row">${esc(l.nome)}</th>
            ${l.valores.map((v) => `<td class="num">${valor(v)}</td>`).join('')}
            <td class="num col-total">${valor(l.total)}</td>
          </tr>`).join('')}
        </tbody>
        <tfoot><tr>
          <th scope="row">Total</th>
          ${d.totais.map((v) => `<td class="num">${valor(v)}</td>`).join('')}
          <td class="num col-total">${valor(d.total)}</td>
        </tr></tfoot>
      </table>`;
  }

  // ---- filtros --------------------------------------------------------------

  $('#filtros').addEventListener('change', (e) => {
    filtros[e.target.name] = e.target.value;
    carregar();
  });
  $('#filtros').addEventListener('submit', (e) => e.preventDefault());

  lerUrl();
  carregar();
})(window);
