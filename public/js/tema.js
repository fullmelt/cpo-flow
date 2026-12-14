/**
 * CPO Flow — tema claro / escuro (mesmo do Sobrou).
 *
 * A escolha fica no navegador (localStorage "cpo:tema": "claro" | "escuro";
 * sem nada = automático, segue o aparelho). O CSS já tem os dois temas:
 * :root[data-theme="light"|"dark"] força um deles.
 *
 * Este arquivo é carregado no <head>, antes do CSS, para a página já abrir
 * na cor certa (sem piscar). Botões:
 *  - [data-acao="alternar-tema"]: alterna entre claro e escuro;
 *  - input[name="tema"] (automatico | claro | escuro): escolha explícita.
 */
(function (root) {
  'use strict';

  const doc = root.document;
  const CHAVE = 'cpo:tema';
  const COR_BARRA = { claro: '#F2F5F8', escuro: '#0C1014' };
  const escuroNoAparelho = root.matchMedia ? root.matchMedia('(prefers-color-scheme: dark)') : null;

  function escolhido() {
    try {
      const v = root.localStorage.getItem(CHAVE);
      return v === 'claro' || v === 'escuro' ? v : 'automatico';
    } catch (e) { return 'automatico'; }
  }

  /** Tema que está valendo agora (o automático vira claro ou escuro). */
  function efetivo() {
    const t = escolhido();
    if (t !== 'automatico') return t;
    return escuroNoAparelho && escuroNoAparelho.matches ? 'escuro' : 'claro';
  }

  function aplicar() {
    const t = escolhido();
    const el = doc.documentElement;
    if (t === 'automatico') el.removeAttribute('data-theme');
    else el.setAttribute('data-theme', t === 'escuro' ? 'dark' : 'light');

    const meta = doc.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', COR_BARRA[efetivo()]);

    const atual = efetivo();
    doc.querySelectorAll('[data-acao="alternar-tema"]').forEach((btn) => {
      btn.setAttribute('aria-label', atual === 'escuro' ? 'Usar tema claro' : 'Usar tema escuro');
      btn.setAttribute('title', atual === 'escuro' ? 'Tema claro' : 'Tema escuro');
    });
    doc.querySelectorAll('input[name="tema"]').forEach((input) => { input.checked = input.value === t; });
  }

  function escolher(tema) {
    try {
      if (tema === 'automatico') root.localStorage.removeItem(CHAVE);
      else root.localStorage.setItem(CHAVE, tema);
    } catch (e) { /* navegador sem localStorage: segue o aparelho */ }
    aplicar();
  }

  aplicar(); // já no <head>, antes de desenhar a página
  doc.addEventListener('DOMContentLoaded', aplicar);
  if (escuroNoAparelho && escuroNoAparelho.addEventListener) escuroNoAparelho.addEventListener('change', aplicar);

  doc.addEventListener('click', (e) => {
    if (e.target.closest('[data-acao="alternar-tema"]')) escolher(efetivo() === 'escuro' ? 'claro' : 'escuro');
  });
  doc.addEventListener('change', (e) => {
    if (e.target.matches('input[name="tema"]')) escolher(e.target.value);
  });

  // outra aba mudou o tema
  root.addEventListener('storage', (e) => { if (e.key === CHAVE) aplicar(); });
})(window);
