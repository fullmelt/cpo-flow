# Aprovação de despesas

Quando a aprovação está ligada, as despesas a partir de um valor só podem ser pagas depois que alguém com a permissão
**Aprovar despesas** aprovar. Quem lançou a despesa nunca aprova a própria: outra pessoa precisa olhar.

## Como funciona

1. O Financeiro lança a despesa. Se o valor for igual ou maior que o mínimo configurado, ela entra como **Aguardando
   aprovação**.
2. O aprovador confere e clica em **Aprovar** ou **Recusar**: na fila de **Aprovações**, nas contas do mês, pelos
   botões 👍 e 👎 da linha (o filtro **Em aprovação** junta as que esperam), na lista de despesas (em **Para aprovar**)
   ou na página da despesa.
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

O jeito mais rápido é a fila: menu ☰ › Financeiro › **Aprovações** (o número ao lado diz quantas esperam por você).
Ela mostra primeiro as despesas com alerta **Conferir**, depois as de **Atenção** e por fim as **Sem alerta**; dentro
de cada grupo, a que vence antes vem primeiro. Cada despesa mostra fornecedor, categoria, centro de custo, vencimento,
quem lançou, há quanto tempo espera, se tem anexo e os alertas, sem precisar abrir a página.

![Fila de aprovações](/ajuda/aprovacao-fila.jpg)

- **Aprovar** e **Recusar** decidem uma despesa (aprovar pede confirmação; recusar pede o motivo).
- Para aprovar várias de uma vez, marque as caixas (ou clique em **Selecionar as sem alerta**) e clique em **Aprovar
  selecionadas** na barra de baixo. Se alguma tiver alerta, a confirmação diz quais. Uma que não puder ser aprovada
  (alguém decidiu antes, por exemplo) fica de fora com o motivo, e as outras são aprovadas.
- As que você mesmo lançou aparecem no fim, sem botões: outra pessoa aprova.

| Tecla | O que faz |
| :---: | --- |
| **J** ou **↓** | Vai para a próxima despesa |
| **K** ou **↑** | Volta para a anterior |
| **A** | Aprova a despesa marcada em azul (pede confirmação; **Enter** confirma) |
| **R** | Recusa (pede o motivo) |
| **X** | Põe na seleção ou tira dela |
| **O** | Abre a página da despesa |
| **?** | Mostra os atalhos |

Depois de aprovar ou recusar, a fila passa para a próxima sozinha.

Na lista de despesas (menu ☰ › Financeiro › **Lista de despesas**), **Para aprovar** também mostra o que está
esperando, com o número de despesas ao lado do nome.

![Despesas para aprovar](/ajuda/aprovacao-lista.jpg)

Clique no nome da despesa para ver tudo (fornecedor, categoria, anexos) antes de decidir. No alto da página ficam os
botões **Aprovar** e **Recusar**; na lista, os ícones 👍 e 👎 da linha fazem o mesmo (aprovar pede confirmação).

![Despesa aguardando aprovação](/ajuda/aprovacao-despesa.jpg)

Para recusar, clique em **Recusar**, escreva o **Motivo da recusa** (obrigatório) e confirme. Escreva o que precisa ser
corrigido: quem lançou vai ler isso.

![Janela de recusa](/ajuda/aprovacao-recusar.jpg)

## Alertas: o que conferir antes de aprovar

O sistema confere cada despesa em aberto e avisa o que pode estar errado. Na linha da despesa aparece o selo
**Conferir** (provável erro) ou **Atenção** (pode estar certo, mas merece um olhar); passe o mouse sobre ele para ler.
Na página da despesa, os alertas ficam em **Antes de aprovar ou pagar, confira**, e a janela de aprovar mostra os
mesmos alertas, com o botão **Aprovar mesmo assim**. A janela de registrar pagamento também os mostra.

![Janela de aprovar com alertas](/ajuda/aprovacao-alertas.jpg)

