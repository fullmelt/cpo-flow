# Aprovação de despesas

Quando a aprovação está ligada, as despesas a partir de um valor só podem ser pagas depois que alguém com a permissão
**Aprovar despesas** aprovar. Quem lançou a despesa nunca aprova a própria: outra pessoa precisa olhar.

## Como funciona

1. O Financeiro lança a despesa. Se o valor for igual ou maior que o mínimo configurado, ela entra como **Aguardando
   aprovação**.
2. O aprovador confere e clica em **Aprovar** ou **Recusar**: nas contas do mês, pelos botões 👍 e 👎 da linha (o filtro
   **Em aprovação** junta as que esperam), na lista de despesas (em **Para aprovar**) ou na página da despesa.
3. Aprovada, a despesa segue normalmente: o botão **Registrar pagamento** aparece.
4. Recusada, ela não pode ser paga. Quem lançou vê o motivo, corrige e salva (ela volta para **Aguardando aprovação**)
   ou cancela.

| Aprovação | O que quer dizer | Pode ser paga? |
| --- | --- | :---: |
| **Aguardando aprovação** | Está na fila de quem aprova. | Não |
| **Aprovada** | Alguém com a permissão aprovou. Aparece quem e quando. | Sim |
| **Recusada** | Alguém recusou, com motivo. | Não |
| *(vazio)* | A despesa não precisa de aprovação. | Sim |

Algumas mudanças pedem nova aprovação:

- Numa despesa **aprovada**, mudar o **valor** ou o **fornecedor** devolve a despesa para a fila. Mudar outras coisas
  (observações, anexos, data) não.
- Numa despesa **recusada**, qualquer correção salva a devolve para a fila.

## Aprovar ou recusar

*Para quem tem a permissão Aprovar despesas (perfis Aprovador e Administrador, ou outro perfil que a receba).*

Na lista de despesas (menu ☰ › Financeiro › **Lista de despesas**), **Para aprovar** mostra o que está esperando, com
o número de despesas ao lado do nome.

![Despesas para aprovar](/ajuda/aprovacao-lista.jpg)

Clique no nome da despesa para ver tudo (fornecedor, categoria, anexos) antes de decidir. No alto da página ficam os
botões **Aprovar** e **Recusar**; na lista, os ícones 👍 e 👎 da linha fazem o mesmo (aprovar pede confirmação).

![Despesa aguardando aprovação](/ajuda/aprovacao-despesa.jpg)

Para recusar, clique em **Recusar**, escreva o **Motivo da recusa** (obrigatório) e confirme. Escreva o que precisa ser
corrigido: quem lançou vai ler isso.

![Janela de recusa](/ajuda/aprovacao-recusar.jpg)

Os botões não aparecem nas despesas que você mesmo lançou. Despesas criadas pelo sistema (faturas lançadas sozinhas,
por exemplo) podem ser aprovadas por qualquer aprovador.

## Quando a despesa é recusada

Quem lançou vê, na página da despesa, a seção **Aprovação** com quem recusou, quando e o motivo.

![Despesa recusada](/ajuda/aprovacao-recusada.jpg)

Clique em **Editar**, corrija o que foi pedido (anexe a proposta, ajuste o valor) e clique em **Salvar**: a
despesa volta para **Aguardando aprovação**. Se a despesa não faz mais sentido, cancele (veja o capítulo Despesas).

## Ligar e configurar

*Só para administradores.* Fica em **Administração › Perfis e permissões**: o resumo da regra aparece no alto da
tela, e o botão **Configurar** abre a janela abaixo.

![Regras de aprovação](/ajuda/aprovacao-regras.jpg)

- **Exigir aprovação antes do pagamento**: liga ou desliga a regra. Vem desligada.
- **Para despesas a partir de**: o valor mínimo. Use `0,00` para exigir aprovação de todas.
- **Incluir as despesas geradas por recorrências**: desligado, as contas que se repetem todo mês (aluguel, assinaturas)
  seguem sem aprovação. Ligado, cada mês precisa ser aprovado.

A regra vale para as despesas lançadas ou editadas depois de salvar. Se você desligar a regra ou subir o valor mínimo,
as despesas que esperavam aprovação e deixaram de precisar dela são liberadas na hora. Cada mudança na regra, cada
aprovação e cada recusa ficam na trilha de ações.

Para escolher quem aprova, dê a permissão **Aprovar despesas** a um perfil (veja **Perfis e permissões** no capítulo
Usuários) ou use o perfil pronto **Aprovador**.
