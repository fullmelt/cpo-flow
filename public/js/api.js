/**
 * CPO Flow — conversa com o Laravel (rotas /dados/*), com a sessão do login e
 * o token CSRF da página. Sem token de API separado.
 *
 * get(caminho) e enviar(caminho, dados) devolvem o JSON da resposta. `dados`
 * pode ser objeto (vai como JSON) ou FormData (anexos e comprovantes).
 * Erro: lança Error com a primeira mensagem de validação, ou a da regra de
 * negócio (OperacaoInvalida vira 422 com { message }).
 */
(function (root) {
  'use strict';

  function criarApi(base, opcoes) {
    const op = opcoes || {};
    const csrfMeta = root.document.querySelector('meta[name="csrf-token"]');
    const csrf = csrfMeta ? csrfMeta.content : '';

    function primeiroErro(json, status) {
      if (json && json.errors) {
        const lista = Object.values(json.errors)[0];
        if (lista && lista[0]) return { msg: lista[0], campos: json.errors };
      }
      if (status === 403) return { msg: 'Seu perfil não permite fazer isso.' };
      if (status === 404) return { msg: 'Registro não encontrado. Recarregue a página.' };
      if (status === 413) return { msg: 'Arquivo grande demais.' };
      if (json && json.message && status < 500) return { msg: json.message };
      return { msg: 'Não foi possível salvar agora. Tente de novo.' };
    }

    async function req(metodo, caminho, dados) {
      const formData = typeof FormData !== 'undefined' && dados instanceof FormData;
      const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf
      };
      if (dados && !formData) headers['Content-Type'] = 'application/json';
      let resp;
      try {
        resp = await fetch(base + caminho, {
          method: metodo,
          credentials: 'same-origin',
          headers,
          body: dados ? (formData ? dados : JSON.stringify(dados)) : undefined
        });
      } catch (e) {
        throw new Error('Sem conexão com o servidor. Confira a internet e tente de novo.');
      }
      if (resp.status === 401 || resp.status === 419) {
        if (op.login) root.location.href = op.login;
        throw new Error('Sua sessão expirou. Entre de novo.');
      }
      const json = resp.status === 204 ? {} : await resp.json().catch(() => ({}));
      if (!resp.ok) {
        const erro = primeiroErro(json, resp.status);
        const e = new Error(erro.msg);
        e.campos = erro.campos || null;
        throw e;
      }
      return json;
    }

    return {
      get: (caminho) => req('GET', caminho),
      enviar: (caminho, dados) => req('POST', caminho, dados || {})
    };
  }

  root.CPO = root.CPO || {};
  root.CPO.api = { criarApi };
})(window);
