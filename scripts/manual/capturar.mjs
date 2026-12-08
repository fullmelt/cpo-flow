// Tira as capturas de tela do manual e gera o PDF. Chamado por scripts/manual/gerar.sh, que prepara
// o banco de demonstração e o servidor. Uso: node capturar.mjs <url-base> <pasta-de-saida>
import { createHmac } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';

// Playwright fica fora do package.json (só serve para gerar o manual): vale a instalação global ou NODE_PATH.
const { chromium } = createRequire(import.meta.url)('playwright');

const [base, saida] = process.argv.slice(2);
const SENHA = 'Demonstracao2026!';
const SEGREDO = 'JBSWY3DPEHPK3PXP';
mkdirSync(saida, { recursive: true });

// Código do aplicativo autenticador (TOTP, RFC 6238) para o segredo dos usuários de demonstração.
function codigo(segredo, instante = Date.now()) {
    const alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const c of segredo) bits += alfabeto.indexOf(c).toString(2).padStart(5, '0');
    const chave = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const contador = Buffer.alloc(8);
    contador.writeBigUInt64BE(BigInt(Math.floor(instante / 30000)));
    const hash = createHmac('sha1', chave).update(contador).digest();
    const pos = hash[hash.length - 1] & 0xf;
    return String((hash.readUInt32BE(pos) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

const navegador = await chromium.launch();
const contexto = await navegador.newContext({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 2,
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
    colorScheme: 'light',
});
const pagina = await contexto.newPage();

async function pronto() {
    await pagina.waitForLoadState('networkidle');
    await pagina.waitForTimeout(600);
}

async function ir(caminho) {
    await pagina.goto(base + caminho, { waitUntil: 'networkidle' });
    await pronto();
}

async function foto(nome, alvo = null, opcoes = {}) {
    const arquivo = `${saida}/${nome}.jpg`;
    const config = { path: arquivo, type: 'jpeg', quality: 80, ...opcoes };
    if (alvo) await pagina.locator(alvo).first().screenshot(config);
    else await pagina.screenshot(config);
    console.log('  ' + arquivo);
}

async function modal(nome) {
    await pagina.locator('.fi-modal-window').last().waitFor({ state: 'visible' });
    await pagina.waitForTimeout(500);
    await foto(nome, '.fi-modal-window >> visible=true');
    await pagina.keyboard.press('Escape');
    await pagina.waitForTimeout(400);
}

async function botao(texto) {
    await pagina.getByRole('button', { name: texto, exact: true }).first().click();
    await pronto();
}

async function entrar(email, comCodigo = true) {
    await ir('/login');
    await pagina.fill('input[type=email]', email);
    await pagina.fill('input[type=password]', SENHA);
    await pagina.locator('input[type=password]').press('Enter');
    await pronto();
    if (!comCodigo) return;
    // Um código só vale uma vez: espera a próxima janela de 30 s se estiver no fim desta.
    if (Date.now() % 30000 > 25000) await pagina.waitForTimeout(30000 - (Date.now() % 30000) + 500);
    const campo = pagina.locator('input[autocomplete="one-time-code"], input[inputmode="numeric"]').first();
    await campo.fill(codigo(SEGREDO));
    await campo.press('Enter');
    await pagina.waitForURL((url) => !url.pathname.includes('login'), { timeout: 20000 });
    await pronto();
}

async function sair() {
    await contexto.clearCookies();
}

const capturas = (await import('./capturas.mjs')).default;

for (const [titulo, passos] of capturas) {
    console.log(titulo);
    await passos({ pagina, ir, foto, modal, botao, entrar, sair, pronto, codigo: () => codigo(SEGREDO) });
}

// PDF com todos os capítulos, já com as capturas novas.
await ir('/manual/completo');
await pagina.emulateMedia({ media: 'print' });
await pagina.pdf({ path: `${saida}/manual-cpo-flow.pdf`, format: 'A4', printBackground: true });
console.log(`  ${saida}/manual-cpo-flow.pdf`);

await navegador.close();
