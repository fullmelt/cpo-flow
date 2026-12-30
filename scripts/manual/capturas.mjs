import { execSync } from 'node:child_process';
// Lista das capturas do manual, na ordem em que são tiradas. Cada item: [título, async (ferramentas) => {...}].
// O nome do arquivo é o que o capítulo cita em ![...](/ajuda/<nome>.jpg). Os dados vêm de cpo:demonstracao.
// Para refazer só uma parte: node scripts/manual/capturar.mjs <url> public/ajuda "<título>".
//
// Cuidado: nada aqui pode confirmar uma ação que chama serviço de fora (Importar valor, Buscar no Drive, Ler de
// novo, Testar conexão). As janelas são fotografadas e fechadas com Esc.
const ANA = 'ana@unicpo.test';
const BRUNO = 'bruno@unicpo.test';
const FERNANDA = 'fernanda@unicpo.test';

async function linha(pagina, texto) {
    return pagina.locator('.fi-ta-row', { hasText: texto }).first();
}

// Botão "Próximo" do assistente (etapas da importação).
async function proximo(pagina) {
    await pagina.locator('.fi-sc-wizard-footer button:visible', { hasText: 'Próximo' }).first().click();
    await pagina.waitForLoadState('networkidle');
    // O assistente rola até o topo dele com animação: espera terminar e volta ao topo da página.
    await pagina.waitForTimeout(1500);
    await pagina.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await pagina.waitForTimeout(400);
}

// Telas novas: espera a lista carregar (vem por JavaScript depois da página).
async function listaCarregada(pagina) {
    await pagina.locator('#lista .item').first().waitFor({ timeout: 15000 });
    await pagina.waitForTimeout(300);
}

// Telas novas: fotografa só a janela (folha) aberta e fecha com Esc.
async function folha(pagina, foto, nome, seletor) {
    await pagina.locator(seletor).waitFor({ state: 'visible' });
    await pagina.waitForTimeout(400);
    await pagina.evaluate(() => document.activeElement?.blur());
    await foto(nome, seletor);
    await pagina.keyboard.press('Escape');
    await pagina.waitForTimeout(300);
}

// Lista de despesas (tela nova): espera as linhas.
async function despesasCarregadas(pagina) {
    await pagina.locator('#lista .conta, #lista .vazio-geral').first().waitFor({ timeout: 15000 });
    await pagina.waitForTimeout(300);
}

// Abre o detalhe de uma despesa pela lista nova (/despesas?...).
async function abrirDespesa(pagina, ir, consulta, texto) {
    await ir(`/despesas?${consulta}`);
    await despesasCarregadas(pagina);
    await pagina.locator('#lista .conta-nome a', { hasText: texto }).first().click();
    await pagina.waitForURL(/\/despesas\/\d+$/);
    await pagina.locator('.detalhe-cab').waitFor();
    await pagina.waitForTimeout(300);
}

async function aba(pagina, texto) {
    await pagina.locator('.fi-tabs-item', { hasText: texto }).first().click();
    await pagina.waitForLoadState('networkidle');
    await pagina.waitForTimeout(500);
}

