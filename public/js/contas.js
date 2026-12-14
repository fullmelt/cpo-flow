/**
 * CPO Flow — números da tela do mês, a partir da lista de despesas que o
 * servidor manda (DespesaNaTela). Mesmas regras de App\Despesas\ContasDoMes:
 *  - "pago" é o valor dos pagamentos (com juros ou desconto); "pendente" é o
 *    valor das que não foram pagas; total = pago + pendente;
 *  - cards em árvore: um por categoria de cima e, dentro, um por subcategoria
 *    que tem contas, em qualquer nível; irmãos em ordem alfabética;
 *  - a cor de um card sai do id da categoria; se for igual à do card de fora,
 *    usa a seguinte (corAlternativa).
 * O teste tests/Feature/Telas/DadosDoMesTest confere os campos que chegam aqui.
 */
(function (root) {
  'use strict';

  const FILTROS = {
    todas: () => true,
    pendentes: (d) => d.situacao !== 'paga',
    atrasadas: (d) => d.situacao === 'atrasada',
    pagas: (d) => d.situacao === 'paga',
    aprovacao: (d) => d.situacao === 'aprovacao' || d.situacao === 'recusada'
  };

  const pago = (lista) => lista.filter((d) => d.situacao === 'paga').reduce((t, d) => t + (d.valorExibido || 0), 0);
  const pendente = (lista) => lista.filter((d) => d.situacao !== 'paga').reduce((t, d) => t + (d.valor || 0), 0);
  const atrasado = (lista) => lista.filter((d) => d.situacao === 'atrasada').reduce((t, d) => t + (d.valor || 0), 0);

  function resumo(despesas) {
    const p = pago(despesas);
    const pend = pendente(despesas);
    const qtdPagas = despesas.filter((d) => d.situacao === 'paga').length;
    return {
      total: p + pend,
      pago: p,
      pendente: pend,
      atrasado: atrasado(despesas),
      qtd: despesas.length,
      qtdPagas,
      qtdAtrasadas: despesas.filter((d) => d.situacao === 'atrasada').length,
      qtdSemValor: despesas.filter((d) => d.situacao === 'sem-valor').length,
      qtdAprovacao: despesas.filter((d) => d.situacao === 'aprovacao').length,
      qtdRecusadas: despesas.filter((d) => d.situacao === 'recusada').length,
      quitado: despesas.length ? Math.floor((qtdPagas * 100) / despesas.length) : 0
    };
  }

  function contagem(despesas) {
    const r = {};
    Object.keys(FILTROS).forEach((f) => { r[f] = despesas.filter(FILTROS[f]).length; });
    return r;
  }

  const ordemNome = (a, b) => a.nome.localeCompare(b.nome, 'pt-BR', { sensitivity: 'base' });

  /**
   * Cards da tela. Cada card: { id, nome, cor, diretas, filhos, despesas,
   * total, pago, pendente, atrasado, percentualPago }.
   */
  function cards(despesas, categorias, filtro) {
    const lista = despesas.filter(FILTROS[filtro] || FILTROS.todas);
    if (!lista.length) return [];

    const porId = new Map(categorias.map((c) => [c.id, c]));

    /** Da categoria de cima até ela; para em laço ou categoria que não existe mais. */
    function linhagem(id) {
      const caminho = [];
      const vistos = new Set();
      let atual = porId.get(id);
      while (atual && !vistos.has(atual.id)) {
        vistos.add(atual.id);
        caminho.unshift(atual.id);
        atual = atual.paiId ? porId.get(atual.paiId) : null;
      }
      return caminho.length ? caminho : [id];
    }

    const porCategoria = new Map();
    lista.forEach((d) => {
      const id = d.categoriaId || 0;
      if (!porCategoria.has(id)) porCategoria.set(id, []);
      porCategoria.get(id).push(d);
    });

    const filhosDe = new Map();
    porCategoria.forEach((_, id) => {
      let pai = 'raiz';
      (id === 0 ? [0] : linhagem(id)).forEach((cid) => {
        if (!filhosDe.has(pai)) filhosDe.set(pai, new Set());
        filhosDe.get(pai).add(cid);
        pai = cid;
      });
    });

    function card(id, corDoPai) {
      const cat = porId.get(id);
      let cor = cat ? cat.cor : '#5F6C79';
      if (cat && cor === corDoPai) cor = cat.corAlternativa;
      const diretas = porCategoria.get(id) || [];
      const filhos = montar(filhosDe.get(id), cor);
      const todas = diretas.concat(...filhos.map((f) => f.despesas));
      const p = pago(todas);
      const pend = pendente(todas);
      const total = p + pend;
      return {
        id,
        nome: id === 0 ? 'Sem categoria' : (cat ? cat.nome : 'Categoria'),
        cor,
        diretas,
        filhos,
        despesas: todas,
        total,
        pago: p,
        pendente: pend,
        atrasado: atrasado(todas),
        percentualPago: total ? Math.round((p * 100) / total) : 0
      };
    }

    function montar(ids, corDoPai) {
      return Array.from(ids || []).map((id) => card(id, corDoPai)).sort(ordemNome);
    }

    return montar(filhosDe.get('raiz'), null);
  }

  root.CPO = root.CPO || {};
  root.CPO.contas = { FILTROS, resumo, contagem, cards };
})(window);
