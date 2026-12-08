// Lista das capturas do manual, na ordem em que são tiradas. Cada item: [título, async (ferramentas) => {...}].
// O nome do arquivo é o que o capítulo cita em ![...](/ajuda/<nome>.jpg).
export default [
    ['Login', async ({ ir, foto }) => {
        await ir('/login');
        await foto('login');
    }],
    ['Painel', async ({ entrar, foto }) => {
        await entrar('ana@unicpo.test');
        await foto('painel', null, { fullPage: true });
    }],
];
