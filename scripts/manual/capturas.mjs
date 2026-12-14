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

async function menu(pagina, item) {
    await pagina.getByRole('button', { name: 'Ações', exact: true }).first().click();
    await pagina.locator('.fi-dropdown-list-item', { hasText: item }).first().click();
}

// A aba de pagamentos da despesa carrega depois da página: espera, para a foto não sair com "Carregando...".
// Ela só carrega quando entra na tela: rola até o fim e volta.
async function abasCarregadas(pagina) {
    await pagina.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await pagina.locator('.fi-resource-relation-manager .fi-ta').first().waitFor({ timeout: 15000 });
    await pagina.evaluate(() => window.scrollTo(0, 0));
    await pagina.waitForTimeout(400);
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
    // Tela nova (Blade + JavaScript); o menu aberto ainda é o das telas antigas.
    ['Painel', async ({ pagina, como, ir, foto }) => {
        await como(ANA);
        await ir('/painel');
        await pagina.locator('.indicador').first().waitFor();
        await pagina.locator('#vencimentos .item, #vencimentos .vazio').first().waitFor();
        await pagina.waitForTimeout(400);
        await foto('painel', null, { fullPage: true });
        await ir('/antigo/despesas/lista');
        await pagina.waitForLoadState('networkidle');
        // O menu fica recolhido nos ícones: abre pela seta no canto esquerdo do topo, fotografa e recolhe de novo.
        await pagina.locator('.fi-topbar-open-collapse-sidebar-btn').click();
        await pagina.waitForTimeout(600);
        await foto('menu-aberto');
        await pagina.evaluate(() => window.Alpine.store('sidebar').close());
        await pagina.waitForTimeout(400);
    }],

    // 04 Despesas
    ['Despesas: contas do mês', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        // Tela nova (Blade + JavaScript), na raiz do site; as outras ainda são do Filament, em /antigo.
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
        await ir('/antigo/despesas/lista');
        await foto('despesas-lista');
        await pagina.getByRole('button', { name: 'Filtrar', exact: true }).first().click();
        await pagina.waitForTimeout(600);
        await foto('despesas-filtros', '.fi-dropdown-panel >> visible=true');
        await pagina.keyboard.press('Escape');
    }],
    ['Despesas: nova', async ({ pagina, como, ir, foto }) => {
        await como(BRUNO);
        await ir('/antigo/despesas/nova');
        await pagina.getByLabel('Descrição').fill('Internet da sede (01/2027)');
        await pagina.getByLabel('Descrição').press('Tab');
        await pagina.waitForLoadState('networkidle');
        await pagina.waitForTimeout(800);
        await pagina.getByLabel('Nº do documento').fill('FAT-2027-0113');
        await pagina.locator('input[placeholder="0,00"]').first().fill('899,90');
        await pagina.locator('input[placeholder="0,00"]').first().press('Tab');
        await pagina.waitForTimeout(400);
        await foto('despesa-nova', null, { fullPage: true });
        // O "+" do fornecedor abre o cadastro numa janela; fotografa e fecha sem criar.
        await pagina.locator('.fi-fo-field:has(label:has-text("Fornecedor")) button.fi-icon-btn').last().click();
        await pagina.waitForTimeout(700);
        await foto('despesa-novo-fornecedor', '.fi-modal-window >> visible=true');
        await pagina.keyboard.press('Escape');
    }],
    ['Despesas: ver e cancelar', async ({ pagina, como, ir, foto, modal }) => {
        await como(BRUNO);
        await ir('/antigo/despesas/lista?tab=atrasadas');
        await (await linha(pagina, 'Seguro do escritório')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await foto('despesa-ver', null, { fullPage: true });
        await menu(pagina, 'Cancelar despesa');
        await modal('despesa-cancelar');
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
    ['Pagamentos', async ({ pagina, como, ir, foto, modal, botao }) => {
        await como(BRUNO);
        await ir('/antigo/despesas/lista?tab=atrasadas');
        await (await linha(pagina, 'Seguro do escritório')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await botao('Registrar pagamento');
        await modal('pagamento-registrar');

        await ir('/antigo/despesas/lista');
        await pagina.locator('.fi-ta-search-field input').fill('ar-condicionado');
        await pagina.waitForLoadState('networkidle');
        await pagina.waitForTimeout(800);
        await (await linha(pagina, 'Manutenção do ar-condicionado')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await foto('despesa-pagamentos', '.fi-resource-relation-manager');

        await ir('/antigo/despesas/lista?tab=pagas');
        await pagina.locator('.fi-ta-search-field input').fill('CloudTalk');
        await pagina.waitForLoadState('networkidle');
        await pagina.waitForTimeout(800);
        await (await linha(pagina, 'CloudTalk')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await menu(pagina, 'Estornar pagamento');
        await modal('pagamento-estornar');
    }],

    // 06 Aprovação de despesas
    ['Aprovação', async ({ pagina, como, ir, foto, modal, botao }) => {
        await como(FERNANDA);
        await ir('/antigo/despesas/lista?tab=para_aprovar');
        await foto('aprovacao-lista');
        await (await linha(pagina, 'Notebooks para a equipe comercial')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await abasCarregadas(pagina);
        await foto('aprovacao-despesa', null, { fullPage: true });
        // Só a janela: a despesa continua esperando para as próximas capturas.
        await botao('Recusar');
        await modal('aprovacao-recusar');

        await como(BRUNO);
        await ir('/antigo/despesas/lista');
        await pagina.locator('.fi-ta-search-field input').fill('Consultoria de segurança');
        await pagina.waitForLoadState('networkidle');
        await pagina.waitForTimeout(800);
        await (await linha(pagina, 'Consultoria de segurança')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.waitForLoadState('networkidle');
        await abasCarregadas(pagina);
        await foto('aprovacao-recusada', null, { fullPage: true });

        await como(ANA);
        await ir('/antigo/perfis');
        await botao('Aprovação de despesas');
        await modal('aprovacao-regras');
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

    // 10 Usuários
    ['Usuários', async ({ pagina, como, ir, foto, modal, botao }) => {
        await como(ANA);
        await ir('/antigo/usuarios');
        await foto('usuarios-lista');
        await (await linha(pagina, 'Bruno Lima')).getByText('Editar', { exact: true }).click();
        await pagina.waitForURL(/editar/);
        await pagina.waitForLoadState('networkidle');
        await foto('usuario-form', null, { fullPage: true });
        await botao('Redefinir 2FA');
        await modal('usuario-redefinir-2fa');

        await ir('/antigo/perfis');
        await foto('perfis-lista');
        await (await linha(pagina, 'Financeiro')).getByText('Editar', { exact: true }).click();
        await pagina.waitForURL(/editar/);
        await pagina.waitForLoadState('networkidle');
        await foto('perfil-form', null, { fullPage: true });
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
        await ir('/antigo/despesas/lista?tab=atrasadas');
        await (await linha(pagina, 'Seguro do escritório')).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pagina.getByRole('link', { name: 'Editar', exact: true }).first().click();
        await pagina.waitForURL(/editar/);
        await pronto();
        const valor = pagina.locator('input[placeholder="0,00"]').first();
        await valor.fill('1.012,40');
        await pagina.getByLabel('Nº do documento').fill('APL-55102');
        await pagina.getByRole('button', { name: 'Salvar alterações', exact: true }).click();
        await pagina.waitForURL(/\/despesas\/\d+$/);
        await pronto();

        await ir('/antigo/auditoria/acessos');
        await foto('trilha-acessos');
        await ir('/antigo/auditoria/acoes');
        await foto('trilha-acoes');
        await pagina.locator('.fi-ta-row').first().getByText('Visualizar', { exact: true }).click();
        await pagina.waitForURL(/\/auditoria\/acoes\/\d+$/);
        await pronto();
        await foto('trilha-acao-detalhe', null, { fullPage: true });
    }],
];
