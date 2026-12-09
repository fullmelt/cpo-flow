# Visão geral

O CPO Flow é o sistema de controle de despesas da Unicpo. Nele ficam as contas a pagar, os pagamentos com comprovante,
as contas que se repetem todo mês e as faturas que chegam em PDF. Tudo o que é feito fica registrado: quem fez, quando e
o que mudou.

## O que dá para fazer

- **Lançar despesas** com fornecedor, categoria, centro de custo, valor, vencimento e anexos (boleto, nota fiscal).
- **Registrar pagamentos** com comprovante, e estornar um pagamento lançado errado.
- **Cadastrar recorrências**: contas que se repetem todo mês (aluguel, telefonia, licenças). O sistema cria a despesa
  de cada mês sozinho.
- **Receber faturas pelo Google Drive**: o PDF colocado numa pasta é lido automaticamente e lançado na despesa certa,
  ou vai para uma fila de conferência.
- **Aprovar despesas**: as despesas a partir de um valor só são pagas depois que outra pessoa aprova.
- **Acompanhar pelo painel**: quanto há a pagar, o que está atrasado, o gasto do mês e os próximos vencimentos.

## Perfis de acesso

Cada pessoa tem um perfil, que define o que ela pode fazer. O sistema vem com quatro perfis prontos:

| O que a pessoa pode fazer | Administrador | Financeiro | Aprovador | Consulta |
| --- | :---: | :---: | :---: | :---: |
| Ver o painel, as despesas, as recorrências e as faturas | ✔ | ✔ | ✔ | ✔ |
| Lançar e editar despesas, recorrências e conferir faturas | ✔ | ✔ | | |
| Importar despesas de planilha | ✔ | ✔ | | |
| Aprovar ou recusar despesas (nunca as que a própria pessoa lançou) | ✔ | | ✔ | |
| Registrar e estornar pagamentos | ✔ | ✔ | | |
| Editar fornecedores, categorias, centros de custo e contas | ✔ | ✔ | | |
| Buscar valores das integrações e faturas do Drive na hora | ✔ | ✔ | | |
| Configurar integrações (CloudTalk, Google Drive, Claude) | ✔ | | | |
| Gerenciar usuários e perfis | ✔ | | | |
| Ver as trilhas de auditoria (acessos e ações) | ✔ | | | |

Os administradores podem mudar as permissões dos perfis prontos (menos do Administrador, que tem sempre tudo) e criar
perfis novos, em **Administração › Perfis e permissões** (veja o capítulo Usuários).

Se um botão ou menu citado neste manual não aparece para você, é porque o seu perfil não tem essa permissão. Peça a um
administrador.

## O menu

O menu fica recolhido à esquerda, só com os ícones, para deixar a tela livre. Passe o mouse sobre um ícone para ver o
nome da página. Para abrir o menu inteiro, clique na seta **›** no canto superior esquerdo; para recolher, na seta **‹**
no mesmo lugar. O sistema lembra da sua escolha neste navegador. No celular, o menu abre pelo botão **☰**.

Os títulos dos grupos (Financeiro, Cadastros...) recolhem e abrem com um clique, para esconder o que você usa pouco.

![Menu aberto](/ajuda/menu-aberto.jpg)

- **Painel**: a página inicial, com o resumo.
- **Financeiro**: despesas, recorrências e faturas recebidas.
- **Cadastros**: fornecedores, categorias, centros de custo e contas de pagamento.
- **Administração**: usuários, perfis e permissões, integrações e as trilhas de auditoria (só administradores).
- **Ajuda**: este manual.

No canto superior direito ficam a busca e o menu da sua conta (seu perfil, tema claro ou escuro e sair).

## Regras que valem para o sistema todo

- **Nada se exclui.** Fornecedores, categorias, centros de custo, contas e usuários são **desativados** quando saem de
  uso; despesas são **canceladas** com motivo; pagamentos são **estornados** com motivo. O histórico fica.
- **Valores** são digitados no formato brasileiro: `1.234,56`.
- **Datas** aparecem como dia/mês/ano, no horário de Brasília.
- **Arquivos** (anexos e comprovantes) são privados: só abrem para quem está logado, por um link que vale 30 minutos.
