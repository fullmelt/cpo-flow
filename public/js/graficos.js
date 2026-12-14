/**
 * CPO Flow — gráficos em reais (painel). Uma série só, na cor --grafico, sem legenda:
 * o título do cartão diz o que está desenhado. Cada gráfico tem a dica ao passar o
 * mouse ou focar (teclado) e a tabela com os mesmos números ("Ver em tabela").
 *
 *   CPO.graficos.colunas(el, [{ rotulo, valor }], { destaque: índice })  // meses
 *   CPO.graficos.barras(el, [{ rotulo, valor }])                         // categorias
 *
 * Valores em centavos. Nomes vêm do banco: entram no DOM só por textContent.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const SVG = 'http://www.w3.org/2000/svg';

  const compacto = new Intl.NumberFormat('pt-BR', { notation: 'compact', maximumFractionDigits: 1 });

  /** 1234500 (centavos) -> "R$ 12,3 mil" */
  function reaisCurto(centavos) {
    const reais = Math.round((Number(centavos) || 0) / 100);
    return 'R$ ' + (Math.abs(reais) < 1000 ? String(reais) : compacto.format(reais));
  }

  function el(tag, attrs, texto) {
    const no = doc.createElementNS(SVG, tag);
    Object.entries(attrs || {}).forEach(([k, v]) => no.setAttribute(k, v));
    if (texto != null) no.textContent = texto;
    return no;
  }

  function html(tag, classe, texto) {
    const no = doc.createElement(tag);
    if (classe) no.className = classe;
    if (texto != null) no.textContent = texto;
    return no;
  }

  /** Topo "redondo" do eixo e 4 marcas: 0, 1/4, ... (1, 2, 2,5 ou 5 × 10^n). */
  function escala(maximo) {
    if (maximo <= 0) return { topo: 1, passo: 0.25 };
    const bruto = maximo / 4;
    const potencia = Math.pow(10, Math.floor(Math.log10(bruto)));
    const passo = [1, 2, 2.5, 5, 10].map((m) => m * potencia).find((p) => p >= bruto);
    return { topo: passo * 4, passo };
  }

  // ---- dica (tooltip) -------------------------------------------------------

  let dica = null;

  function mostrarDica(alvo, valor, rotulo, evento) {
    dica = dica || doc.getElementById('dica-grafico');
    if (!dica) return;
    dica.replaceChildren(html('strong', null, F.moeda(valor)), html('span', null, rotulo));
    dica.hidden = false;
    const caixa = alvo.getBoundingClientRect();
    const x = evento && evento.clientX ? evento.clientX : caixa.left + caixa.width / 2;
    const y = caixa.top;
    const largura = dica.offsetWidth;
    const esquerda = Math.min(Math.max(8, x - largura / 2), root.innerWidth - largura - 8);
    dica.style.left = `${esquerda}px`;
    dica.style.top = `${Math.max(8, y - dica.offsetHeight - 8)}px`;
  }

  function esconderDica() {
    if (dica) dica.hidden = true;
  }

  function ligarDica(alvo, valor, rotulo, marca) {
    const ligar = (e) => { mostrarDica(alvo, valor, rotulo, e); if (marca) marca.classList.add('ativa'); };
    const desligar = () => { esconderDica(); if (marca) marca.classList.remove('ativa'); };
    alvo.addEventListener('pointerenter', ligar);
    alvo.addEventListener('pointermove', ligar);
    alvo.addEventListener('pointerleave', desligar);
    alvo.addEventListener('focus', ligar);
    alvo.addEventListener('blur', desligar);
  }

  root.addEventListener('scroll', esconderDica, { passive: true });

  // ---- tabela ---------------------------------------------------------------

  function tabela(itens, cabecalho) {
    const detalhes = html('details', 'ver-tabela');
    detalhes.append(html('summary', null, 'Ver em tabela'));
    const t = html('table', 'tabela');
    const cab = t.createTHead().insertRow();
    cab.append(html('th', null, cabecalho), html('th', 'num', 'Valor'));
    const corpo = t.createTBody();
    itens.forEach((i) => {
      const linha = corpo.insertRow();
      linha.append(html('td', null, i.rotulo), html('td', 'num', F.moeda(i.valor)));
    });
    detalhes.append(t);
    return detalhes;
  }

  // ---- colunas (meses) ------------------------------------------------------

  /** Coluna de baixo para cima: cantos de cima com raio 4, base reta. */
  function coluna(x, y, largura, altura) {
    const r = Math.min(4, largura / 2, altura);
    return `M${x},${y + altura}V${y + r}Q${x},${y} ${x + r},${y}H${x + largura - r}Q${x + largura},${y} ${x + largura},${y + r}V${y + altura}Z`;
  }

  function desenharColunas(alvo, itens, opcoes) {
    const largura = Math.max(280, alvo.clientWidth);
    const altura = 240;
    const m = { topo: 26, direita: 8, baixo: 26, esquerda: 60 };
    const plotL = largura - m.esquerda - m.direita;
    const plotA = altura - m.topo - m.baixo;
    const { topo, passo } = escala(Math.max(...itens.map((i) => i.valor), 0));
    const yDe = (v) => m.topo + plotA - (v / topo) * plotA;

    const svg = el('svg', { viewBox: `0 0 ${largura} ${altura}`, width: largura, height: altura, role: 'img', 'aria-label': opcoes.titulo || '' });

    for (let v = 0; v <= topo + passo / 2; v += passo) {
      const y = Math.round(yDe(v)) + 0.5;
      svg.append(el('line', { x1: m.esquerda, x2: largura - m.direita, y1: y, y2: y, class: v === 0 ? 'eixo' : 'grade' }));
      svg.append(el('text', { x: m.esquerda - 8, y: y + 4, 'text-anchor': 'end', class: 'marca-eixo' }, reaisCurto(v)));
    }

    const faixa = plotL / itens.length;
    const grossura = Math.min(24, faixa * 0.6);
    const pular = faixa < 44 ? 2 : 1; // rótulos de mês um sim, um não quando aperta

    itens.forEach((item, i) => {
      const cx = m.esquerda + faixa * i + faixa / 2;
      const alturaColuna = (item.valor / topo) * plotA;
      let marca = null;
      if (alturaColuna > 0) {
        marca = el('path', { d: coluna(cx - grossura / 2, yDe(item.valor), grossura, alturaColuna), class: 'marca' });
        svg.append(marca);
      }
      const ultimo = i === itens.length - 1;
      if (ultimo || (itens.length - 1 - i) % pular === 0) {
        svg.append(el('text', { x: cx, y: altura - 8, 'text-anchor': 'middle', class: 'marca-eixo' + (i === opcoes.destaque ? ' forte' : '') }, item.rotulo));
      }
      if (i === opcoes.destaque && item.valor > 0) {
        svg.append(el('text', { x: cx, y: yDe(item.valor) - 8, 'text-anchor': 'middle', class: 'rotulo-valor' }, reaisCurto(item.valor)));
      }
      const alvoHover = el('rect', {
        x: m.esquerda + faixa * i, y: m.topo, width: faixa, height: plotA, class: 'alvo', tabindex: 0,
        'aria-label': `${item.rotulo}: ${F.moeda(item.valor)}`,
      });
      ligarDica(alvoHover, item.valor, item.rotulo, marca);
      svg.append(alvoHover);
    });

    return svg;
  }

  function colunas(alvo, itens, opcoes = {}) {
    alvo.replaceChildren();
    const quadro = html('div', 'quadro');
    alvo.append(quadro, tabela(itens, opcoes.cabecalho || 'Mês'));
    const desenhar = () => quadro.replaceChildren(desenharColunas(quadro, itens, opcoes));
    desenhar();
    observar(alvo, quadro, desenhar);
  }

  // Redesenha quando a largura muda (girar o celular, abrir o menu).
  const observados = new WeakMap();
  function observar(alvo, no, desenhar) {
    if (observados.has(alvo)) observados.get(alvo).disconnect();
    if (!('ResizeObserver' in root)) return;
    let largura = no.clientWidth;
    const ro = new root.ResizeObserver(() => {
      if (Math.abs(no.clientWidth - largura) < 2) return;
      largura = no.clientWidth;
      desenhar();
    });
    ro.observe(no);
    observados.set(alvo, ro);
  }

  // ---- barras deitadas (categorias, centros) --------------------------------

  function barras(alvo, itens, opcoes = {}) {
    alvo.replaceChildren();
    if (!itens.length) {
      alvo.append(html('p', 'vazio', opcoes.vazio || 'Nada para mostrar.'));
      return;
    }
    const maximo = Math.max(...itens.map((i) => i.valor));
    const lista = html('ul', 'g-barras');
    itens.forEach((item) => {
      const linha = html('li', 'g-barra');
      linha.tabIndex = 0;
      linha.setAttribute('aria-label', `${item.rotulo}: ${F.moeda(item.valor)}`);
      const nome = html('span', 'g-barra-nome', item.rotulo);
      nome.title = item.rotulo;
      const trilho = html('span', 'g-barra-trilho');
      const marca = html('span', 'g-barra-marca');
      marca.style.setProperty('--p', String(maximo > 0 ? item.valor / maximo : 0));
      trilho.append(marca, html('span', 'g-barra-valor', reaisCurto(item.valor)));
      linha.append(nome, trilho);
      ligarDica(linha, item.valor, item.rotulo, marca);
      lista.append(linha);
    });
    alvo.append(lista, tabela(itens, opcoes.cabecalho || 'Nome'));
  }

  root.CPO = root.CPO || {};
  root.CPO.graficos = { colunas, barras, reaisCurto, escala };
})(window);
