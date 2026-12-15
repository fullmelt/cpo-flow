# Pagamentos

Pagar uma conta no banco e registrar o pagamento no CPO Flow são passos separados: o sistema não faz pagamentos. O
registro guarda quando foi pago, quanto, com qual conta e o comprovante.

## Registrar um pagamento

O botão **Registrar pagamento** aparece nas despesas **a pagar**: na página da despesa e, nas contas do mês e na lista
de despesas, como o círculo vazio no começo da linha.

1. Clique em **Registrar pagamento** (ou no círculo da linha).
2. Confira os campos:
   - **Data do pagamento**: vem com a data de hoje. Não aceita data futura.
   - **Valor pago**: vem com o valor da despesa. Ajuste se houve juros, multa ou desconto.
   - **Pago com**: a conta bancária ou o cartão usado (cadastrados em Cadastros › Contas de pagamento). Se ainda não
     existe, o **+** ao lado do campo cadastra sem fechar o pagamento.
   - **Comprovante**: obrigatório. O PDF ou a imagem do comprovante do banco.
   - **Observações**: opcional.
3. Clique em **Registrar**.

![Janela de registro de pagamento](/ajuda/pagamento-registrar.jpg)

A despesa passa para **Paga** e o pagamento aparece em **Pagamentos**, na página da despesa.

Despesa **aguardando valor** não pode ser paga: informe o valor antes, editando a despesa. Despesa **aguardando
aprovação** ou **recusada** também não: o botão só aparece depois que ela for aprovada (veja o capítulo Aprovação de
despesas).

## Os pagamentos da despesa

Na página da despesa, **Pagamentos** mostra cada pagamento com a data, o valor, a conta, o comprovante (clique
para abrir) e quem registrou. Um pagamento estornado continua na lista, marcado como **Estornado**, com a data, quem
estornou e o motivo.

![Pagamentos de uma despesa, com um pagamento estornado](/ajuda/despesa-pagamentos.jpg)

## Estornar um pagamento

Use quando o pagamento foi registrado errado: na despesa errada, com valor errado, ou o pagamento não foi concluído no
banco.

1. Abra a despesa paga (ou, nas contas do mês, clique no círculo marcado da linha).
2. Clique em **Estornar pagamento**.
3. Escreva o **Motivo** e clique em **Estornar**.

![Janela de estorno](/ajuda/pagamento-estornar.jpg)

O pagamento fica marcado como estornado e a despesa volta para **a pagar** (ou **atrasada**, se o vencimento passou).
Aí dá para editar a despesa, se preciso, e registrar o pagamento certo.

> Os pagamentos estornados não contam no indicador **Pago em** do painel.
