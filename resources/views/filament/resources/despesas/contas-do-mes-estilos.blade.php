<style>
    /* Cabeçalho: título, mês no meio, botões à direita */
    .cpo-topo { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1rem; }
    .cpo-topo-titulo { margin: 0; flex: 1 0 auto; }
    .cpo-mes { flex: 0 0 auto; }
    .cpo-topo-acoes { flex: 0 1 auto; display: flex; }
    .cpo-topo-acoes .fi-btn { white-space: nowrap; }

    .cpo-mes { flex: 0 0 auto; }
    .cpo-topo-acoes { flex: 1 1 0; display: flex; justify-content: flex-end; }
    .cpo-topo-acoes .fi-ac { flex-wrap: nowrap; }
    @media (max-width: 80rem) {
        .cpo-topo-titulo { flex-basis: 100%; }
        .cpo-topo-acoes { flex: 1 1 auto; }
    }
    @media (max-width: 48rem) {
        .cpo-topo-acoes { justify-content: flex-start; }
        .cpo-topo-acoes .fi-ac { flex-wrap: wrap; }
    }

    .cpo-mes { position: relative; display: flex; align-items: center; gap: .25rem; border: 1px solid var(--gray-200); border-radius: .75rem; padding: .25rem; background: #fff; }
    .dark .cpo-mes { border-color: rgb(255 255 255 / .1); background: rgb(255 255 255 / .03); }
    .cpo-mes-seta { display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; border-radius: .5rem; color: var(--gray-500); }
    .cpo-mes-seta:hover { background: var(--gray-100); color: var(--gray-900); }
    .dark .cpo-mes-seta:hover { background: rgb(255 255 255 / .08); color: #fff; }
    .cpo-mes-atual { display: inline-flex; align-items: center; gap: .5rem; padding: .25rem .75rem; border-radius: .5rem; font-weight: 600; color: var(--gray-950); min-width: 11rem; justify-content: center; }
    .cpo-mes-atual:hover { background: var(--gray-100); }
    .dark .cpo-mes-atual { color: #fff; }
    .dark .cpo-mes-atual:hover { background: rgb(255 255 255 / .08); }
    .cpo-mes-seletor { position: absolute; top: calc(100% + .5rem); left: 50%; transform: translateX(-50%); z-index: 30; width: 17rem; padding: .75rem; border-radius: .75rem; border: 1px solid var(--gray-200); background: #fff; box-shadow: 0 10px 30px rgb(0 0 0 / .12); }
    .dark .cpo-mes-seletor { border-color: rgb(255 255 255 / .1); background: var(--gray-900); }
    .cpo-mes-ano { display: flex; align-items: center; justify-content: space-between; margin-bottom: .5rem; color: var(--gray-950); }
    .dark .cpo-mes-ano { color: #fff; }
    .cpo-mes-grade { display: grid; grid-template-columns: repeat(3, 1fr); gap: .25rem; }
    .cpo-mes-grade button { padding: .4rem 0; border-radius: .5rem; font-size: .875rem; color: var(--gray-700); }
    .dark .cpo-mes-grade button { color: var(--gray-300); }
    .cpo-mes-grade button:hover { background: var(--gray-100); }
    .dark .cpo-mes-grade button:hover { background: rgb(255 255 255 / .08); }
    .cpo-mes-grade button.cpo-mes-escolhido { background: var(--primary-600); color: #fff; }
    .cpo-mes-hoje { display: block; width: 100%; margin-top: .5rem; padding: .4rem 0; border-radius: .5rem; font-size: .8125rem; color: var(--primary-600); }
    .dark .cpo-mes-hoje { color: var(--primary-400); }
    .cpo-mes-hoje:hover { background: var(--gray-100); }
    .dark .cpo-mes-hoje:hover { background: rgb(255 255 255 / .08); }

    .cpo-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .cpo-icone { width: 1.25rem; height: 1.25rem; }
    .cpo-icone-pequeno { width: 1rem; height: 1rem; }

    /* Números */
    .cpo-numero, .cpo-valor { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; }
    .cpo-verde { color: var(--success-600); }
    .dark .cpo-verde { color: var(--success-400); }
    .cpo-amarelo { color: var(--warning-600); }
    .dark .cpo-amarelo { color: var(--warning-400); }
    .cpo-vermelho { color: var(--danger-600); }
    .dark .cpo-vermelho { color: var(--danger-400); }
    .cpo-nowrap { white-space: nowrap; }
    .cpo-direita { text-align: end; }

    .cpo-controle { display: flex; flex-direction: column; gap: 1.25rem; }

    /* Cartões de resumo */
    .cpo-cartoes { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); }
    @media (min-width: 80rem) { .cpo-cartoes { grid-template-columns: 1.6fr repeat(4, minmax(0, 1fr)); } }
    .cpo-cartao { display: flex; flex-direction: column; gap: .35rem; padding: 1rem 1.25rem; border-radius: .875rem; border: 1px solid var(--gray-200); background: #fff; min-width: 0; }
    .dark .cpo-cartao { border-color: rgb(255 255 255 / .1); background: rgb(255 255 255 / .03); }
    .cpo-cartao-grande { grid-column: 1 / -1; }
    @media (min-width: 80rem) { .cpo-cartao-grande { grid-column: auto; } }
    .cpo-rotulo { font-size: .6875rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--gray-500); }
    .cpo-valor { font-size: 1.125rem; font-weight: 700; color: var(--gray-950); line-height: 1.2; white-space: nowrap; }
    .dark .cpo-valor { color: #fff; }
    .cpo-valor.cpo-verde { color: var(--success-600); }
    .dark .cpo-valor.cpo-verde { color: var(--success-400); }
    .cpo-valor.cpo-amarelo { color: var(--warning-600); }
    .dark .cpo-valor.cpo-amarelo { color: var(--warning-400); }
    .cpo-valor-grande { font-size: 2rem; }
    .cpo-detalhe { font-size: .8125rem; color: var(--gray-500); }
    .dark .cpo-detalhe { color: var(--gray-400); }
    .cpo-detalhe.cpo-vermelho { color: var(--danger-600); }
    .dark .cpo-detalhe.cpo-vermelho { color: var(--danger-400); }

    .cpo-barra { height: .5rem; border-radius: 999px; background: var(--gray-100); overflow: hidden; }
    .dark .cpo-barra { background: rgb(255 255 255 / .08); }
    .cpo-barra > span { display: block; height: 100%; border-radius: 999px; background: var(--success-500); transition: width .3s; }
    .cpo-barra-fina { height: .25rem; margin: 0 1.25rem; }

    .cpo-alerta { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border-radius: .75rem; border: 1px solid var(--danger-200); background: var(--danger-50); color: var(--danger-700); font-size: .875rem; }
    .dark .cpo-alerta { border-color: rgb(239 68 68 / .3); background: rgb(239 68 68 / .1); color: var(--danger-300); }
    .cpo-alerta-link { margin-inline-start: auto; font-weight: 600; white-space: nowrap; }

    /* Título da seção e abas */
    .cpo-titulo-secao { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-top: .5rem; }
    .cpo-titulo-secao h2 { font-size: 1.125rem; font-weight: 700; color: var(--gray-950); }
    .dark .cpo-titulo-secao h2 { color: #fff; }
    .cpo-titulo-acoes { display: flex; flex-wrap: wrap; gap: .5rem; }
    .cpo-botao { display: inline-flex; align-items: center; gap: .35rem; padding: .375rem .75rem; border-radius: .5rem; border: 1px solid var(--gray-200); font-size: .8125rem; font-weight: 600; color: var(--gray-700); background: #fff; }
    .cpo-botao:hover { background: var(--gray-50); }
    .dark .cpo-botao { border-color: rgb(255 255 255 / .1); color: var(--gray-200); background: rgb(255 255 255 / .03); }
    .dark .cpo-botao:hover { background: rgb(255 255 255 / .08); }

    .cpo-abas { display: flex; flex-wrap: wrap; gap: .5rem; }
    .cpo-aba { display: inline-flex; align-items: center; gap: .5rem; padding: .375rem .875rem; border-radius: 999px; border: 1px solid var(--gray-200); font-size: .875rem; font-weight: 500; color: var(--gray-600); background: #fff; }
    .cpo-aba:hover { background: var(--gray-50); }
    .dark .cpo-aba { border-color: rgb(255 255 255 / .1); color: var(--gray-300); background: transparent; }
    .dark .cpo-aba:hover { background: rgb(255 255 255 / .06); }
    .cpo-aba-qtd { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .75rem; padding: 0 .4rem; border-radius: 999px; background: var(--gray-100); color: var(--gray-600); }
    .dark .cpo-aba-qtd { background: rgb(255 255 255 / .08); color: var(--gray-300); }
    .cpo-aba-perigo .cpo-aba-qtd { background: var(--danger-100); color: var(--danger-700); }
    .dark .cpo-aba-perigo .cpo-aba-qtd { background: rgb(239 68 68 / .2); color: var(--danger-300); }
    .cpo-aba-ativa, .dark .cpo-aba-ativa { background: var(--gray-950); border-color: var(--gray-950); color: #fff; }
    .cpo-aba-ativa:hover { background: var(--gray-800); }
    .cpo-aba-ativa .cpo-aba-qtd { background: rgb(255 255 255 / .2); color: #fff; }
    .dark .cpo-aba-ativa { background: #fff; border-color: #fff; color: var(--gray-950); }
    .dark .cpo-aba-ativa:hover { background: var(--gray-200); }
    .dark .cpo-aba-ativa .cpo-aba-qtd { background: var(--gray-200); color: var(--gray-900); }

    /* Grupos */
    .cpo-grupo { border-radius: .875rem; border: 1px solid var(--gray-200); background: #fff; overflow: hidden; }
    .dark .cpo-grupo { border-color: rgb(255 255 255 / .1); background: rgb(255 255 255 / .03); }
    .cpo-grupo-topo { display: flex; align-items: center; gap: .75rem; width: 100%; padding: 1rem 1.25rem .75rem; text-align: start; }
    .cpo-quadrado { width: .875rem; height: .875rem; border-radius: .25rem; flex-shrink: 0; }
    .cpo-grupo-nome { font-size: .8125rem; font-weight: 700; letter-spacing: .06em; color: var(--gray-950); }
    .dark .cpo-grupo-nome { color: #fff; }
    .cpo-grupo-qtd { font-size: .75rem; color: var(--gray-500); }
    .cpo-grupo-total { margin-inline-start: auto; font-weight: 700; color: var(--gray-950); }
    .dark .cpo-grupo-total { color: #fff; }
    .cpo-seta-grupo { color: var(--gray-400); transition: transform .2s; }
    .cpo-seta-fechada { transform: rotate(-90deg); }
    .cpo-grupo-resumo { padding: .5rem 1.25rem .75rem; font-size: .8125rem; color: var(--gray-500); }
    .dark .cpo-grupo-resumo { color: var(--gray-400); }

    .cpo-rolagem { overflow-x: auto; }
    .cpo-contas { width: 100%; min-width: 52rem; table-layout: fixed; border-collapse: collapse; font-size: .875rem; }
    .cpo-largura-selecao { width: 2.75rem; }
    .cpo-largura-circulo { width: 3.25rem; }
    .cpo-largura-data { width: 8rem; }
    .cpo-largura-tipo { width: 7rem; }
    .cpo-largura-status { width: 9rem; }
    .cpo-largura-valor { width: 9.5rem; }
    .cpo-largura-acoes { width: 6rem; }
    .cpo-contas th { padding: .5rem .75rem; text-align: start; font-size: .6875rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--gray-500); border-top: 1px solid var(--gray-100); border-bottom: 1px solid var(--gray-100); white-space: nowrap; }
    .dark .cpo-contas th { border-color: rgb(255 255 255 / .06); }
    .cpo-contas th.cpo-direita { text-align: end; }
    .cpo-contas td { padding: .625rem .75rem; border-bottom: 1px solid var(--gray-100); color: var(--gray-700); vertical-align: middle; }
    .dark .cpo-contas td { border-color: rgb(255 255 255 / .05); color: var(--gray-300); }
    .cpo-contas tbody tr:hover td { background: var(--gray-50); }
    .dark .cpo-contas tbody tr:hover td { background: rgb(255 255 255 / .03); }
    /* Cards das subcategorias, dentro do card da categoria de cima (em qualquer nível) */
    .cpo-grupo-filhos { display: grid; gap: .75rem; padding: 1rem 1.25rem 1.25rem; }
    .cpo-rolagem + .cpo-grupo-filhos { border-top: 1px solid var(--gray-100); }
    .dark .cpo-rolagem + .cpo-grupo-filhos { border-color: rgb(255 255 255 / .06); }
    .cpo-grupo-dentro { border-radius: .75rem; box-shadow: 0 1px 2px rgb(0 0 0 / .04); }
    .cpo-grupo-dentro .cpo-grupo-topo { padding: .875rem 1rem .625rem; }
    .cpo-grupo-dentro .cpo-grupo-resumo { padding: .375rem 1rem .625rem; }
    .cpo-grupo-dentro .cpo-grupo-filhos { padding: .875rem 1rem 1rem; }
    .cpo-grupo-dentro .cpo-grupo-rodape { padding: .625rem 1rem; }
    .cpo-grupo-dentro .cpo-barra-fina { margin: 0 1rem; }
    .cpo-grupo-rodape { display: flex; justify-content: space-between; gap: 1rem; padding: .75rem 1.25rem; border-top: 1px solid var(--gray-100); font-weight: 600; color: var(--gray-950); }
    .dark .cpo-grupo-rodape { border-color: rgb(255 255 255 / .06); color: #fff; }
    .cpo-contas tfoot td { border-bottom: 0; font-weight: 600; color: var(--gray-950); padding-block: .75rem; }
    .dark .cpo-contas tfoot td { color: #fff; }
    .cpo-col-circulo { padding-inline-start: 1.25rem !important; }
    .cpo-col-selecao { padding-inline: 1.25rem 0 !important; }
    .cpo-col-selecao + .cpo-col-circulo { padding-inline-start: .5rem !important; }

    .cpo-caixa {
        width: 1rem;
        height: 1rem;
        border-radius: .25rem;
        border: 1px solid var(--gray-300);
        accent-color: var(--gray-950);
        cursor: pointer;
        vertical-align: middle;
    }

    .dark .cpo-caixa {
        border-color: rgb(255 255 255 / .25);
        accent-color: #fff;
    }

    .cpo-selecao {
        position: sticky;
        bottom: 1rem;
        z-index: 10;
        margin-top: 1rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: .625rem .625rem .625rem 1.25rem;
        border-radius: 999px;
        background: var(--gray-950);
        color: #fff;
        box-shadow: 0 10px 30px rgb(0 0 0 / .18);
    }

    .dark .cpo-selecao {
        background: #fff;
        color: var(--gray-950);
    }

    .cpo-selecao-texto { font-size: .875rem; }

    .cpo-selecao-acoes {
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    .cpo-botao-escuro {
        background: transparent;
        color: inherit;
        border-color: rgb(255 255 255 / .25);
    }

    .cpo-botao-escuro:hover { background: rgb(255 255 255 / .1); }
    .dark .cpo-botao-escuro { background: transparent; color: inherit; border-color: var(--gray-300); }
    .dark .cpo-botao-escuro:hover { background: var(--gray-100); }
    .cpo-col-acoes { white-space: nowrap; text-align: end; padding-inline-end: 1.25rem !important; }
    .cpo-col-conta { overflow: hidden; }
    .cpo-conta, .cpo-conta-detalhe { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cpo-conta { display: block; font-weight: 600; color: var(--gray-950); }
    .cpo-conta:hover { text-decoration: underline; }
    .dark .cpo-conta { color: #fff; }
    .cpo-conta-detalhe { display: block; font-size: .75rem; color: var(--gray-500); }
    .cpo-tipo { color: var(--gray-500) !important; }
    .cpo-valor-linha { font-weight: 600; color: var(--gray-950) !important; }
    .dark .cpo-valor-linha { color: #fff !important; }
    .cpo-linha-paga .cpo-conta, .cpo-linha-paga .cpo-valor-linha { color: var(--gray-500) !important; }

    .cpo-circulo { display: inline-flex; align-items: center; justify-content: center; width: 1.375rem; height: 1.375rem; border-radius: 999px; border: 2px solid var(--gray-300); color: transparent; }
    .dark .cpo-circulo { border-color: var(--gray-600); }
    .cpo-circulo-pagar { cursor: pointer; }
    .cpo-circulo-pagar:hover, .cpo-circulo-pagar:focus-visible { border-color: var(--success-500); color: var(--success-500); }
    .cpo-circulo-pago, .dark .cpo-circulo-pago { border-color: var(--success-500); background: var(--success-500); color: #fff; }
    .cpo-circulo-bloqueado { border-style: dashed; opacity: .6; cursor: help; }

    .cpo-etiqueta { display: inline-block; padding: .125rem .5rem; border-radius: .375rem; font-size: .6875rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap; }
    .cpo-etiqueta-paga { background: var(--success-100); color: var(--success-700); }
    .cpo-etiqueta-pendente { background: var(--warning-100); color: var(--warning-700); }
    .cpo-etiqueta-atrasada, .cpo-etiqueta-recusada { background: var(--danger-100); color: var(--danger-700); }
    .cpo-etiqueta-aprovacao { background: var(--info-100); color: var(--info-700); }
    .cpo-etiqueta-sem-valor { background: var(--gray-100); color: var(--gray-700); }
    .dark .cpo-etiqueta-paga { background: rgb(16 185 129 / .15); color: var(--success-400); }
    .dark .cpo-etiqueta-pendente { background: rgb(245 158 11 / .15); color: var(--warning-400); }
    .dark .cpo-etiqueta-atrasada, .dark .cpo-etiqueta-recusada { background: rgb(239 68 68 / .15); color: var(--danger-400); }
    .dark .cpo-etiqueta-aprovacao { background: rgb(14 165 233 / .15); color: var(--info-400); }
    .dark .cpo-etiqueta-sem-valor { background: rgb(255 255 255 / .08); color: var(--gray-300); }

    .cpo-icone-botao { display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; border-radius: .5rem; color: var(--gray-400); }
    .cpo-icone-botao:hover { background: var(--gray-100); color: var(--gray-700); }
    .dark .cpo-icone-botao:hover { background: rgb(255 255 255 / .08); color: #fff; }
    .cpo-icone-perigo:hover, .dark .cpo-icone-perigo:hover { color: var(--danger-600); }

    .cpo-vazio { display: flex; flex-direction: column; align-items: center; gap: .75rem; padding: 3rem 1rem; border-radius: .875rem; border: 1px dashed var(--gray-300); color: var(--gray-500); text-align: center; }
    .dark .cpo-vazio { border-color: rgb(255 255 255 / .15); color: var(--gray-400); }
    .cpo-icone-vazio { width: 2.5rem; height: 2.5rem; color: var(--gray-400); }
</style>
