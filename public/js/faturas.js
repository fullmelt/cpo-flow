/**
 * CPO Flow — tela de faturas recebidas (resources/views/telas/faturas). PDFs que
 * chegam pela pasta do Drive e são lidos pelo Claude. O sistema lança sozinho
 * quando tem certeza; o resto fica "para conferir" e a pessoa lança numa despesa
 * que já existe, cria uma nova, manda ler de novo ou descarta.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api, cadastros: () => tela.cadastros });
  const { $, $$, toast, confirmar, limparErros, erroCampo, centavos, enviarForm, ocupada } = T;

  const tela = {
    faturas: [],
    pode: { buscar: false },
    limite: 0,
    cadastros: null,
    filtro: 'pendentes',
    busca: '',
    carregado: false
  };
  const fatura = (id) => tela.faturas.find((f) => String(f.id) === String(id));

  async function carregar() {
    const dados = await api.get('faturas');
    tela.faturas = dados.faturas;
    tela.pode = dados.pode;
    tela.limite = dados.limite;
    tela.carregado = true;
    render();
    vigiarLeituras();
  }

  async function carregarCadastros() {
    if (tela.cadastros) return tela.cadastros;
    tela.cadastros = await api.get('cadastros');
    $$('[data-acao="cadastro-rapido"]').forEach((b) => { b.hidden = !tela.cadastros.pode.cadastrar; });
    return tela.cadastros;
  }

  /** Enquanto alguma fatura está sendo lida, confere de novo a cada 5 segundos. */
  let timerLeitura = null;
  function vigiarLeituras() {
    clearTimeout(timerLeitura);
    if (!tela.faturas.some((f) => f.situacao === 'recebida')) return;
    timerLeitura = setTimeout(() => {
      if (doc.hidden || ocupada()) { vigiarLeituras(); return; }
      carregar().catch(() => {});
    }, 5000);
  }

  // ---------------- lista ----------------

  const FILTROS = {
    pendentes: (f) => f.pendente || f.situacao === 'recebida',
    lancadas: (f) => f.situacao === 'lancada',
    descartadas: (f) => f.situacao === 'descartada',
    todas: () => true
  };

  const SELOS = {
    recebida: 'selo-sem-valor',
    lancada: 'selo-paga',
    para_conferir: 'selo-pendente',
    descartada: 'selo-inativo',
    falha: 'selo-recusada'
  };

  const selo = (f) => `<span class="selo selo-texto ${SELOS[f.situacao] || ''}">${UI.esc(f.situacaoRotulo)}</span>`;

  function linha(f) {
    const titulo = f.fornecedorCadastro || f.fornecedorNome || f.arquivo;
    const lido = [
      f.fornecedorCadastro || f.fornecedorNome ? f.arquivo : null,
      f.vencimento ? `vence ${F.data(f.vencimento)}` : null,
      f.competencia ? `ref. ${F.mesAno(f.competencia)}` : null
    ].filter(Boolean).join(' · ');
    let nota = '';
    if (f.pendente && f.motivo) nota = `<small class="nota-fatura">${UI.esc(f.motivo)}</small>`;
    else if (f.situacao === 'lancada' && f.despesa) nota = `<small>Em: ${UI.esc(f.despesa.descricao)}</small>`;
    else if (f.situacao === 'descartada' && f.motivo) nota = `<small>Descartada: ${UI.esc(f.motivo)}</small>`;
    return `
      <li class="item item-fatura${f.situacao === 'descartada' ? ' inativo' : ''}" data-id="${f.id}">
        <button type="button" class="item-corpo" data-acao="abrir" data-id="${f.id}" aria-label="Abrir fatura ${UI.esc(titulo)}">
          <span class="item-nome"><span>${UI.esc(titulo)}</span>${selo(f)}</span>
          ${lido ? `<small>${UI.esc(lido)}</small>` : ''}
          ${nota}
          <small>Recebida em ${UI.esc(f.recebidaEm)}</small>
        </button>
        <span class="item-valor num">${f.valor != null ? UI.esc(F.moeda(f.valor)) : '<span class="dica">sem valor</span>'}</span>
      </li>`;
  }

  function render() {
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === tela.filtro)));
    Object.keys(FILTROS).forEach((chave) => {
      const el = $(`[data-cont="${chave}"]`);
      if (el) el.textContent = tela.carregado ? tela.faturas.filter(FILTROS[chave]).length : '';
    });
    const buscar = $('[data-acao="buscar"]');
    if (buscar) buscar.hidden = !tela.pode.buscar;
    if (!tela.carregado) return;

    const termo = F.normalizar(tela.busca);
    const visiveis = tela.faturas
      .filter(FILTROS[tela.filtro])
      .filter((f) => !termo || F.normalizar([
        f.arquivo, f.fornecedorNome, f.fornecedorCadastro, f.fornecedorDocumento, f.numeroDocumento,
        f.despesa && f.despesa.descricao, f.motivo
      ].join(' ')).includes(termo));
    const lista = $('#lista');
    if (!visiveis.length) {
      const vazio = termo ? 'Nada encontrado com essa busca.'
        : ({
          pendentes: 'Nenhuma fatura para conferir. As que o sistema não conseguir lançar sozinho aparecem aqui.',
          lancadas: 'Nenhuma fatura lançada ainda.',
          descartadas: 'Nenhuma fatura descartada.'
        })[tela.filtro] || 'Nenhuma fatura recebida ainda. Coloque os PDFs na pasta do Drive configurada em Integrações.';
      lista.innerHTML = `<li class="vazio">${UI.esc(vazio)}</li>`;
    } else {
      lista.innerHTML = visiveis.map(linha).join('');
    }
    const resolvidas = tela.faturas.filter((f) => !f.pendente && f.situacao !== 'recebida').length;
    const nota = $('#nota-limite');
    nota.hidden = tela.filtro === 'pendentes' || resolvidas < tela.limite;
    nota.textContent = `Mostrando as ${tela.limite} faturas resolvidas mais recentes.`;
  }

  // ---------------- detalhe ----------------

  let aberta = null;

  function linhaFicha(rotulo, valor, classe) {
    if (valor === null || valor === undefined || valor === '') return '';
    return `<div><dt>${UI.esc(rotulo)}</dt><dd${classe ? ` class="${classe}"` : ''}>${valor}</dd></div>`;
  }

  function abrir(id) {
    const f = fatura(id);
    if (!f) { toast('Fatura não encontrada. Recarregue a página.', true); return; }
    aberta = f;
    const esc = UI.esc;
    const fornecedor = f.fornecedorNome
      ? esc(f.fornecedorNome) + (f.fornecedorCadastro && f.fornecedorCadastro !== f.fornecedorNome
        ? `<small>No cadastro: ${esc(f.fornecedorCadastro)}</small>` : '')
      : (f.fornecedorCadastro ? esc(f.fornecedorCadastro) : '');
    const despesa = f.despesa
      ? `<a href="${esc(f.despesa.url)}">${esc(f.despesa.descricao)}</a>`
      : '';
    const resolvida = f.resolvidaEm ? `${esc(f.resolvidaEm)} ${esc(f.resolvidaPor || '')}` : '';

    $('#dlg-fatura-t').textContent = f.fornecedorCadastro || f.fornecedorNome || 'Fatura';
    $('#fatura-corpo').innerHTML = `
      <div class="fatura-topo">
        ${selo(f)}
        <span class="fatura-arquivo">${esc(f.arquivo)}</span>
        ${f.pdf ? `<a class="btn btn-sec btn-p" href="${esc(f.pdf)}" target="_blank" rel="noopener">Abrir PDF</a>` : ''}
      </div>
      ${f.motivo ? `<p class="fatura-motivo ${f.situacao === 'falha' ? 'falha' : ''}"><b>${esc(f.rotuloMotivo)}</b>${esc(f.motivo)}</p>` : ''}
      ${f.situacao === 'recebida' ? '<p class="fatura-motivo"><b>Lendo o PDF</b>A leitura leva alguns segundos; a tela se atualiza sozinha.</p>' : ''}
      <section aria-labelledby="ficha-lido">
        <h3 class="ficha-t" id="ficha-lido">O que foi lido</h3>
        ${f.lida ? `<dl class="ficha">
          ${linhaFicha('Fornecedor', fornecedor)}
          ${linhaFicha('CNPJ/CPF', f.fornecedorDocumento ? esc(f.fornecedorDocumento) : '', 'num')}
          ${linhaFicha('Valor', f.valor != null ? esc(F.moeda(f.valor)) : '', 'num')}
          ${linhaFicha('Vencimento', f.vencimento ? esc(F.data(f.vencimento)) : '', 'num')}
          ${linhaFicha('Mês de referência', f.competencia ? esc(F.mesAno(f.competencia)) : '')}
          ${linhaFicha('Nº do documento', f.numeroDocumento ? esc(f.numeroDocumento) : '', 'num')}
          ${linhaFicha('Linha digitável', f.linhaDigitavel
            ? `<span class="num quebra">${esc(f.linhaDigitavel)}</span> <button type="button" class="btn btn-texto btn-p" data-acao="copiar" data-texto="${esc(f.linhaDigitavel)}">Copiar</button>`
            : '')}
          ${linhaFicha('Observação', f.observacao ? esc(f.observacao) : '')}
        </dl>` : '<p class="dica">O PDF ainda não foi lido.</p>'}
      </section>
      <section aria-labelledby="ficha-fatura">
        <h3 class="ficha-t" id="ficha-fatura">Fatura</h3>
        <dl class="ficha">
          ${linhaFicha('Recebida em', esc(f.recebidaEm))}
          ${linhaFicha('Despesa', despesa)}
          ${linhaFicha('Resolvida em', resolvida)}
        </dl>
      </section>`;

    const acoes = f.pode.conferir ? `
      <button type="button" class="btn btn-perigo-txt" data-acao="descartar">Descartar</button>
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-acao="ler-de-novo">Ler de novo</button>
      <button type="button" class="btn btn-sec" data-acao="criar">Criar despesa</button>
      <button type="button" class="btn btn-pri" data-acao="lancar">Lançar em despesa</button>`
      : '<span class="espaco"></span><button type="button" class="btn btn-sec" data-fechar>Fechar</button>';
    $('#fatura-rodape').innerHTML = acoes;
    const dlg = $('#dlg-fatura');
    if (!dlg.open) dlg.showModal();
  }

  /** Depois de uma ação: troca a fatura na lista e mostra o detalhe atualizado (ou fecha). */
  function atualizar(nova, manterAberta) {
    tela.faturas = tela.faturas.map((f) => (f.id === nova.id ? nova : f));
    render();
    vigiarLeituras();
    if (manterAberta) abrir(nova.id);
    else if ($('#dlg-fatura').open) $('#dlg-fatura').close();
  }

  // ---------------- lançar em despesa ----------------

  const formLancar = $('#form-lancar');

  async function abrirLancar() {
    const f = aberta;
    formLancar.reset();
    limparErros(formLancar);
    const select = $('#lan-despesa');
    select.innerHTML = '<option value="">Carregando…</option>';
    formLancar.elements.valor.value = f.valor != null ? F.numero(f.valor) : '';
    formLancar.elements.vencimento.value = f.vencimento || '';
    $('#dlg-lancar').showModal();
    try {
      const dados = await api.get(`faturas/${f.id}/despesas-em-aberto`);
      select.innerHTML = dados.despesas.length
        ? UI.opcoes(dados.despesas, '', 'Escolha a despesa')
        : '<option value="">Nenhuma despesa em aberto</option>';
      select.focus();
    } catch (e) {
      select.innerHTML = '<option value="">Não foi possível carregar</option>';
      toast(e.message || 'Não foi possível carregar as despesas.', true);
    }
  }

  formLancar.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formLancar.elements;
    limparErros(formLancar);
    if (!f.despesaId.value) { erroCampo(formLancar, 'despesaId', 'Escolha a despesa.'); return; }
    const valor = centavos(f.valor);
    if (valor === null || Number.isNaN(valor) || valor <= 0) { erroCampo(formLancar, 'valor', 'Informe o valor da fatura. Use o formato 1.234,56.'); return; }
    if (!F.dataValida(f.vencimento.value)) { erroCampo(formLancar, 'vencimento', 'Informe o vencimento.'); return; }
    const id = aberta.id;
    enviarForm(formLancar, async () => {
      const nova = await api.enviar(`faturas/${id}/lancamento`, {
        despesaId: Number(f.despesaId.value),
        valor,
        vencimento: f.vencimento.value
      });
      $('#dlg-lancar').close();
      atualizar(nova, true);
      toast('Fatura lançada na despesa');
    });
  });

  // ---------------- criar despesa ----------------

  const formCriar = $('#form-criar');
  let categoriaEscolhida = false; // a sugestão nunca troca uma escolha feita à mão

  async function abrirCriar() {
    const f = aberta;
    let cad;
    try { cad = await carregarCadastros(); } catch (e) { toast(e.message || 'Não foi possível carregar os cadastros.', true); return; }
    formCriar.reset();
    limparErros(formCriar);
    categoriaEscolhida = false;
    const comAtual = (lista, id, nome) => (id && !lista.some((o) => String(o.id) === String(id))
      ? lista.concat([{ id, nome: `${nome || 'Fornecedor'} (desativado)` }])
      : lista);
    $('#cri-fornecedor').innerHTML = UI.opcoes(comAtual(cad.fornecedores, f.fornecedorId, f.fornecedorCadastro), f.fornecedorId || '', 'Sem fornecedor');
    $('#cri-categoria').innerHTML = UI.opcoes(cad.categorias, '', 'Escolha a categoria');
    $('#cri-centro').innerHTML = UI.opcoes(cad.centrosDeCusto, '', 'Sem centro de custo');
    formCriar.elements.descricao.value = f.descricaoSugerida;
    formCriar.elements.valor.value = f.valor != null ? F.numero(f.valor) : '';
    formCriar.elements.vencimento.value = f.vencimento || '';
    formCriar.elements.competencia.value = f.competencia || '';
    $('#cri-sugestao').hidden = true;
    $('#dlg-criar').showModal();
    formCriar.elements.descricao.focus();
    pedirSugestao(0);
  }

  let timerSugestao = null;
  function pedirSugestao(espera) {
    clearTimeout(timerSugestao);
    if (categoriaEscolhida) return;
    const descricao = formCriar.elements.descricao.value.trim();
    const fornecedorId = formCriar.elements.fornecedorId.value;
    if (descricao.length < 3 && !fornecedorId) return;
    timerSugestao = setTimeout(async () => {
      try {
        const q = new URLSearchParams({ descricao, fornecedorId });
        const s = await api.get(`sugestao-de-categoria?${q}`);
        if (!s || !s.categoriaId || categoriaEscolhida) return;
        const select = $('#cri-categoria');
        if (!Array.from(select.options).some((o) => o.value === String(s.categoriaId))) return;
        select.value = String(s.categoriaId);
        const dica = $('#cri-sugestao');
        dica.textContent = s.explicacao;
        dica.hidden = false;
      } catch (e) { /* sugestão é só ajuda */ }
    }, espera === undefined ? 500 : espera);
  }

  formCriar.addEventListener('input', (e) => {
    if (e.target.name === 'descricao') pedirSugestao();
  });
  formCriar.addEventListener('change', (e) => {
    if (e.target.name === 'fornecedorId') pedirSugestao();
    if (e.target.name === 'categoriaId') { categoriaEscolhida = true; $('#cri-sugestao').hidden = true; }
  });

  formCriar.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = formCriar.elements;
    limparErros(formCriar);
    if (!f.descricao.value.trim()) { erroCampo(formCriar, 'descricao', 'Informe a descrição.'); return; }
    if (!f.categoriaId.value) { erroCampo(formCriar, 'categoriaId', 'Escolha a categoria.'); return; }
    const valor = centavos(f.valor);
    if (valor === null || Number.isNaN(valor) || valor <= 0) { erroCampo(formCriar, 'valor', 'Informe o valor da fatura. Use o formato 1.234,56.'); return; }
    if (!F.dataValida(f.vencimento.value)) { erroCampo(formCriar, 'vencimento', 'Informe o vencimento.'); return; }
    const id = aberta.id;
    enviarForm(formCriar, async () => {
      const nova = await api.enviar(`faturas/${id}/despesa`, {
        descricao: f.descricao.value.trim(),
        fornecedorId: f.fornecedorId.value ? Number(f.fornecedorId.value) : null,
        categoriaId: Number(f.categoriaId.value),
        centroCustoId: f.centroCustoId.value ? Number(f.centroCustoId.value) : null,
        valor,
        vencimento: f.vencimento.value,
        competencia: f.competencia.value || null
      });
      $('#dlg-criar').close();
      atualizar(nova, true);
      toast('Despesa criada');
    });
  });

  // ---------------- descartar e ler de novo ----------------

  const formDescartar = $('#form-descartar');

  function abrirDescartar() {
    formDescartar.reset();
    limparErros(formDescartar);
    $('#dlg-descartar').showModal();
    formDescartar.elements.motivo.focus();
  }

  formDescartar.addEventListener('submit', (e) => {
    e.preventDefault();
    const motivo = formDescartar.elements.motivo.value.trim();
    limparErros(formDescartar);
    if (!motivo) { erroCampo(formDescartar, 'motivo', 'Informe o motivo.'); return; }
    const id = aberta.id;
    enviarForm(formDescartar, async () => {
      const nova = await api.enviar(`faturas/${id}/descarte`, { motivo });
      $('#dlg-descartar').close();
      atualizar(nova, false);
      toast('Fatura descartada');
    });
  });

  let trabalhando = false;

  async function lerDeNovo() {
    const f = aberta;
    const ok = await confirmar({
      titulo: 'Ler a fatura de novo',
      texto: 'Útil depois de uma falha ou de cadastrar o CNPJ no fornecedor: o sistema lê o PDF outra vez e tenta achar a despesa.',
      ok: 'Ler de novo'
    });
    if (!ok || trabalhando) return;
    trabalhando = true;
    try {
      const nova = await api.enviar(`faturas/${f.id}/leitura`);
      atualizar(nova, true);
      toast(nova.situacao === 'recebida' ? 'Lendo o PDF de novo…' : `Leitura refeita: ${nova.situacaoRotulo.toLowerCase()}`);
    } catch (e) {
      toast(e.message || 'Não foi possível ler de novo.', true);
    } finally {
      trabalhando = false;
    }
  }

  // ---------------- buscar no Drive ----------------

  async function buscarNoDrive(botao) {
    if (trabalhando) return;
    trabalhando = true;
    botao.disabled = true;
    const aviso = $('#aviso-busca');
    aviso.hidden = false;
    aviso.className = 'aviso-busca';
    aviso.textContent = 'Conferindo a pasta do Drive…';
    try {
      const r = await api.enviar('faturas/busca');
      aviso.className = `aviso-busca ${r.atencao ? 'atencao' : 'ok'}`;
      aviso.innerHTML = `<b>${UI.esc(r.titulo)}</b>${r.texto ? `<span>${UI.esc(r.texto)}</span>` : ''}<button type="button" class="btn btn-texto btn-p" data-acao="fechar-aviso">Ok</button>`;
      if (r.novas > 0) { tela.filtro = 'pendentes'; await carregar(); }
    } catch (e) {
      aviso.className = 'aviso-busca falha';
      aviso.innerHTML = `<b>Não foi possível buscar</b><span>${UI.esc(e.message || 'Tente de novo em instantes.')}</span><button type="button" class="btn btn-texto btn-p" data-acao="fechar-aviso">Ok</button>`;
    } finally {
      trabalhando = false;
      botao.disabled = false;
    }
  }

  async function copiar(texto) {
    try {
      await root.navigator.clipboard.writeText(texto);
      toast('Linha digitável copiada');
    } catch (e) {
      toast('Não foi possível copiar. Selecione o número e copie à mão.', true);
    }
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const filtro = e.target.closest('[data-filtro]');
    if (filtro) { tela.filtro = filtro.dataset.filtro; render(); return; }
    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    const acao = btn.dataset.acao;
    if (acao === 'abrir') abrir(btn.dataset.id);
    if (acao === 'buscar') buscarNoDrive(btn);
    if (acao === 'fechar-aviso') $('#aviso-busca').hidden = true;
    if (acao === 'copiar') copiar(btn.dataset.texto);
    if (!aberta) return;
    if (acao === 'lancar') abrirLancar();
    if (acao === 'criar') abrirCriar();
    if (acao === 'descartar') abrirDescartar();
    if (acao === 'ler-de-novo') lerDeNovo();
  });

  $('#busca').addEventListener('input', (e) => { tela.busca = e.target.value; render(); });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  render();
  carregar()
    .then(() => {
      // link "?fatura=12" (vem do painel ou de um aviso)
      const url = new URL(root.location.href);
      const id = url.searchParams.get('fatura');
      if (id) {
        url.searchParams.delete('fatura');
        root.history.replaceState(null, '', url);
        const f = fatura(id);
        if (f) {
          if (!FILTROS[tela.filtro](f)) { tela.filtro = 'todas'; render(); }
          abrir(f.id);
        }
      }
    })
    .catch((e) => {
      $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
    });
})(window);
