# Auditoria

*Só para administradores.* O CPO Flow registra quem entrou no sistema e tudo o que foi criado ou alterado. Esses
registros não podem ser alterados nem apagados por ninguém, nem pelos administradores.

## Trilha de acessos

Em **Administração › Trilha de acessos**: cada login, saída, senha errada, bloqueio por tentativas, senha redefinida e
sessão encerrada por usuário desativado, com data e hora, usuário, e-mail digitado e endereço IP.

![Trilha de acessos](/ajuda/trilha-acessos.jpg)

Filtre por **Evento**, **Usuário** e período (**De** e **Até**). Use para responder perguntas como:

- Quem acessou o sistema ontem à noite?
- Alguém está tentando adivinhar uma senha? Veja os eventos **Falha de login** e **Bloqueio por tentativas** e o IP de
  onde vieram.
- Uma pessoa desativada tentou voltar? Veja **Sessão encerrada (usuário inativo)**.

## Trilha de ações

Em **Administração › Trilha de ações**: cada criação e alteração em despesas, pagamentos, recorrências, faturas,
cadastros, usuários e integrações, com quem fez, quando e quais campos mudaram. **Sistema** na coluna Quem indica uma
ação automática (a geração das recorrências, a leitura das faturas, a importação de valores).

![Trilha de ações](/ajuda/trilha-acoes.jpg)

Filtre por **Ação** (Criação, Alteração, Troca de perfil, Troca de permissões, 2FA redefinido…), **Tipo de registro**
(Despesa, Pagamento, Usuário, Perfil, Configuração…), **Quem** e período.

Clique em **Visualizar** para ver o detalhe: cada campo alterado, com o valor **Antes** e **Depois**.

![Detalhe de uma ação, com os valores antes e depois](/ajuda/trilha-acao-detalhe.jpg)

> Senhas, códigos do 2FA e chaves das integrações nunca entram nas trilhas.
