/**
 * CPO Flow — tela de usuários (resources/views/telas/usuarios.blade.php).
 * Criar, editar, desativar e redefinir o 2FA. Ninguém é excluído, e a pessoa
 * não muda o próprio perfil nem se desativa (o servidor também ignora).
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const F = root.CPO.fmt;
  const UI = root.CPO.ui;

  const app = doc.getElementById('app');
  const api = root.CPO.api.criarApi(app.dataset.api, { login: app.dataset.login });
  const T = root.CPO.tela.iniciar({ api });
  const { $, $$, toast, confirmar, limparErros, erroCampo, enviarForm } = T;

  const tela = { usuarios: [], perfis: [], filtro: 'ativos', perfil: '', busca: '', carregado: false };
  const usuario = (id) => tela.usuarios.find((u) => String(u.id) === String(id));

  async function carregar() {
    const dados = await api.get('usuarios');
    tela.usuarios = dados.usuarios;
    tela.perfis = dados.perfis;
    tela.carregado = true;
    const sel = $('#f-perfil');
    const atual = sel.value;
    sel.innerHTML = UI.opcoes(tela.perfis.map((p) => ({ id: p.id, nome: p.id })), atual, 'Todos');
    render();
  }

  // ---------------- lista ----------------

  const FILTROS = {
    ativos: (u) => u.ativo,
    inativos: (u) => !u.ativo,
    todos: () => true
  };

  function linha(u) {
    const selos = [
      u.eu ? '<span class="selo selo-texto selo-aprovacao">Você</span>' : '',
      u.ativo ? '' : '<span class="selo selo-inativo">Desativado</span>',
      u.doisFatores ? '' : '<span class="selo selo-pendente" title="Será pedido no próximo acesso">2FA pendente</span>'
    ].join('');
    const corpo = `
      <span class="item-nome"><span>${UI.esc(u.nome)}</span>${selos}</span>
      <small>${UI.esc(u.email)} · ${UI.esc(u.perfil || 'Sem perfil')}</small>`;
    return `
      <li class="item${u.ativo ? '' : ' inativo'}" data-id="${u.id}">
        <button type="button" class="item-corpo" data-acao="editar" data-id="${u.id}" aria-label="Editar ${UI.esc(u.nome)}">${corpo}</button>
        <span class="item-uso">${u.ultimoAcesso ? `Último acesso<br>${UI.esc(u.ultimoAcesso)}` : 'Nunca acessou'}</span>
      </li>`;
  }

  function render() {
    $$('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === tela.filtro)));
    const doPerfil = tela.usuarios.filter((u) => !tela.perfil || u.perfil === tela.perfil);
    Object.keys(FILTROS).forEach((f) => {
      const el = $(`[data-cont="${f}"]`);
      if (el) el.textContent = tela.carregado ? doPerfil.filter(FILTROS[f]).length : '';
    });
    if (!tela.carregado) return;

    const termo = F.normalizar(tela.busca);
    const visiveis = doPerfil
      .filter(FILTROS[tela.filtro])
      .filter((u) => !termo || F.normalizar(`${u.nome} ${u.email} ${u.perfil || ''}`).includes(termo));
    const lista = $('#lista');
    if (!visiveis.length) {
      const vazio = termo || tela.perfil
        ? 'Ninguém encontrado com essa busca.'
        : (tela.filtro === 'inativos' ? 'Nenhum usuário desativado.' : 'Nenhum usuário.');
      lista.innerHTML = `<li class="vazio">${UI.esc(vazio)}</li>`;
      return;
    }
    lista.innerHTML = visiveis.map(linha).join('');
  }

  // ---------------- criar / editar ----------------

  const form = $('#form-usuario');
  let editando = null;

  function escolhasDePerfil(atual, travado) {
    return tela.perfis.map((p, i) => {
      const [nome, ...resto] = p.nome.split(': ');
      const descricao = resto.join(': ');
      return `
        <label class="escolha">
          <input type="radio" name="perfil" value="${UI.esc(p.id)}" ${p.id === atual ? 'checked' : ''} ${travado ? 'disabled' : ''} ${i === 0 ? 'id="usu-perfil-0"' : ''}>
          <span><strong>${UI.esc(nome)}</strong>${descricao ? `<small>${UI.esc(descricao)}</small>` : ''}</span>
        </label>`;
    }).join('');
  }

  function mostrarSenha(mostrar) {
    const botao = $('[data-acao="mostrar-senha"]', form);
    form.elements.senha.type = mostrar ? 'text' : 'password';
    botao.setAttribute('aria-pressed', String(mostrar));
    botao.textContent = mostrar ? 'Esconder' : 'Mostrar';
  }

  function abrir(id) {
    editando = id ? usuario(id) : null;
    const u = editando || {};
    const proprio = !!u.eu;
    form.reset();
    limparErros(form);
    mostrarSenha(false);
    const f = form.elements;
    $('#dlg-usuario-t').textContent = editando ? `Editar ${u.nome}` : 'Novo usuário';
    f.nome.value = u.nome || '';
    f.email.value = u.email || '';
    f.senha.value = '';
    $('#usu-senha-rotulo').textContent = editando ? 'Nova senha' : 'Senha inicial';
    $('#usu-senha-dica').textContent = editando
      ? 'Deixe em branco para manter a senha atual.'
      : 'Mínimo de 12 caracteres, com letras e números. Passe à pessoa por um canal seguro; no primeiro acesso ela configura o 2FA.';
    $('#usu-perfis').innerHTML = escolhasDePerfil(editando ? u.perfil : 'Consulta', proprio);
    $('#usu-perfil-dica').hidden = !proprio;
    f.ativo.checked = editando ? !!u.ativo : true;
    f.ativo.disabled = proprio;
    $('#usu-ativo-dica').textContent = proprio
      ? 'Você não desativa o seu próprio acesso.'
      : 'Desativar encerra a sessão da pessoa na próxima ação dela. O histórico é mantido.';
    const situacao = $('#usu-situacao');
    situacao.hidden = !editando;
    if (editando) {
      situacao.textContent = `${u.doisFatores ? '2FA configurado' : '2FA pendente: será pedido no próximo acesso'} · ${u.ultimoAcesso ? `último acesso em ${u.ultimoAcesso}` : 'nunca acessou'}.`;
    }
    $('[data-acao="redefinir-2fa"]', form).hidden = !(editando && u.doisFatores && !proprio);
    $('#dlg-usuario').showModal();
    f.nome.focus();
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = form.elements;
    limparErros(form);
    if (!f.nome.value.trim()) { erroCampo(form, 'nome', 'Informe o nome.'); return; }
    if (!f.email.value.trim()) { erroCampo(form, 'email', 'Informe o e-mail.'); return; }
    if (!editando && !f.senha.value) { erroCampo(form, 'senha', 'Informe a senha inicial.'); return; }
    const perfil = $('input[name="perfil"]:checked', form);
    if (!perfil) { $('[data-erro="perfil"]', form).textContent = 'Escolha o perfil.'; return; }
    const dados = {
      nome: f.nome.value.trim(),
      email: f.email.value.trim(),
      senha: f.senha.value || null,
      perfil: perfil.value,
      ativo: f.ativo.checked
    };
    enviarForm(form, async () => {
      const salvo = editando
        ? await api.enviar(`usuarios/${editando.id}`, dados)
        : await api.enviar('usuarios', dados);
      $('#dlg-usuario').close();
      toast(`${salvo.nome} ${editando ? 'salvo' : 'cadastrado'}`);
      await carregar();
    });
  });

  async function redefinirDoisFatores() {
    const alvo = editando;
    if (!alvo) return;
    const ok = await confirmar({
      titulo: `Redefinir o 2FA de ${alvo.nome}?`,
      texto: 'Use quando a pessoa perdeu o celular e os códigos de recuperação. No próximo acesso, ela entra com a senha e configura o aplicativo autenticador de novo.',
      ok: 'Redefinir',
      perigo: true
    });
    if (!ok) return;
    try {
      await api.enviar(`usuarios/${alvo.id}/redefinicao-2fa`);
      $('#dlg-usuario').close();
      toast('2FA redefinido');
      await carregar();
    } catch (e) {
      toast(e.message, true);
    }
  }

  // ---------------- cliques ----------------

  doc.addEventListener('click', (e) => {
    const filtroBtn = e.target.closest('[data-filtro]');
    if (filtroBtn) { tela.filtro = filtroBtn.dataset.filtro; render(); return; }

    const btn = e.target.closest('[data-acao]');
    if (!btn) return;
    switch (btn.dataset.acao) {
      case 'novo': abrir(null); break;
      case 'editar': abrir(btn.dataset.id); break;
      case 'mostrar-senha': mostrarSenha(form.elements.senha.type === 'password'); break;
      case 'redefinir-2fa': redefinirDoisFatores(); break;
      default: break;
    }
  });

  $('#busca').addEventListener('input', (e) => { tela.busca = e.target.value; render(); });
  $('#f-perfil').addEventListener('change', (e) => { tela.perfil = e.target.value; render(); });

  doc.addEventListener('visibilitychange', () => {
    if (!doc.hidden && tela.carregado && !T.ocupada()) carregar().catch(() => {});
  });

  // ---------------- início ----------------

  render();
  carregar().catch((e) => {
    $('#lista').innerHTML = `<li class="vazio">${UI.esc(e.message || 'Não foi possível carregar.')}</li>`;
  });
})(window);
