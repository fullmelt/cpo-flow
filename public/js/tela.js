/**
 * CPO Flow — o que todas as telas novas usam: aviso (toast), confirmação,
 * erros de validação nos campos, envio de formulário, máscara de reais,
 * fechar folhas, abrir o menu e o cadastro rápido do "+".
 *
 * Uso: const T = CPO.tela.iniciar({ api, cadastros: () => objetoComAsListas });
 * O HTML dessas peças vem de resources/views/telas/partes/comuns.blade.php.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const $ = (sel, el) => (el || doc).querySelector(sel);
  const $$ = (sel, el) => Array.from((el || doc).querySelectorAll(sel));

  function iniciar(opcoes) {
    const op = opcoes || {};
    const api = op.api;

    // ---------------- aviso ----------------

    let timerToast = null;
    function toast(msg, erro) {
      const el = $('#toast');
      el.textContent = msg;
      el.classList.toggle('erro-toast', !!erro);
      el.hidden = false;
      clearTimeout(timerToast);
      timerToast = setTimeout(() => { el.hidden = true; }, erro ? 6000 : 2800);
    }

    // ---------------- confirmação ----------------

    /** lista: HTML já escapado (ex.: CPO.ui.alertas()) mostrado abaixo do texto. */
    function confirmar({ titulo, texto, ok, perigo, lista }) {
      const dlg = $('#dlg-confirmar');
      const botaoOk = $('#dlg-confirmar-ok');
      const extra = $('#dlg-confirmar-lista');
      $('#dlg-confirmar-t').textContent = titulo;
      $('#dlg-confirmar-txt').textContent = texto;
      if (extra) { extra.innerHTML = lista || ''; extra.hidden = !lista; }
      botaoOk.textContent = ok || 'Confirmar';
      botaoOk.classList.toggle('btn-perigo', !!perigo);
      botaoOk.classList.toggle('btn-pri', !perigo);
      return new Promise((resolve) => {
        const responder = (e) => {
          const btn = e.target.closest('[data-resposta]');
          if (!btn) return;
          limpar();
          dlg.close();
          resolve(btn.dataset.resposta === 'sim');
        };
        const fechar = () => { limpar(); resolve(false); };
        function limpar() {
          dlg.removeEventListener('click', responder);
          dlg.removeEventListener('close', fechar);
        }
        dlg.addEventListener('click', responder);
        dlg.addEventListener('close', fechar);
        dlg.showModal();
        $('[data-resposta="nao"]', dlg).focus();
      });
    }

    // ---------------- erros nos campos ----------------

    function limparErros(form) {
      $$('[data-erro]', form).forEach((p) => { p.textContent = ''; });
      $$('[aria-invalid]', form).forEach((i) => i.removeAttribute('aria-invalid'));
    }

    /** Mostra os erros de validação do Laravel nos campos (anexos.0 vai para anexos). */
    function mostrarErros(form, e) {
      limparErros(form);
      if (!e.campos) return false;
      let algum = false;
      Object.entries(e.campos).forEach(([campo, msgs]) => {
        const chave = campo.split('.')[0];
        const p = $(`[data-erro="${chave}"]`, form);
        if (!p) return;
        p.textContent = msgs[0];
        algum = true;
        const input = form.elements[chave] || form.elements[`${chave}[]`];
        if (input && input.setAttribute) input.setAttribute('aria-invalid', 'true');
      });
      return algum;
    }

    function erroCampo(form, campo, msg) {
      const p = $(`[data-erro="${campo}"]`, form);
      if (p) p.textContent = msg;
      const input = form.elements[campo];
      if (input && input.setAttribute) { input.setAttribute('aria-invalid', 'true'); input.focus(); }
    }

    /** Centavos do campo em reais; null se vazio, NaN se inválido. */
    function centavos(input) {
      const texto = input.value.trim();
      if (!texto) return null;
      const v = F.parseMoeda(texto);
      return v === null ? NaN : v;
    }

    // ---------------- envio ----------------

    let salvando = false;

    /** Roda fn com o botão de enviar travado; erro de validação vai para os campos. */
    async function enviarForm(form, fn) {
      if (salvando) return;
      salvando = true;
      const botao = $('button[type="submit"]', form);
      if (botao) botao.disabled = true;
      try {
        await fn();
      } catch (e) {
        if (!mostrarErros(form, e)) toast(e.message || 'Não foi possível salvar.', true);
      } finally {
        salvando = false;
        if (botao) botao.disabled = false;
      }
    }

    /** Alguma janela aberta ou envio em andamento? (a atualização automática espera) */
    const ocupada = () => salvando || !!doc.querySelector('dialog[open]');

    // ---------------- cadastro rápido (o "+" dos seletores) ----------------

    const formCadastro = $('#form-cadastro');
    const TITULOS_CADASTRO = {
      fornecedores: 'Novo fornecedor',
      'centros-de-custo': 'Novo centro de custo',
      'contas-de-pagamento': 'Nova conta de pagamento'
    };
    const LISTAS_CADASTRO = {
      fornecedores: 'fornecedores',
      'centros-de-custo': 'centrosDeCusto',
      'contas-de-pagamento': 'contasDePagamento'
    };
    let alvoCadastro = null;

    function abrirCadastro(tipo, alvo) {
      const cadastros = op.cadastros ? op.cadastros() : null;
      if (!formCadastro || !cadastros) return;
      alvoCadastro = alvo;
      formCadastro.reset();
      limparErros(formCadastro);
      formCadastro.elements.cadastro.value = tipo;
      $('#dlg-cadastro-t').textContent = TITULOS_CADASTRO[tipo];
      $$('[data-so]', formCadastro).forEach((el) => { el.hidden = el.dataset.so !== tipo; });
      $('#cad-tipo').innerHTML = root.CPO.ui.opcoes(cadastros.tiposDeContaDePagamento, '', 'Escolha o tipo');
      $('#dlg-cadastro').showModal();
      formCadastro.elements.nome.focus();
    }

    if (formCadastro) {
      formCadastro.addEventListener('submit', (e) => {
        e.preventDefault();
        const f = formCadastro.elements;
        const tipo = f.cadastro.value;
        limparErros(formCadastro);
        if (!f.nome.value.trim()) { erroCampo(formCadastro, 'nome', 'Informe o nome.'); return; }
        const dados = { nome: f.nome.value.trim() };
        if (tipo === 'fornecedores') dados.documento = f.documento.value.trim();
        if (tipo === 'centros-de-custo') dados.codigo = f.codigo.value.trim();
        if (tipo === 'contas-de-pagamento') dados.tipo = f.tipo.value;
        enviarForm(formCadastro, async () => {
          const novo = await api.enviar(`cadastros/${tipo}`, dados);
          const lista = op.cadastros()[LISTAS_CADASTRO[tipo]];
          lista.push({ id: novo.id, nome: novo.rotulo });
          lista.sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR', { sensitivity: 'base' }));
          const select = alvoCadastro ? doc.getElementById(alvoCadastro) : null;
          if (select) {
            const opt = doc.createElement('option');
            opt.value = novo.id;
            opt.textContent = novo.rotulo;
            select.appendChild(opt);
            select.value = String(novo.id);
            select.dispatchEvent(new Event('change', { bubbles: true }));
          }
          $('#dlg-cadastro').close();
          toast(`${novo.rotulo} cadastrado`);
        });
      });
    }

    // ---------------- cliques e campos que valem em toda tela ----------------

    doc.addEventListener('click', (e) => {
      const fechar = e.target.closest('[data-fechar]');
      if (fechar) { fechar.closest('dialog').close(); return; }

      // clique no fundo escuro fecha a folha (a confirmação pede uma resposta)
      if (e.target.tagName === 'DIALOG' && e.target.id !== 'dlg-confirmar') {
        const r = e.target.getBoundingClientRect();
        const dentro = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
        if (!dentro) e.target.close();
        return;
      }

      const btn = e.target.closest('[data-acao]');
      if (!btn) return;
      if (btn.dataset.acao === 'abrir-menu') $('#dlg-menu').showModal();
      if (btn.dataset.acao === 'cadastro-rapido') abrirCadastro(btn.dataset.tipo, btn.dataset.alvo);
    });

    // reais: "1234,5" vira "1.234,50" ao sair do campo
    doc.addEventListener('focusout', (e) => {
      const input = e.target;
      if (!input.matches || !input.matches('[data-moeda]')) return;
      const v = F.parseMoeda(input.value);
      if (v !== null && !Number.isNaN(v)) input.value = F.numero(v);
    });

    return { $, $$, toast, confirmar, limparErros, mostrarErros, erroCampo, centavos, enviarForm, ocupada, abrirCadastro };
  }

  root.CPO = root.CPO || {};
  root.CPO.tela = { iniciar };
})(window);
