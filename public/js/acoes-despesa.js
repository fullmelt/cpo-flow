/**
 * CPO Flow — ações sobre uma despesa, usadas pelas contas do mês, pela lista e
 * pelo detalhe: lançar/editar, pagar, estornar, cancelar, aprovar, recusar,
 * valor da integração e mover de mês. As janelas ficam em
 * resources/views/telas/partes/despesa-janelas.blade.php.
 *
 * Não é otimista: cada ação vai ao servidor e, deu certo, a tela recarrega
 * (opcoes.recarregar). Cada tela diz como achar a despesa pelo id.
 */
(function (root) {
  'use strict';

  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  /**
   * @param {object} o
   * @param {object} o.T              o que CPO.tela.iniciar() devolveu
   * @param {object} o.api
   * @param {string} o.base           endereço de /dados/ (para os links de anexo)
   * @param {Function} o.despesa      (id) => despesa no formato de DespesaNaTela
   * @param {Function} o.cadastros    () => resposta de /dados/cadastros (ou null enquanto carrega)
   * @param {Function} o.recarregar   async () => recarrega a tela depois de uma ação
   * @param {Function} [o.mesBase]    () => AAAA-MM onde uma despesa nova vence por padrão
   * @param {Function} [o.nomeCategoria] (despesa) => nome da categoria (para a desativada)
   * @param {Function} [o.urlDetalhe] (id) => endereço do detalhe; sem ele o link não aparece
   * @param {Function} [o.urlOutra] (id) => endereço de outra despesa citada num alerta (padrão: urlDetalhe)
   * @param {Function} [o.aoSalvar]   (despesa salva, eraNova) => depois de lançar ou editar
   */
  function iniciar(o) {
    const { $, toast, confirmar, limparErros, erroCampo, centavos, enviarForm } = o.T;
    const api = o.api;
    const despesa = o.despesa;
    const mesBase = o.mesBase || (() => F.competenciaHoje());
    let ocupado = 0;

    /** Roda uma ação no servidor e recarrega a tela. */
    async function executar(fn, sucesso) {
      ocupado += 1;
      try {
        const resultado = await fn();
        const msg = typeof sucesso === 'function' ? sucesso(resultado) : sucesso;
        if (msg) toast(msg);
        await o.recarregar();
        return resultado;
      } catch (e) {
        toast(e.message || 'Não foi possível salvar. Tente de novo.', true);
        throw e;
      } finally {
        ocupado -= 1;
      }
    }

    // ---------------- valor da integração (CloudTalk...) ----------------

    let despesaDoValor = null;

    function linhaImportacao(i) {
      const detalhes = [i.valorOriginal, i.composicao, i.cotacao ? `cotação ${i.cotacao}` : null].filter(Boolean).join(' · ');
      return `
        <li class="item">
          <div class="item-corpo">
            <span class="item-nome"><span>${UI.esc(i.quando)}</span><span class="selo selo-texto ${i.sucesso ? 'selo-paga' : 'selo-recusada'}">${UI.esc(i.situacaoRotulo)}</span></span>
            <small>${UI.esc(i.por)}</small>
            ${detalhes ? `<small>${UI.esc(detalhes)}</small>` : ''}
            ${i.erro ? `<small class="texto-neg">${UI.esc(i.erro)}</small>` : ''}
          </div>
          <span class="item-valor num">${i.valor != null ? UI.esc(F.moeda(i.valor)) : ''}</span>
        </li>`;
    }

    async function abrirValor(id) {
      const d = despesa(id);
      if (!d) return;
      despesaDoValor = d;
      $('#dlg-valor-t').textContent = d.descricao;
      $('#valor-txt').textContent = d.pode.importarValor
        ? `O valor desta despesa vem do ${d.integracao}. Importar busca o custo do mês no sistema de origem e converte para real pela cotação do Banco Central. Isso também acontece sozinho, de madrugada, depois que o mês termina.`
        : `O valor desta despesa vem do ${d.integracao}: é buscado sozinho, de madrugada, depois que o mês termina.`;
      $('#valor-aviso').hidden = true;
      const botao = $('#valor-importar');
      botao.hidden = !d.pode.importarValor;
      botao.disabled = false;
      const lista = $('#valor-lista');
      lista.innerHTML = '<li class="carregando">Carregando…</li>';
      $('#dlg-valor').showModal();
      try {
        const r = await api.get(`despesas/${d.id}/importacoes`);
        lista.innerHTML = r.importacoes.length
          ? r.importacoes.map(linhaImportacao).join('')
          : '<li class="vazio">Nenhuma importação ainda.</li>';
      } catch (e) {
        lista.innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
      }
    }

    async function importarValor() {
      const d = despesaDoValor;
      if (!d || !d.pode.importarValor) return;
      const botao = $('#valor-importar');
      const aviso = $('#valor-aviso');
      botao.disabled = true;
      aviso.hidden = false;
      aviso.className = 'teste-conexao';
      aviso.textContent = `Buscando o valor no ${d.integracao}…`;
      try {
        const r = await api.enviar(`despesas/${d.id}/importacao-de-valor`);
        o.recarregar().catch(() => {});
        aviso.className = 'teste-conexao ok';
        aviso.textContent = `Valor importado: ${F.moeda(r.importacao.valor)}.`;
        botao.hidden = true;
        const lista = $('#valor-lista');
        if (lista.querySelector('.vazio')) lista.innerHTML = '';
        lista.insertAdjacentHTML('afterbegin', linhaImportacao(r.importacao));
        toast(`Valor importado: ${F.moeda(r.importacao.valor)}`);
      } catch (e) {
        aviso.className = 'teste-conexao falha';
        aviso.textContent = e.message || 'Não foi possível importar.';
        botao.disabled = false;
        // a tentativa que falhou também fica registrada
        api.get(`despesas/${d.id}/importacoes`).then((r) => {
          if (r.importacoes.length) $('#valor-lista').innerHTML = r.importacoes.map(linhaImportacao).join('');
        }).catch(() => {});
      }
    }

    // ---------------- motivo (estornar, cancelar, recusar) ----------------

    let acaoMotivo = null;

    function pedirMotivo({ titulo, texto, ok, enviar, sucesso }) {
      const form = $('#form-motivo');
      form.reset();
      limparErros(form);
      $('#dlg-motivo-t').textContent = titulo;
      $('#motivo-txt').textContent = texto;
      $('#motivo-ok').textContent = ok;
      acaoMotivo = { enviar, sucesso };
      $('#dlg-motivo').showModal();
      $('#motivo-campo').focus();
    }

    $('#form-motivo').addEventListener('submit', (e) => {
      e.preventDefault();
      const form = e.target;
      const motivo = form.elements.motivo.value.trim();
      if (!motivo) { erroCampo(form, 'motivo', 'Informe o motivo.'); return; }
      const acao = acaoMotivo;
      enviarForm(form, async () => {
        await executar(() => acao.enviar(motivo), acao.sucesso);
        $('#dlg-motivo').close();
      });
    });

    function estornar(id) {
      const d = despesa(id);
      if (!d) return;
      pedirMotivo({
        titulo: 'Estornar pagamento',
        texto: `O pagamento de “${d.descricao}” fica registrado como estornado e a conta volta a ficar em aberto.`,
        ok: 'Estornar',
        enviar: (motivo) => api.enviar(`despesas/${d.id}/estorno`, { motivo }),
        sucesso: 'Pagamento estornado'
      });
    }

    function cancelar(id) {
      const d = despesa(id);
      if (!d) return;
      pedirMotivo({
        titulo: 'Cancelar despesa',
        texto: `“${d.descricao}” sai das contas do mês. O histórico fica guardado.`,
        ok: 'Cancelar despesa',
        enviar: (motivo) => api.enviar(`despesas/${d.id}/cancelamento`, { motivo }),
        sucesso: 'Despesa cancelada'
      });
    }

    function recusar(id) {
      const d = despesa(id);
      if (!d) return;
      pedirMotivo({
        titulo: 'Recusar despesa',
        texto: `Quem lançou “${d.descricao}” vê o motivo e pode corrigir.`,
        ok: 'Recusar',
        enviar: (motivo) => api.enviar(`despesas/${d.id}/recusa`, { motivo }),
        sucesso: 'Despesa recusada'
      });
    }

    async function aprovar(id) {
      const d = despesa(id);
      if (!d) return;
      const temAlerta = d.alertas && d.alertas.length;
      const ok = await confirmar({
        titulo: temAlerta ? 'Confira antes de aprovar' : 'Aprovar despesa?',
        texto: `${d.descricao} · ${d.valor != null ? F.moeda(d.valor) : 'sem valor'} · vence ${F.data(d.vencimento)}. Depois de aprovada, ela pode ser paga.`,
        lista: UI.alertas(d.alertas, o.urlOutra || o.urlDetalhe),
        ok: temAlerta ? 'Aprovar mesmo assim' : 'Aprovar'
      });
      if (!ok) return;
      try { await executar(() => api.enviar(`despesas/${d.id}/aprovacao`), 'Despesa aprovada'); } catch (e) { /* toast */ }
    }

    // ---------------- despesa (nova / editar) ----------------

    const formDespesa = $('#form-despesa');
    let anexosRemovidos = new Set();
    let categoriaEscolhida = false; // a sugestão nunca troca uma escolha feita à mão
    let editando = null;

    function preencherSelects(d) {
      const cad = o.cadastros();
      const comAtual = (lista, id, nome) => (id && !lista.some((x) => String(x.id) === String(id)) && nome
        ? lista.concat([{ id, nome: `${nome} (desativado)` }])
        : lista);
      $('#desp-fornecedor').innerHTML = UI.opcoes(comAtual(cad.fornecedores, d && d.fornecedorId, d && d.fornecedor), d ? d.fornecedorId : '', 'Sem fornecedor');
      $('#desp-centro').innerHTML = UI.opcoes(comAtual(cad.centrosDeCusto, d && d.centroCustoId, d && d.centroCusto), d ? d.centroCustoId : '', 'Sem centro de custo');
      const nome = d && o.nomeCategoria ? o.nomeCategoria(d) : null;
      const categoriaAtual = d && d.categoriaId && !cad.categorias.some((c) => c.id === d.categoriaId)
        ? cad.categorias.concat([{ id: d.categoriaId, nome: `${nome || 'Categoria'} (desativada)` }])
        : cad.categorias;
      $('#desp-categoria').innerHTML = UI.opcoes(categoriaAtual, d ? d.categoriaId : '', 'Escolha a categoria');
    }

    function vencimentoPadrao() {
      const hoje = F.isoHoje();
      const mes = mesBase();
      return F.competenciaDe(hoje) === mes ? hoje : F.dataNaCompetencia(mes, Number(hoje.slice(8, 10)));
    }

    function abrirDespesa(id, categoriaId) {
      if (!o.cadastros()) return;
      const d = id ? despesa(id) : null;
      editando = d;
      anexosRemovidos = new Set();
      categoriaEscolhida = !!(d || categoriaId);
      formDespesa.reset();
      limparErros(formDespesa);
      preencherSelects(d);
      $('#dlg-despesa-t').textContent = d ? 'Editar despesa' : 'Nova despesa';
      formDespesa.elements.id.value = d ? d.id : '';
      formDespesa.elements.descricao.value = d ? d.descricao : '';
      formDespesa.elements.valor.value = d && d.valor != null ? F.numero(d.valor) : '';
      formDespesa.elements.vencimento.value = d ? d.vencimento : vencimentoPadrao();
      formDespesa.elements.numeroDocumento.value = d ? d.numeroDocumento || '' : '';
      formDespesa.elements.competencia.value = d ? d.competencia || '' : '';
      formDespesa.elements.observacoes.value = d ? d.observacoes || '' : '';
      if (!d && categoriaId) $('#desp-categoria').value = String(categoriaId);

      const recusa = $('#desp-recusa');
      recusa.hidden = !(d && d.motivoRecusa);
      if (d && d.motivoRecusa) recusa.innerHTML = `<b>Recusada</b>${UI.esc(d.motivoRecusa)}. Corrija e salve para voltar à aprovação.`;

      renderAnexos();
      $('#desp-sugestao').hidden = true;
      const detalhes = $('#desp-detalhes');
      detalhes.hidden = !(d && o.urlDetalhe);
      if (d && o.urlDetalhe) detalhes.href = o.urlDetalhe(d.id);
      $('[data-acao="cancelar-do-form"]', formDespesa).hidden = !(d && d.pode.cancelar);
      $('#dlg-despesa').showModal();
      if (!d) formDespesa.elements.descricao.focus();
    }

    function renderAnexos() {
      const lista = $('#desp-anexos-lista');
      const anexos = editando ? editando.anexos : [];
      lista.innerHTML = anexos.map((a) => {
        const removido = anexosRemovidos.has(a.indice);
        const href = `${o.base}despesas/${editando.id}/anexos/${a.indice}`;
        return `<li class="${removido ? 'removido' : ''}">
          <a href="${UI.esc(href)}" target="_blank" rel="noopener">${UI.esc(a.nome)}</a>
          <button type="button" class="btn btn-texto btn-p" data-acao="alternar-anexo" data-indice="${a.indice}">${removido ? 'Manter' : 'Remover'}</button>
        </li>`;
      }).join('');
      lista.hidden = !anexos.length;
    }

    let timerSugestao = null;
    function pedirSugestao() {
      clearTimeout(timerSugestao);
      if (categoriaEscolhida || editando) return;
      const descricao = formDespesa.elements.descricao.value.trim();
      const fornecedorId = formDespesa.elements.fornecedorId.value;
      if (descricao.length < 3 && !fornecedorId) return;
      timerSugestao = setTimeout(async () => {
        try {
          const q = new URLSearchParams({ descricao, fornecedorId });
          const s = await api.get(`sugestao-de-categoria?${q}`);
          if (!s || !s.categoriaId || categoriaEscolhida) return;
          const select = $('#desp-categoria');
          if (!Array.from(select.options).some((x) => x.value === String(s.categoriaId))) return;
          select.value = String(s.categoriaId);
          const dica = $('#desp-sugestao');
          dica.textContent = s.explicacao;
          dica.hidden = false;
        } catch (e) { /* sugestão é só ajuda */ }
      }, 500);
    }

    formDespesa.addEventListener('input', (e) => {
      if (e.target.name === 'descricao') pedirSugestao();
    });
    formDespesa.addEventListener('change', (e) => {
      if (e.target.name === 'fornecedorId') pedirSugestao();
      if (e.target.name === 'categoriaId') { categoriaEscolhida = true; $('#desp-sugestao').hidden = true; }
    });

    formDespesa.addEventListener('submit', (e) => {
      e.preventDefault();
      const f = formDespesa.elements;
      limparErros(formDespesa);
      if (!f.descricao.value.trim()) { erroCampo(formDespesa, 'descricao', 'Informe a descrição.'); return; }
      if (!f.categoriaId.value) { erroCampo(formDespesa, 'categoriaId', 'Escolha a categoria.'); return; }
      const valor = centavos(f.valor);
      if (Number.isNaN(valor) || valor === 0) { erroCampo(formDespesa, 'valor', 'Valor inválido. Use o formato 1.234,56.'); return; }
      if (!F.dataValida(f.vencimento.value)) { erroCampo(formDespesa, 'vencimento', 'Informe o vencimento.'); return; }

      const dados = new FormData();
      dados.append('descricao', f.descricao.value.trim());
      dados.append('fornecedorId', f.fornecedorId.value);
      dados.append('categoriaId', f.categoriaId.value);
      dados.append('centroCustoId', f.centroCustoId.value);
      dados.append('numeroDocumento', f.numeroDocumento.value.trim());
      dados.append('valor', valor == null ? '' : String(valor));
      dados.append('vencimento', f.vencimento.value);
      dados.append('competencia', f.competencia.value);
      dados.append('observacoes', f.observacoes.value);
      if (editando) {
        editando.anexos.filter((a) => !anexosRemovidos.has(a.indice)).forEach((a) => dados.append('anexosMantidos[]', a.indice));
      }
      Array.from(f['anexos[]'].files).forEach((arq) => dados.append('anexos[]', arq));

      const id = f.id.value;
      enviarForm(formDespesa, async () => {
        const salva = await executar(() => api.enviar(id ? `despesas/${id}` : 'despesas', dados), id ? 'Despesa salva' : 'Despesa lançada');
        $('#dlg-despesa').close();
        if (o.aoSalvar && salva) o.aoSalvar(salva, !id);
      });
    });

    // ---------------- pagar ----------------

    const formPagar = $('#form-pagar');

    function abrirPagar(id) {
      const d = despesa(id);
      if (!d || !d.pode.pagar || !o.cadastros()) return;
      formPagar.reset();
      limparErros(formPagar);
      formPagar.elements.id.value = d.id;
      $('#dlg-pagar-t').textContent = 'Registrar pagamento';
      $('#pagar-nota').textContent = `${d.descricao} · vence ${F.data(d.vencimento)} · ${d.valor != null ? F.moeda(d.valor) : 'sem valor'}`;
      $('#pagar-alertas').innerHTML = UI.alertas(d.alertas, o.urlOutra || o.urlDetalhe);
      formPagar.elements.pagoEm.value = F.isoHoje();
      formPagar.elements.pagoEm.max = F.isoHoje();
      formPagar.elements.valor.value = d.valor != null ? F.numero(d.valor) : '';
      $('#pagar-conta').innerHTML = UI.opcoes(o.cadastros().contasDePagamento, '', 'Não informar');
      $('#dlg-pagar').showModal();
    }

    formPagar.addEventListener('submit', (e) => {
      e.preventDefault();
      const f = formPagar.elements;
      limparErros(formPagar);
      if (!F.dataValida(f.pagoEm.value)) { erroCampo(formPagar, 'pagoEm', 'Informe a data do pagamento.'); return; }
      if (f.pagoEm.value > F.isoHoje()) { erroCampo(formPagar, 'pagoEm', 'A data do pagamento não pode ser no futuro.'); return; }
      const valor = centavos(f.valor);
      if (!valor || Number.isNaN(valor)) { erroCampo(formPagar, 'valor', 'Informe o valor pago, maior que zero.'); return; }
      if (!f.comprovante.files.length) { erroCampo(formPagar, 'comprovante', 'Anexe o comprovante do pagamento.'); return; }

      const dados = new FormData();
      dados.append('pagoEm', f.pagoEm.value);
      dados.append('valor', String(valor));
      dados.append('contaPagamentoId', f.contaPagamentoId.value);
      dados.append('comprovante', f.comprovante.files[0]);
      dados.append('observacoes', f.observacoes.value);
      enviarForm(formPagar, async () => {
        await executar(() => api.enviar(`despesas/${f.id.value}/pagamento`, dados), 'Pagamento registrado');
        $('#dlg-pagar').close();
      });
    });

    // ---------------- mover de mês ----------------

    const mover = { ids: [], ano: null, mes: null, depois: null };

    /**
     * Abre a escolha do mês para onde vão as despesas (muda só o vencimento).
     * @param {Array} ids
     * @param {string} mesAtual AAAA-MM marcado na grade
     * @param {Function} [depois] chamada depois de mover
     */
    function abrirMover(ids, mesAtual, depois) {
      if (!ids.length) return;
      const n = ids.length;
      mover.ids = ids.slice();
      mover.mes = mesAtual;
      mover.depois = depois || null;
      mover.ano = Number(F.somarMeses(mesAtual, 1).slice(0, 4)); // abre no ano do mês seguinte
      $('#mover-txt').textContent = `${n} ${n === 1 ? 'conta vai' : 'contas vão'} para o mês escolhido. Muda só o vencimento (o dia fica o mesmo); a competência não muda.`;
      renderGradeMover();
      $('#dlg-mover').showModal();
    }

    function renderGradeMover() {
      $('#mover-ano').textContent = mover.ano;
      $('#mover-grade').innerHTML = UI.gradeMeses(mover.ano, mover.mes, F.competenciaHoje(), 'mover-para');
    }

    async function moverPara(mes) {
      $('#dlg-mover').close();
      try {
        await executar(() => api.enviar('mover', { mes, despesas: mover.ids }), (r) => {
          const partes = [`${r.movidas} ${r.movidas === 1 ? 'conta movida' : 'contas movidas'} para ${F.nomeCompetencia(mes)}`];
          const ignoradas = r.ignoradas || [];
          if (ignoradas.length) partes.push(`Não mudaram: ${ignoradas.join('; ')}`);
          return partes.join('. ');
        });
        if (mover.depois) mover.depois();
      } catch (e) { /* toast já mostrou */ }
    }

    // ---------------- cliques ----------------

    /**
     * Trata um data-acao de despesa. Devolve false se a ação não é daqui.
     */
    function tratar(acao, btn) {
      const id = btn.dataset.id;
      switch (acao) {
        case 'nova': abrirDespesa(null, btn.dataset.categoria ? Number(btn.dataset.categoria) : null); return true;
        case 'editar': abrirDespesa(id); return true;
        case 'pagar': abrirPagar(id); return true;
        case 'estornar': estornar(id); return true;
        case 'cancelar': cancelar(id); return true;
        case 'cancelar-do-form': {
          const alvo = editando;
          $('#dlg-despesa').close();
          if (alvo) cancelar(alvo.id);
          return true;
        }
        case 'aprovar': aprovar(id); return true;
        case 'recusar': recusar(id); return true;
        case 'valor-integracao': abrirValor(id); return true;
        case 'importar-valor': importarValor(); return true;
        case 'alternar-anexo': {
          const i = Number(btn.dataset.indice);
          if (anexosRemovidos.has(i)) anexosRemovidos.delete(i); else anexosRemovidos.add(i);
          renderAnexos();
          return true;
        }
        case 'mover-ano-anterior': mover.ano -= 1; renderGradeMover(); return true;
        case 'mover-ano-proximo': mover.ano += 1; renderGradeMover(); return true;
        case 'mover-para': moverPara(btn.dataset.mes); return true;
        default: return false;
      }
    }

    return {
      tratar,
      executar,
      abrirDespesa,
      abrirMover,
      ocupado: () => ocupado > 0
    };
  }

  root.CPO = root.CPO || {};
  root.CPO.acoesDespesa = { iniciar };
})(window);