export default [
    // 02 Primeiro acesso
    ['Login', async ({ pagina, ir, foto, sair, pronto }) => {
        await sair();
        await ir('/entrar');
        await foto('login', '.auth-cartao');
        // Uma senha errada, para a trilha de acessos ter uma falha de login.
        await pagina.fill('#email', BRUNO);
        await pagina.fill('#password', 'senha-errada-123');
        await pagina.locator('#password').press('Enter');
        await pronto();
    }],
    ['2FA: configuração', async ({ pagina, entrar, foto, pronto, codigo }) => {
        await entrar('diego@unicpo.test', false);
        await pagina.waitForURL(/configurar-2fa/);
        await pagina.locator('.qr-2fa').waitFor({ state: 'visible' });
        await foto('2fa-configurar', '.auth-cartao');

        // Os códigos de recuperação. O segredo deste usuário aparece na própria página.
        const segredo = (await pagina.locator('.segredo-2fa').innerText()).replace(/\s+/g, '');
        await pagina.fill('#codigo', codigo(segredo));
        await pagina.fill('#password', 'Demonstracao2026!');
        await pagina.locator('#password').press('Enter');
        await pagina.waitForURL(/codigos-de-recuperacao/);
        await pronto();
        await foto('2fa-codigos', '.auth-cartao');
    }],
    ['2FA: código', async ({ pagina, ir, foto, sair, pronto }) => {
        await sair();
        await ir('/entrar');
        await pagina.fill('#email', BRUNO);
        await pagina.fill('#password', 'Demonstracao2026!');
        await pagina.locator('#password').press('Enter');
        await pagina.waitForURL(/entrar\/codigo/);
        await pronto();
        await foto('2fa-codigo', '.auth-cartao');
    }],
    ['Minha conta', async ({ como, ir, foto }) => {
        await como(ANA);
        await ir('/minha-conta');
        await foto('minha-conta', null, { fullPage: true });
    }],

    // 03 Painel
    ['Painel', async ({ pagina, como, ir, foto }) => {
        await como(ANA);
        await ir('/painel');
        await pagina.locator('.indicador').first().waitFor();
        await pagina.locator('#vencimentos .item, #vencimentos .vazio').first().waitFor();
        await pagina.waitForTimeout(400);
        await foto('painel', null, { fullPage: true });
        await foto('painel-desempenho', 'section:has(#desemp-t)');
        await ir('/relatorios');
        await pagina.locator('.tabela-cruzada').waitFor();
        await pagina.waitForTimeout(300);
        await foto('relatorios', null, { fullPage: true });
    }],

    // 04 Despesas
    ['Despesas: contas do mês', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await ir('/');
        await foto('despesas-mes', null, { fullPage: true });
        const janela = (nome, seletor) => folha(pagina, foto, nome, seletor);
        await pagina.locator('.mes-atual').click();
        await janela('despesas-mes-seletor', '#dlg-mes');
        await pagina.locator('[data-acao="abrir-menu"]').click();
        await janela('despesas-mes-menu', '#dlg-menu');
        await pagina.locator('.btn-add').click();
        await janela('despesas-mes-nova', '#dlg-despesa');
        // Só a janela: o pagamento de verdade fica para o capítulo de pagamentos.
        await pagina.locator('li.conta [data-acao="pagar"]').first().click();
        await janela('despesas-mes-pagar', '#dlg-pagar');
        // Marca duas contas e abre a janela de mover, sem confirmar (as contas continuam no mês para as outras fotos).
        await pagina.locator('.bloco-cab [data-acao="modo-selecao"]').click();
        const caixas = pagina.locator('li.conta .marcar.caixa:not([disabled])');
        await caixas.nth(0).click();
        await caixas.nth(1).click();
        await pagina.waitForTimeout(400);
        await pagina.locator('[data-acao="mover-selecao"]').click();
        await pagina.locator('#dlg-mover').waitFor({ state: 'visible' });
        await pagina.waitForTimeout(400);
        await foto('despesas-mes-mover');
        await pagina.keyboard.press('Escape');
        await pagina.locator('#barra-selecao [data-acao="modo-selecao"]').click();
    }],
    ['Despesas: lista e filtros', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await ir('/despesas');
        await despesasCarregadas(pagina);
        await foto('despesas-lista');
        await pagina.locator('[data-acao="alternar-filtros"]').click();
        await pagina.locator('#lista-filtros').waitFor({ state: 'visible' });
        await pagina.waitForTimeout(300);
        await foto('despesas-filtros', '#form-lista');
    }],
    ['Despesas: nova', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await ir('/despesas');
        await despesasCarregadas(pagina);
        await pagina.locator('.topo [data-acao="nova"]').click();
        await pagina.locator('#dlg-despesa').waitFor({ state: 'visible' });
        await pagina.fill('#desp-descricao', 'Internet da sede (01/2027)');
        // espera a categoria sugerida (histórico do fornecedor e da descrição)
        await pagina.locator('#desp-sugestao').waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
        await pagina.fill('#desp-documento', 'FAT-2027-0113');
        await pagina.fill('#desp-valor', '899,90');
        await pagina.locator('#desp-valor').press('Tab');
        await pagina.waitForTimeout(300);
        await pagina.evaluate(() => document.activeElement?.blur());
        await foto('despesa-nova', '#dlg-despesa');
        // O "+" do fornecedor abre o cadastro numa janela; fotografa e fecha sem criar.
        await pagina.locator('[data-acao="cadastro-rapido"][data-tipo="fornecedores"]').click();
        await folha(pagina, foto, 'despesa-novo-fornecedor', '#dlg-cadastro');
        await pagina.keyboard.press('Escape');
    }],
    ['Despesas: ver e cancelar', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await abrirDespesa(pagina, ir, 'aba=atrasadas', 'Seguro do escritório');
        await foto('despesa-ver', null, { fullPage: true });
        await pagina.locator('.detalhe-acoes [data-acao="cancelar"]').click();
        await folha(pagina, foto, 'despesa-cancelar', '#dlg-motivo');
    }],

    // Fica só na prévia: importar mudaria os dados das capturas seguintes.
    ['Despesas: importar planilha', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        const topo = () => pagina.evaluate(() => window.scrollTo(0, 0));
        await ir('/importar-planilha');
        await pagina.locator('#historico').waitFor({ state: 'attached' });
        await pagina.locator('#imp-arquivo').setInputFiles(new URL('./planilha-de-exemplo.csv', import.meta.url).pathname);
        await foto('importar-arquivo');
        await pagina.locator('#form-arquivo button[type=submit]').click();
        await pagina.locator('#etapa-2').waitFor({ state: 'visible' });
        await topo();
        await foto('importar-colunas', null, { fullPage: true });
        await pagina.locator('#form-colunas button[type=submit]').click();
        await pagina.locator('#etapa-3').waitFor({ state: 'visible' });
        await pagina.waitForTimeout(300);
        await topo();
        await foto('importar-previa', null, { fullPage: true });
    }],

    // 05 Pagamentos
    ['Pagamentos', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await abrirDespesa(pagina, ir, 'aba=atrasadas', 'Seguro do escritório');
        await pagina.locator('.detalhe-acoes [data-acao="pagar"]').click();
        await folha(pagina, foto, 'pagamento-registrar', '#dlg-pagar');

        await abrirDespesa(pagina, ir, 'aba=todas&busca=ar-condicionado', 'Manutenção do ar-condicionado');
        await foto('despesa-pagamentos', '#det-pag-t >> xpath=..');

        await abrirDespesa(pagina, ir, 'aba=pagas&busca=CloudTalk', 'CloudTalk');
        await pagina.locator('.detalhe-acoes [data-acao="estornar"]').click();
        await folha(pagina, foto, 'pagamento-estornar', '#dlg-motivo');
    }],

    // 06 Aprovação de despesas
    ['Aprovação', async ({ pagina, como, ir, foto, modal, botao }) => {
        await como(FERNANDA);
        await ir('/aprovacoes');
        await pagina.locator('#fila .fila-item').first().waitFor({ timeout: 15000 });
        await pagina.waitForTimeout(300);
        await foto('aprovacao-fila', null, { fullPage: true });
        await ir('/despesas?aba=para_aprovar');
        await despesasCarregadas(pagina);
        await foto('aprovacao-lista');
        await abrirDespesa(pagina, ir, 'aba=para_aprovar', 'Notebooks para a equipe comercial');
        await foto('aprovacao-despesa', null, { fullPage: true });
        // Só as janelas: a despesa continua esperando para as próximas capturas.
        await pagina.locator('.detalhe-acoes [data-acao="aprovar"]').click();
        await folha(pagina, foto, 'aprovacao-alertas', '#dlg-confirmar');
        await pagina.locator('.detalhe-acoes [data-acao="recusar"]').click();
        await folha(pagina, foto, 'aprovacao-recusar', '#dlg-motivo');

        await como(BRUNO);
        await abrirDespesa(pagina, ir, 'aba=todas&busca=Consultoria', 'Consultoria de segurança');
        await foto('aprovacao-recusada', null, { fullPage: true });

        await como(ANA);
        await ir('/perfis');
        await listaCarregada(pagina);
        await pagina.locator('[data-acao="regras"]').click();
        // Mostra a aprovação automática preenchida; Esc fecha sem salvar.
        await pagina.locator('#dlg-regras').waitFor({ state: 'visible' });
        await pagina.check('#form-regras [name=incluirRecorrencias]');
        await pagina.check('#form-regras [name=aprovarAutomaticamente]');
        await pagina.fill('#regras-tolerancia', '5');
        await pagina.fill('#regras-teto', '3.000,00');
        await folha(pagina, foto, 'aprovacao-regras', '#dlg-regras');
        await pagina.locator('[data-acao="lembretes"]').click();
        await folha(pagina, foto, 'aprovacao-lembretes', '#dlg-lembretes');

        // A página do link do lembrete (sem login). O link sai do mesmo banco de demonstração; só abre, não decide.
        const link = execSync(`php artisan tinker --execute="echo App\\Aprovacao\\LinkDeAprovacao::para(App\\Models\\Despesa::where('descricao', 'Brindes para clientes')->sole(), App\\Models\\User::where('email', '${FERNANDA}')->sole(), App\\Aprovacao\\Lembretes::atuais());"`, { encoding: 'utf8' }).trim();
        await pagina.goto(link, { waitUntil: 'networkidle' });
        await pagina.locator('.auth-cartao').waitFor();
        await foto('aprovacao-email', '.auth');
    }],

    // 07 Recorrências e integrações
    ['Recorrências', async ({ pagina, como, ir, foto, modal, botao }) => {
        await como(BRUNO);
        // Tela nova (Blade + JavaScript).
        await ir('/recorrencias');
        await listaCarregada(pagina);
        await foto('recorrencias-lista');
        await pagina.locator('#lista .item', { hasText: 'Linhas móveis da operação' }).locator('[data-acao="editar"]').click();
        await folha(pagina, foto, 'recorrencia-form', '#dlg-recorrencia');

        // Pelo ícone de integração nas contas do mês. Nunca clica em "Importar valor": chamaria o CloudTalk.
        const valorDaIntegracao = async (nome, seletor) => {
            await ir('/');
            for (let volta = 0; volta < 6; volta++) {
                await pagina.waitForTimeout(600);
                const icone = pagina.locator(seletor).first();
                if (await icone.count()) {
                    await icone.click();
                    await pagina.locator('#valor-lista .item, #valor-lista .vazio').first().waitFor();
                    await folha(pagina, foto, nome, '#dlg-valor');
                    return;
                }
                await pagina.locator('[data-acao="mes-anterior"]').click();
            }
            throw new Error(`Sem despesa de integração para ${nome}`);
        };
        // Já paga: as duas tentativas, uma recusada e outra certa.
        await valorDaIntegracao('despesa-importacoes', '[data-acao="valor-integracao"]:not(.destaque)');
        // Aguardando valor: a janela com o botão, sem clicar.
        await valorDaIntegracao('importar-valor', '[data-acao="valor-integracao"].destaque');
    }],

    // 08 Faturas do Drive
    // Tela nova (Blade + JavaScript). Nunca confirma "Ler de novo" nem "Buscar no Drive": chamam serviço de fora.
    ['Faturas', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        const abrir = async (texto) => {
            await pagina.locator('#lista .item', { hasText: texto }).first().locator('[data-acao="abrir"]').click();
            await pagina.locator('#dlg-fatura').waitFor({ state: 'visible' });
        };
        await ir('/faturas');
        await listaCarregada(pagina);
        await pagina.locator('[data-filtro="todas"]').click();
        await foto('faturas-lista');

        await pagina.locator('[data-filtro="pendentes"]').click();
        await abrir('boleto-escritorio-verde.pdf');
        await pagina.waitForTimeout(300);
        await foto('fatura-conferir', '#dlg-fatura');
        await pagina.locator('#fatura-rodape [data-acao="criar"]').click();
        await pagina.waitForTimeout(800);
        await folha(pagina, foto, 'fatura-criar-despesa', '#dlg-criar');
        await pagina.keyboard.press('Escape');

        await abrir('fatura-nuvem-telecom-agosto.pdf');
        await pagina.locator('#fatura-rodape [data-acao="lancar"]').click();
        await pagina.locator('#lan-despesa option:nth-child(2)').waitFor({ state: 'attached' });
        await folha(pagina, foto, 'fatura-lancar', '#dlg-lancar');
        await pagina.keyboard.press('Escape');

        await abrir('comunicado-reajuste.pdf');
        await pagina.locator('#fatura-rodape [data-acao="descartar"]').click();
        await folha(pagina, foto, 'fatura-descartar', '#dlg-descartar');
        await pagina.keyboard.press('Escape');
    }],

    // 09 Cadastros
    ['Cadastros', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        // Tela nova (Blade + JavaScript), uma aba por tipo.
        const item = (texto) => pagina.locator('#lista .item', { hasText: texto }).first();
        await ir('/cadastros/fornecedores');
        await listaCarregada(pagina);
        await foto('fornecedores');
        await item('Nuvem Telecom').locator('[data-acao="editar"]').click();
        await folha(pagina, foto, 'fornecedor-form', '#dlg-item');

        await ir('/cadastros/categorias');
        await listaCarregada(pagina);
        await foto('categorias');
        await item('Linhas móveis').locator('[data-acao="editar"]').click();
        await folha(pagina, foto, 'categoria-form', '#dlg-item');
        // Só a janela: a exclusão de verdade não acontece na captura.
        await item('Software').locator('[data-acao="excluir"]').click();
        await folha(pagina, foto, 'categoria-excluir', '#dlg-excluir');

        await ir('/cadastros/centros-de-custo');
        await listaCarregada(pagina);
        await foto('centros-de-custo');
        await ir('/cadastros/contas-de-pagamento');
        await listaCarregada(pagina);
        await foto('contas-de-pagamento');
    }],

    // 10 Usuários (tela nova)
    ['Usuários', async ({ pagina, como, ir, foto }) => {
        await como(ANA);
        await ir('/usuarios');
        await listaCarregada(pagina);
        await foto('usuarios-lista');
        await pagina.locator('#lista .item', { hasText: 'Bruno Lima' }).locator('[data-acao="editar"]').click();
        await folha(pagina, foto, 'usuario-form', '#dlg-usuario');
        // Só a confirmação: o Esc responde "não" e o 2FA do Bruno continua como está.
        await pagina.locator('#lista .item', { hasText: 'Bruno Lima' }).locator('[data-acao="editar"]').click();
        await pagina.locator('#dlg-usuario').waitFor({ state: 'visible' });
        await pagina.locator('#dlg-usuario [data-acao="redefinir-2fa"]').click();
        await folha(pagina, foto, 'usuario-redefinir-2fa', '#dlg-confirmar');
        await pagina.keyboard.press('Escape');
        await pagina.waitForTimeout(300);

        await ir('/perfis');
        await listaCarregada(pagina);
        await foto('perfis-lista', null, { fullPage: true });
        await pagina.locator('#lista .item', { hasText: 'Financeiro' }).locator('[data-acao="editar"]').click();
        await folha(pagina, foto, 'perfil-form', '#dlg-perfil');
    }],

    // 11 Integrações
    ['Integrações', async ({ pagina, como, ir, foto }) => {
        await como(ANA);
        await ir('/integracoes');
        await listaCarregada(pagina);
        await foto('integracoes-lista');
        // Só abre a configuração: nada de salvar nem testar a conexão (chama o serviço de fora).
        await pagina.locator('[data-acao="configurar"][data-chave="cloudtalk"]').click();
        await folha(pagina, foto, 'integracao-cloudtalk', '#dlg-integracao');
    }],

    // 12 Auditoria
    ['Auditoria', async ({ pagina, como, ir, foto, pronto }) => {
        await como(ANA);
        // Uma alteração de verdade, para o detalhe mostrar "antes" e "depois".
        await abrirDespesa(pagina, ir, 'aba=atrasadas', 'Seguro do escritório');
        await pagina.locator('.detalhe-acoes [data-acao="editar"]').click();
        await pagina.locator('#dlg-despesa').waitFor({ state: 'visible' });
        await pagina.fill('#desp-valor', '1.012,40');
        await pagina.fill('#desp-documento', 'APL-55102');
        await pagina.locator('#form-despesa button[type=submit]').click();
        await pagina.locator('#dlg-despesa').waitFor({ state: 'hidden' });
        await pagina.waitForTimeout(500);

        await ir('/auditoria/acessos');
        await pagina.locator('#lista .item, #lista .vazio').first().waitFor();
        await foto('trilha-acessos');
        await ir('/auditoria/acoes');
        await pagina.locator('#lista .item, #lista .vazio').first().waitFor();
        await foto('trilha-acoes');
        // A alteração da despesa feita acima é a mais nova: abre o detalhe dela.
        await pagina.locator('#lista [data-acao="ver"]').first().click();
        await folha(pagina, foto, 'trilha-acao-detalhe', '#dlg-acao');
    }],
];