| Alerta | Nível | Quando aparece |
| --- | --- | --- |
| Pode estar repetida | Conferir | Outra despesa do mesmo fornecedor tem o mesmo valor e vence até 5 dias antes ou depois, ou tem o mesmo nº de documento, ou usa o mesmo boleto. |
| Valor maior que o anterior | Atenção (a partir de 10%) ou Conferir (a partir de 50%) | Comparado com a conta anterior da mesma recorrência ou, para despesa avulsa, com a anterior avulsa do mesmo fornecedor e categoria. |
| Primeira despesa deste fornecedor | Atenção | O fornecedor nunca teve outra despesa: confira os dados de pagamento. |
| Boleto não confere | Conferir | A linha digitável da fatura tem dígito verificador errado (leitura errada ou boleto adulterado). |
| Boleto de outro valor | Conferir | O valor do boleto é diferente do valor da despesa. |
| Boleto com outro vencimento | Atenção | A data do boleto é diferente do vencimento da despesa. |
| CNPJ diferente | Conferir | Quem emitiu a cobrança não é o fornecedor cadastrado na despesa. |

Os alertas de boleto e CNPJ valem para despesas que vieram de uma fatura recebida. Nenhum alerta impede a aprovação
ou o pagamento: eles só mostram onde olhar. O link **Ver a outra** (ou **Ver a anterior**) abre a despesa citada.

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
- **Aprovar sozinho a recorrência com valor perto do mês anterior** (aparece com as recorrências incluídas): o sistema
  aprova a conta do mês quando a anterior da mesma recorrência já foi aprovada ou paga, o valor ficou dentro da
  **Diferença aceita** (em %, para mais ou para menos), não passa do valor em **Até o valor de** e não há nenhum alerta.
  Fora disso, a conta vai para a fila como sempre. Na página da despesa, a seção **Aprovação** mostra
  "Sistema (valor perto do mês anterior)" no lugar de quem aprovou. Despesa avulsa nunca é aprovada sozinha.

A regra vale para as despesas lançadas ou editadas depois de salvar. Se você desligar a regra ou subir o valor mínimo,
as despesas que esperavam aprovação e deixaram de precisar dela são liberadas na hora; se ligar a aprovação
automática, as recorrências que esperavam e se encaixam nela são aprovadas na hora. Cada mudança na regra, cada
aprovação e cada recusa ficam na trilha de ações.

## Lembretes e aprovar pelo e-mail

*Só para administradores.* Em **Administração › Perfis e permissões**, o bloco **Lembretes de aprovação** mostra o que
está ligado, e o botão **Configurar** abre a janela abaixo. Tudo vem desligado e só vale com a aprovação ligada.

![Lembretes de aprovação](/ajuda/aprovacao-lembretes.jpg)

- **Lembrar quem aprova depois de**: quem tem a permissão Aprovar despesas recebe por e-mail a lista do que espera por
  ela há mais tempo que isso (as que ela mesma lançou não entram). No máximo um e-mail por dia por pessoa, nos dias
  úteis, entre 8h e 18h.
- **Avisar os administradores depois de**: uma despesa parada há mais tempo que isso vai por e-mail para quem
  administra o sistema, uma vez só. Se ela for recusada, corrigida e voltar para a fila, a contagem recomeça.
- **Permitir aprovar ou recusar pelo link do lembrete, sem entrar**: no lembrete, as despesas sem alerta **Conferir** e
  de até o valor escolhido ganham o link **Decidir sem entrar**.

O link abre uma página com os dados da despesa e os alertas de **Atenção**, se houver. Abrir o link não decide nada: a
pessoa clica em **Aprovar** ou abre **Recusar**, escreve o motivo e confirma.

![Aprovar pelo link do e-mail](/ajuda/aprovacao-email.jpg)

O link vale 72 horas e é de uma pessoa só. Ele deixa de valer se a despesa mudar (valor, fornecedor, vencimento), se
alguém decidir antes, se a pessoa for desativada ou perder a permissão, ou se a opção for desligada. A decisão fica no
nome da pessoa, e a trilha de ações registra também **Decisão pelo link do e-mail**. Como o link não pede o código do
2FA, use um valor baixo e peça para ninguém encaminhar o lembrete.

Para escolher quem aprova, dê a permissão **Aprovar despesas** a um perfil (veja **Perfis e permissões** no capítulo
Usuários) ou use o perfil pronto **Aprovador**.
