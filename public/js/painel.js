/**
 * CPO Flow — painel (resources/views/telas/painel). Busca os números em
 * /dados/painel (App\Painel\Resumo) para o mês de competência e o centro de
 * custo escolhidos e desenha indicadores, gráficos e próximos vencimentos.
 * Trocar o filtro mantém o que está na tela, apagado, até chegar o novo recorte.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;
  const G = root.CPO.graficos;
  const esc = UI.esc;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, toast } = T;

  const painel = $('#painel');
  const filtros = { mes: null, centroCustoId: null };

  const despesas = (n) => (n === 1 ? '1 despesa' : `${n} despesas`);

  function lerUrl() {
    const q = new URLSearchParams(root.location.search);
    filtros.mes = q.get('mes');
    filtros.centroCustoId = q.get('centro');
  }

  function gravarUrl() {
    const url = new URL(root.location.href);
    ['mes', 'centro'].forEach((k) => url.searchParams.delete(k));
    if (filtros.mes) url.searchParams.set('mes', filtros.mes);
    if (filtros.centroCustoId) url.searchParams.set('centro', filtros.centroCustoId);
    root.history.replaceState(null, '', url);
  }

  async function carregar() {
    painel.setAttribute('aria-busy', 'true');
    painel.classList.add('recarregando');
    const q = new URLSearchParams();
    if (filtros.mes) q.set('mes', filtros.mes);
    if (filtros.centroCustoId) q.set('centroCustoId', filtros.centroCustoId);
    try {
      const d = await api.get(`painel${q.toString() ? `?${q}` : ''}`);
      filtros.mes = d.mes;
      render(d);
    } catch (e) {
      toast(e.message || 'Não foi possível carregar o painel.', 'erro');
    } finally {
      painel.classList.remove('recarregando');
      painel.setAttribute('aria-busy', 'false');
    }
  }

  // ---- render ---------------------------------------------------------------

  function render(d) {
    $('#pn-mes').innerHTML = d.meses.map((m) => `<option value="${esc(m.valor)}"${m.valor === d.mes ? ' selected' : ''}>${esc(m.rotulo)}</option>`).join('');
    $('#pn-centro').innerHTML = UI.opcoes(d.centros, d.centroCustoId ?? '', 'Todos');

    renderIndicadores(d);

    const destaque = d.porMes.findIndex((m) => m.mes === d.mes);
    G.colunas($('#g-mes'), d.porMes.map((m) => ({ rotulo: m.rotulo, valor: m.total })), {
      destaque, cabecalho: 'Competência', titulo: `Gasto por competência, 12 meses até ${d.nomeDoMes}`,
    });

    $('#g-cat-t').textContent = `Por categoria em ${d.nomeDoMes}`;
    $('#g-cc-t').textContent = `Por centro de custo em ${d.nomeDoMes}`;
    G.barras($('#g-cat'), d.porCategoria.map((b) => ({ rotulo: b.nome, valor: b.total })), { cabecalho: 'Categoria', vazio: 'Nenhum gasto com valor neste mês.' });
    G.barras($('#g-cc'), d.porCentroDeCusto.map((b) => ({ rotulo: b.nome, valor: b.total })), { cabecalho: 'Centro de custo', vazio: 'Nenhum gasto com valor neste mês.' });

    renderVencimentos(d.vencimentos);
    renderDesempenho(d);
  }

  // ---- desempenho do processo ------------------------------------------------

  const porcento = (parte, total) => (total > 0 ? `${Math.round((parte / total) * 100)}%` : '—');

  function duracao(horas) {
    if (horas < 1) return 'menos de 1 hora';
    if (horas < 48) { const h = Math.round(horas); return h === 1 ? '1 hora' : `${h} horas`; }
    const dias = Math.round(horas / 24);
    return `${dias} dias`;
  }

  function renderDesempenho(d) {
    const ds = d.desempenho;
    const a = ds.aprovacao;
    const p = ds.pagamentos;
    const l = ds.lancamentos;
    const manuais = a.aprovadas - a.automaticas;
    $('#desemp-sub').textContent = `Em ${d.nomeDoMes}: aprovação pela data da decisão, pagamento pela data do pagamento, fatura pela data do lançamento e despesa pela competência.`;

    const cartoes = [
      indicador({
        rotulo: 'Tempo até aprovar', valor: a.medianaHoras == null ? '—' : duracao(a.medianaHoras),
        texto: a.medianaHoras == null ? 'Nenhuma aprovação manual no mês' : (manuais === 1 ? 'Uma despesa aprovada à mão no mês' : `Mediana de ${manuais} despesas aprovadas à mão`),
      }),
      indicador({
        rotulo: `Paradas há mais de ${a.horasParada} horas`, valor: String(a.paradas),
        texto: a.paradas > 0 ? 'Esperando aprovação agora' : 'Nenhuma despesa parada na aprovação',
        url: a.paradas > 0 ? ds.links.aprovacoes : null, alerta: a.paradas > 0,
      }),
      indicador({
        rotulo: 'Aprovadas automaticamente', valor: porcento(a.automaticas, a.aprovadas),
        texto: a.aprovadas > 0 ? `${a.automaticas} de ${a.aprovadas === 1 ? '1 aprovação' : `${a.aprovadas} aprovações`} no mês` : 'Nenhuma aprovação no mês',
      }),
      indicador({
        rotulo: 'Pagas no prazo', valor: porcento(p.noPrazo, p.pagos),
        texto: p.pagos > 0 ? `${p.noPrazo} de ${p.pagos === 1 ? '1 pagamento' : `${p.pagos} pagamentos`} até o vencimento` : 'Nenhum pagamento no mês',
      }),
      indicador({
        rotulo: 'Acréscimos por atraso', valor: F.moeda(p.acrescimos),
        texto: p.atrasados > 0 ? `${p.atrasados === 1 ? '1 pagamento' : `${p.atrasados} pagamentos`} depois do vencimento` : 'Nenhum pagamento atrasado',
      }),
    ];
    if (ds.faturas) {
      cartoes.push(indicador({
        rotulo: 'Faturas sem conferência', valor: porcento(ds.faturas.semConferencia, ds.faturas.lancadas),
        texto: ds.faturas.lancadas > 0 ? `${ds.faturas.semConferencia} de ${ds.faturas.lancadas === 1 ? '1 fatura lançada' : `${ds.faturas.lancadas} faturas lançadas`} sem ninguém conferir` : 'Nenhuma fatura lançada no mês',
      }));
    }
    cartoes.push(indicador({
      rotulo: 'Lançadas pelo sistema', valor: porcento(l.peloSistema, l.despesas),
      texto: l.despesas > 0 ? `${l.peloSistema} de ${despesas(l.despesas)} da competência, por recorrência, fatura ou integração` : 'Nenhuma despesa na competência',
    }));
    $('#desempenho').innerHTML = cartoes.join('');

    const alvo = $('#g-acr');
    if (ds.acrescimosPorMes.every((m) => m.total === 0)) {
      alvo.innerHTML = '<p class="vazio">Nenhum acréscimo por atraso nos 12 meses até o mês escolhido.</p>';
    } else {
      const destaque = ds.acrescimosPorMes.findIndex((m) => m.mes === d.mes);
      G.colunas(alvo, ds.acrescimosPorMes.map((m) => ({ rotulo: m.rotulo, valor: m.total })), {
        destaque, cabecalho: 'Mês do pagamento', titulo: `Acréscimos por atraso, 12 meses até ${d.nomeDoMes}`,
      });
    }
  }

  function indicador({ rotulo, valor, texto, url, alerta }) {
    const conteudo = `
      <span class="ind-rotulo">${esc(rotulo)}</span>
      <strong class="ind-valor">${esc(valor)}</strong>
      <span class="ind-texto">${alerta ? `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4 2.5 20h19L12 4Zm0 6v4m0 3v.5"/></svg>` : ''}${esc(texto)}</span>`;
    return `<li class="indicador${alerta ? ' ind-alerta' : ''}">${url ? `<a href="${esc(url)}">${conteudo}</a>` : conteudo}</li>`;
  }

  function renderIndicadores(d) {
    const i = d.indicadores;
    const pendencias = [`${despesas(i.aguardandoValor)} aguardando valor`];
    if (i.faturasParaConferir != null) pendencias.push(i.faturasParaConferir === 1 ? '1 fatura para conferir' : `${i.faturasParaConferir} faturas para conferir`);
    const gastoTexto = i.gasto.comparacao + (i.gasto.semValor > 0 ? ` · ${despesas(i.gasto.semValor)} sem valor ainda` : '');

    $('#indicadores').innerHTML = [
      indicador({ rotulo: 'A pagar', valor: F.moeda(i.aPagar.total), texto: `${despesas(i.aPagar.quantidade)} em aberto, vencidas ou não` }),
      indicador({
        rotulo: 'Atrasadas', valor: F.moeda(i.atrasadas.total),
        texto: i.atrasadas.quantidade > 0 ? `${despesas(i.atrasadas.quantidade)} com vencimento passado` : 'Nenhuma despesa atrasada',
        url: d.links.atrasadas, alerta: i.atrasadas.quantidade > 0,
      }),
      indicador({ rotulo: 'Vencem em 7 dias', valor: F.moeda(i.vencendo.total), texto: `${despesas(i.vencendo.quantidade)} até ${i.vencendo.ate}` }),
      indicador({ rotulo: `Gasto em ${d.nomeDoMes}`, valor: F.moeda(i.gasto.total), texto: gastoTexto }),
      indicador({ rotulo: `Pago em ${d.nomeDoMes}`, valor: F.moeda(i.pago), texto: 'Pela data do pagamento, sem estornos' }),
      indicador({
        rotulo: 'Pendências', valor: String(i.aguardandoValor + (i.faturasParaConferir || 0)), texto: pendencias.join(' · '),
        url: i.faturasParaConferir > 0 ? d.links.faturas : null,
      }),
    ].join('');
  }

  function renderVencimentos(v) {
    $('#venc-sub').textContent = `Em aberto, com vencimento nos próximos ${v.dias} dias; as atrasadas aparecem primeiro.`;
    const lista = $('#vencimentos');
    if (!v.lista.length) {
      lista.innerHTML = `<li class="vazio">Nada vencendo nos próximos ${v.dias} dias.</li>`;
    } else {
      lista.innerHTML = v.lista.map((d) => `
        <li class="item vencimento ${esc(d.situacao)}">
          <a class="item-corpo" href="${esc(d.url)}">
            <span class="venc-data">${esc(F.data(d.vencimento))}</span>
            <span class="venc-desc"><strong>${esc(d.descricao)}</strong>${d.fornecedor ? `<span class="dica">${esc(d.fornecedor)}</span>` : ''}</span>
            <span class="venc-valor">${d.valor != null ? esc(F.moeda(d.valor)) : '<span class="dica">Sem valor</span>'}</span>
            <span class="selo selo-${esc(d.situacao)}">${esc(d.situacaoRotulo)}</span>
          </a>
        </li>`).join('');
    }
    const mais = $('#venc-mais');
    mais.hidden = v.total <= v.lista.length;
    mais.textContent = `Mostrando ${v.lista.length} de ${v.total}. As outras estão nas contas do mês.`;
  }

  // ---- filtros --------------------------------------------------------------

  $('#filtros').addEventListener('change', () => {
    filtros.mes = $('#pn-mes').value || null;
    filtros.centroCustoId = $('#pn-centro').value || null;
    gravarUrl();
    carregar();
  });
  $('#filtros').addEventListener('submit', (e) => e.preventDefault());

  lerUrl();
  carregar();
})(window);
