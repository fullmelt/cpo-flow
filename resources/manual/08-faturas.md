# Faturas do Drive

As faturas e boletos em PDF podem chegar ao CPO Flow por uma pasta do Google Drive. O sistema confere a pasta de hora
em hora, lê cada PDF novo com inteligência artificial (o Claude) e:

- **lança sozinho** o valor e o vencimento na despesa certa, quando encontra uma única despesa aguardando valor do mesmo
  fornecedor e do mesmo mês; o PDF vira anexo da despesa;
- ou manda a fatura para **conferência**, explicando o motivo, quando não tem certeza.

As faturas ficam em **Faturas recebidas**, no menu. A tela abre no filtro **Para conferir**, e o número ao lado dele é
a quantidade de faturas esperando alguém.

## Como mandar uma fatura

Salve o PDF **solto na pasta** combinada do Drive (subpastas não são lidas). Em até uma hora ela aparece na lista. Quem
tem permissão pode clicar em **Buscar no Drive**, no alto da tela, para não esperar: o resultado aparece logo acima da
lista, explicando o que entrou e o que ficou de fora.

Para o lançamento automático funcionar:

1. O **fornecedor** precisa estar cadastrado com o **CNPJ** que aparece na fatura. Se não estiver, o sistema cadastra o
   fornecedor sozinho com os dados da fatura e manda a fatura para conferência.
2. Precisa existir a **despesa aguardando valor** do fornecedor, no mês da fatura. Em geral ela vem de uma recorrência
   do tipo **Variável (digitado)**.

## A lista de faturas

![Lista de faturas recebidas](/ajuda/faturas-lista.jpg)

Os filtros são **Para conferir** (o inicial), **Lançadas**, **Descartadas** e **Todas**; a busca procura pelo arquivo,
fornecedor, CNPJ, número do documento ou despesa. Cada linha mostra o fornecedor (ou o nome do arquivo), o que foi lido
(vencimento e mês de referência) e o valor. Nas que esperam conferência, o texto em amarelo explica o porquê; nas
lançadas, aparece a despesa que recebeu o valor.

### Situações da fatura

| Situação | O que quer dizer |
| --- | --- |
| **Lendo** | O PDF está sendo lido. Leva alguns segundos. |
| **Lançada** | O valor foi para uma despesa, pelo sistema ou por alguém. |
| **Para conferir** | O sistema não teve certeza. Alguém precisa decidir. |
| **Falha na leitura** | O PDF não pôde ser lido (protegido por senha, corrompido, grande demais). |
| **Descartada** | Não virou despesa: arquivo repetido, errado ou que não é cobrança. |

## Conferir uma fatura

Clique na fatura. A janela mostra **por que precisa de conferência** e **o que foi lido** do PDF: emissor e CNPJ,
fornecedor no cadastro, valor, vencimento, mês de referência, número do documento e a linha digitável do boleto (com
botão de copiar). Clique em **Abrir PDF** para comparar com o arquivo. As ações ficam no rodapé da janela.

![Conferência de uma fatura](/ajuda/fatura-conferir.jpg)

Depois escolha uma das ações:

### Lançar em despesa

Quando a despesa já existe (por exemplo, gerada pela recorrência).

1. Clique em **Lançar em despesa**.
2. Escolha a **Despesa**. As do fornecedor da fatura e as que aguardam valor aparecem primeiro.
3. Confira o **Valor** e o **Vencimento**, que vêm do PDF, e clique em **Lançar**.

![Janela de lançamento em despesa existente](/ajuda/fatura-lancar.jpg)

O valor e o vencimento vão para a despesa, o número do documento é preenchido se estava vazio, e o PDF vira anexo.

### Criar despesa

Quando não existe despesa esperando esta fatura (uma compra avulsa, um fornecedor novo).

1. Clique em **Criar despesa**.
2. Confira os campos, que vêm preenchidos com a leitura, escolha a **Categoria** e o **Centro de custo**.
   Enquanto a categoria não é escolhida à mão, o sistema sugere uma pelo histórico do fornecedor.
3. Clique em **Criar despesa**. A fatura passa a **Lançada**, com o link para a despesa nova, que leva o PDF anexado.

![Janela de criação de despesa a partir da fatura](/ajuda/fatura-criar-despesa.jpg)

### Ler de novo

Clique em **Ler de novo** e confirme. Útil depois de uma falha na leitura, ou depois de cadastrar o CNPJ no fornecedor ou criar a despesa
aguardando valor: o sistema lê o PDF outra vez e tenta lançar sozinho.

### Descartar

Quando o arquivo não deve virar despesa (arquivo errado, comunicado, fatura já lançada à mão). Escreva o **Motivo** e
clique em **Descartar**. A fatura sai da fila e fica no filtro **Descartadas**.

![Janela de descarte](/ajuda/fatura-descartar.jpg)

## Motivos de conferência mais comuns

| Motivo | O que fazer |
| --- | --- |
| Fornecedor novo: … foi cadastrado agora | Complete o cadastro do fornecedor (categoria das próximas despesas, e-mail) e use **Criar despesa** ou **Lançar em despesa**. |
| Nenhuma despesa aguardando valor de … para MM/AAAA | Use **Criar despesa**, ou **Lançar em despesa** se a despesa existe com outro mês ou já com valor. Se a conta é mensal, cadastre uma recorrência variável. |
| Há N despesas aguardando valor de … | Use **Lançar em despesa** e escolha a certa. |
| O documento não parece uma fatura ou boleto a pagar | Confira o PDF. Se não é cobrança, **Descartar**. |
| Não foi possível ler o valor / o CNPJ / o mês | Abra o PDF e use **Criar despesa** ou **Lançar em despesa**, digitando o que falta. |

> Arquivo idêntico a um já recebido é descartado sozinho. Arquivo acima de 20 MB não é lido: lance a despesa à mão.
