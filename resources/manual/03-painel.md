# Painel

O painel resume a situação das contas e mostra o que vence nos próximos dias. Abra pelo menu ☰ › Financeiro ›
**Painel**. Todos os perfis que veem despesas veem o painel; para quem não tem essa permissão, o item nem aparece no
menu.

![Painel com indicadores, gráficos e próximos vencimentos](/ajuda/painel.jpg)

## Filtros

No alto da página há dois filtros que valem para a página inteira:

- **Mês de competência**: o mês a que as despesas se referem (não o mês do vencimento). Começa no mês atual. Dá para
  escolher qualquer um dos últimos 24 meses ou o mês seguinte.
- **Centro de custo**: mostra só o que é de um centro de custo. Em **Todos**, mostra todos.

Trocar um filtro atualiza a página inteira na hora. O endereço guarda os filtros escolhidos: dá para salvar nos
favoritos ou mandar o link para alguém ver o mesmo recorte.

> A competência é o mês do consumo. A conta de luz de novembro, que vence em dezembro, tem competência novembro.

## Indicadores

| Indicador | O que mostra |
| --- | --- |
| **A pagar** | Soma das despesas com valor que ainda não foram pagas, vencidas ou não. |
| **Atrasadas** | Despesas a pagar com vencimento antes de hoje. Fica vermelho, com o sinal de alerta, quando há alguma; clicar abre a lista das atrasadas. |
| **Vencem em 7 dias** | Despesas a pagar que vencem de hoje até daqui a 7 dias. |
| **Gasto em (mês)** | Soma das despesas da competência escolhida, menos as canceladas, comparada com o mês anterior. As que ainda aguardam valor não entram na soma; o indicador diz quantas são. |
| **Pago em (mês)** | O que foi pago no mês escolhido, pela data do pagamento. Pagamentos estornados não contam. |
| **Pendências** | Despesas aguardando valor mais faturas do Drive esperando conferência. Quando há fatura para conferir, clicar abre as faturas recebidas. |

Os indicadores **A pagar**, **Atrasadas**, **Vencem em 7 dias** e **Pendências** mostram a situação de hoje e não mudam
com o mês escolhido. O filtro de centro de custo vale para todos, menos para as faturas (que ainda não têm centro de
custo).

## Gráficos

- **Gasto por competência**: os 12 meses até o mês escolhido. Serve para ver a tendência e meses fora do normal.
- **Por categoria**: o gasto do mês escolhido por categoria. Subcategorias somam na categoria de cima (Telefonia ›
  Linhas móveis entra em Telefonia).
- **Por centro de custo**: o gasto do mês escolhido por centro de custo.

O mês escolhido fica em negrito no gráfico dos 12 meses, com o valor em cima da barra. Passe o mouse sobre uma barra
(ou chegue nela com a tecla Tab) para ver o valor exato; **Ver em tabela**, embaixo de cada gráfico, mostra todos os
valores exatos. Quando há muitas categorias ou centros de custo, as menores se juntam numa barra
"Outras".

## Desempenho do processo

Cartões que mostram se o processo está andando rápido, para o mês e o centro de custo escolhidos:

![Desempenho do processo](/ajuda/painel-desempenho.jpg)

- **Tempo até aprovar**: a mediana entre pedir a aprovação e aprovar, nas despesas aprovadas à mão no mês (metade
  levou menos que isso). As aprovadas automaticamente não entram.
- **Paradas há mais de 24 horas**: despesas esperando aprovação agora, há mais de um dia. Para quem aprova, o cartão
  abre a fila de aprovações.
- **Aprovadas automaticamente**: quanto das aprovações do mês o sistema fez sozinho
  (veja o capítulo Aprovação).
- **Pagas no prazo**: pagamentos do mês feitos até o vencimento, sem os estornados.
- **Acréscimos por atraso**: quanto se pagou a mais que o valor da despesa (multa, juros) nos pagamentos feitos depois
  do vencimento. O gráfico **Acréscimos por atraso** mostra os 12 meses até o mês escolhido.
- **Faturas sem conferência**: faturas lançadas no mês que o sistema leu e lançou sozinho, sem ninguém conferir.
- **Lançadas pelo sistema**: despesas da competência criadas sem ninguém digitar (recorrência, fatura, integração).

Cada número conta num mês próprio: aprovação pela data da decisão, pagamento pela data do pagamento, fatura pela data
do lançamento e despesa pela competência. "—" quer dizer que não houve nada no mês para calcular.

## Próximos vencimentos

A lista no fim da página mostra as despesas em aberto (a pagar ou aguardando valor) que vencem nos próximos 30 dias,
com a situação de cada uma. As atrasadas aparecem primeiro, com a data em vermelho. Aparecem as dez primeiras; o resto
está nas contas do mês. Clique numa despesa para abrir as contas do mês do vencimento dela.

## Relatórios

Para ver mais de um mês lado a lado, abra o menu ☰ › Financeiro › **Relatórios**. A página mostra uma tabela com uma
linha por grupo, uma coluna por mês e o total, do maior para o menor, e a linha de total no fim.

![Relatórios: gasto por categoria mês a mês](/ajuda/relatorios.jpg)

Escolha no alto:

- **Somar**: **Gasto por competência** soma as despesas pelo mês de competência, como o painel (canceladas ficam de
  fora; as que aguardam valor não somam, e o indicador **Ainda sem valor** diz quantas são). **Pago, pela data do
  pagamento** soma os pagamentos pelo dia em que foram feitos, sem os estornados.
- **Agrupar por**: **Categoria** (subcategorias somam na de cima), **Categoria e subcategorias** (cada uma na sua
  linha), **Fornecedor**, **Centro de custo** ou **Conta de pagamento** (esta só no pago).
- **De** e **Até**: o período, de 1 a 24 meses. Começa nos 12 meses até o atual.

Os cartões em cima mostram o total do período e a média por mês. Num celular, a tabela rola para o lado e o nome do
grupo fica parado à esquerda. Como no painel, o endereço guarda o que foi escolhido.

**Baixar Excel** e **Baixar CSV** baixam a mesma tabela em planilha, com os valores como número. Cada download fica
registrado na **Trilha de ações**.

> Exemplo: para levar à reunião quanto cada fornecedor recebeu no semestre, escolha **Pago, pela data do pagamento**,
> agrupe por **Fornecedor**, ponha o período e clique em **Baixar Excel**.
