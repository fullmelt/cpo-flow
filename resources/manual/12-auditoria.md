# Auditoria

*Só para administradores.* O CPO Flow registra quem entrou no sistema e tudo o que foi criado ou alterado. Esses
registros não podem ser alterados nem apagados por ninguém, nem pelos administradores.

As duas trilhas ficam em **Administração**, numa tela só, com uma aba para cada uma. Os filtros ficam sempre à mostra
no alto da lista e valem assim que você escolhe; **Limpar filtros** volta a mostrar tudo. A lista começa pelos
registros mais novos, 50 por vez: use **Mais antigos** e **Mais novos**, embaixo, para andar pelas páginas. O endereço
guarda os filtros, então dá para mandar o link de uma busca a outro administrador.

## Trilha de acessos

Em **Administração › Trilha de acessos**: cada login, saída, senha errada, bloqueio por tentativas, senha redefinida e
sessão encerrada por usuário desativado, com data e hora, usuário, e-mail digitado, endereço IP e o navegador usado.
Falhas aparecem em amarelo e bloqueios em vermelho.

![Trilha de acessos](/ajuda/trilha-acessos.jpg)

Filtre por **Evento**, **Usuário**, período (**De** e **Até**) ou digite parte de um e-mail ou de um IP em **E-mail
digitado ou IP**. Use para responder perguntas como:

- Quem acessou o sistema ontem à noite?
- Alguém está tentando adivinhar uma senha? Veja os eventos **Falha de login** e **Bloqueio por tentativas** e o IP de
  onde vieram.
- Uma pessoa desativada tentou voltar? Veja **Sessão encerrada (usuário inativo)**.

## Trilha de ações

Em **Administração › Trilha de ações**: cada criação e alteração em despesas, pagamentos, recorrências, faturas,
cadastros, usuários e integrações, com quem fez, quando e quais campos mudaram. **Sistema** no lugar de quem fez indica
uma ação automática (a geração das recorrências, a leitura das faturas, a importação de valores). As **exportações**
(lista de despesas e relatórios baixados em Excel ou CSV) também ficam aqui, com o formato, quantas linhas e o recorte.

![Trilha de ações](/ajuda/trilha-acoes.jpg)

Filtre por **Ação** (Criação, Alteração, Troca de perfil, Troca de permissões, 2FA redefinido…), **Tipo de registro**
(Despesa, Pagamento, Usuário, Perfil, Configuração…), **Quem** e período.

Clique numa linha para ver o detalhe: cada campo alterado, com o valor **Antes** e **Depois**. Quando o registro é uma
despesa que ainda existe, o detalhe tem o link para abri-la.

![Detalhe de uma ação, com os valores antes e depois](/ajuda/trilha-acao-detalhe.jpg)

> Senhas, códigos do 2FA e chaves das integrações nunca entram nas trilhas.
