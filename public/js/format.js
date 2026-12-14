/**
 * CPO Flow — formatação e utilitários de data/moeda.
 *
 * Convenção: todo valor monetário é armazenado em CENTAVOS (inteiro).
 * R$ 1.071,00 => 107100. Isso evita erros de ponto flutuante e
 * mantém os dados independentes da formatação textual.
 */
(function (root) {
  'use strict';

  const MESES = [
    'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
  ];
  const MESES_CURTOS = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

  const fmtMoeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  const fmtNumero = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const pad = (n) => String(n).padStart(2, '0');

  /** 107100 -> "R$ 1.071,00" */
  function moeda(centavos) {
    return fmtMoeda.format((Number(centavos) || 0) / 100);
  }

  /** 107100 -> "1.071,00" (para preencher campos de formulário) */
  function numero(centavos) {
    return fmtNumero.format((Number(centavos) || 0) / 100);
  }

  /**
   * Converte o texto digitado em centavos.
   * Aceita "1.071,00", "1071,00", "1071.00", "1071", "R$ 21,90".
   * Retorna null para vazio e NaN para entrada inválida.
   */
  function parseMoeda(texto) {
    let s = String(texto == null ? '' : texto).trim().replace(/R\$/gi, '').replace(/\s/g, '');
    if (s === '') return null;
    if (!/^\d[\d.,]*$/.test(s)) return NaN;
    if (s.includes(',')) {
      if ((s.match(/,/g) || []).length > 1) return NaN;
      if (!/,\d{1,2}$/.test(s) && !/,$/.test(s)) return NaN;
      s = s.replace(/\./g, '').replace(',', '.');
    } else if ((s.match(/\./g) || []).length > 1) {
      s = s.replace(/\./g, ''); // 1.071.000
    } else if (/\.\d{3}$/.test(s)) {
      s = s.replace('.', ''); // 1.071 (milhar)
    } else if (/\.\d{3,}$/.test(s)) {
      return NaN;
    }
    const n = Number(s);
    if (!Number.isFinite(n)) return NaN;
    return Math.round(n * 100);
  }

  /** Data local de hoje em ISO (AAAA-MM-DD). */
  function isoHoje(agora) {
    const d = agora || new Date();
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  }

  /** "2026-10-08" -> "08/10/2026" */
  function data(iso) {
    if (!iso) return '';
    const [a, m, d] = iso.split('-');
    return `${d}/${m}/${a}`;
  }

  /** "2026-10-08" -> "08/10" */
  function diaMes(iso) {
    if (!iso) return '';
    const [, m, d] = iso.split('-');
    return `${d}/${m}`;
  }

  function dataValida(iso) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(iso || ''))) return false;
    const [a, m, d] = iso.split('-').map(Number);
    const dt = new Date(a, m - 1, d);
    return dt.getFullYear() === a && dt.getMonth() === m - 1 && dt.getDate() === d;
  }

  // ---------- Competência (mês de referência, "AAAA-MM") ----------

  function competenciaDe(iso) { return String(iso).slice(0, 7); }

  function competenciaHoje() { return competenciaDe(isoHoje()); }

  function somarMeses(comp, n) {
    const [a, m] = comp.split('-').map(Number);
    const total = a * 12 + (m - 1) + n;
    return `${Math.floor(total / 12)}-${pad((total % 12) + 1)}`;
  }

  function diferencaMeses(de, ate) {
    const [a1, m1] = de.split('-').map(Number);
    const [a2, m2] = ate.split('-').map(Number);
    return (a2 * 12 + m2) - (a1 * 12 + m1);
  }

  function ultimoDia(comp) {
    const [a, m] = comp.split('-').map(Number);
    return new Date(a, m, 0).getDate();
  }

  /** Monta uma data dentro da competência, ajustando o dia ao fim do mês (31 -> 30, 28...). */
  function dataNaCompetencia(comp, dia) {
    return `${comp}-${pad(Math.min(Math.max(1, dia), ultimoDia(comp)))}`;
  }

  /** Soma meses a uma data, preservando o dia quando possível. */
  function somarMesesData(iso, n) {
    const comp = somarMeses(competenciaDe(iso), n);
    return dataNaCompetencia(comp, Number(iso.slice(8, 10)));
  }

  function somarDias(iso, n) {
    const [a, m, d] = iso.split('-').map(Number);
    return isoHoje(new Date(a, m - 1, d + n));
  }

  /** "2026-10" -> "Outubro de 2026" */
  function nomeCompetencia(comp) {
    const [a, m] = comp.split('-').map(Number);
    return `${MESES[m - 1]} de ${a}`;
  }

  function nomeCompetenciaCurto(comp) {
    const [a, m] = comp.split('-').map(Number);
    return `${MESES[m - 1]} ${a}`;
  }

  /** "2026-12" → "12/2026" */
  function mesAno(comp) {
    const [a, m] = String(comp).split('-');
    return `${m}/${a}`;
  }

  /** Para buscar sem diferenciar acento e maiúscula. */
  function normalizar(texto) {
    return String(texto == null ? '' : texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
  }

  const api = {
    mesAno, normalizar,
    MESES, MESES_CURTOS, moeda, numero, parseMoeda, isoHoje, data, diaMes, dataValida,
    competenciaDe, competenciaHoje, somarMeses, diferencaMeses, ultimoDia,
    dataNaCompetencia, somarMesesData, somarDias, nomeCompetencia, nomeCompetenciaCurto
  };

  root.CPO = root.CPO || {};
  root.CPO.fmt = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
