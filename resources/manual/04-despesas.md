# Despesas

A despesa é uma conta a pagar: o que é, de quem, quanto, quando vence e a que mês se refere. Fica em **Financeiro ›
Despesas**. O número em vermelho ao lado do menu é a quantidade de despesas atrasadas.

## Situações de uma despesa

| Situação | O que quer dizer |
| --- | --- |
| **Aguardando valor** | A despesa existe, mas o valor ainda não é conhecido (a conta não chegou). |
| **A pagar** | Tem valor e ainda não foi paga. |
| **Atrasada** | Está a pagar e o vencimento já passou. Aparece em vermelho. |
| **Paga** | O pagamento foi registrado, com comprovante. |
| **Cancelada** | Não vai ser paga. Fica no histórico, com o motivo. |

O sistema muda a situação sozinho: quando você informa o valor, a despesa passa de "aguardando valor" para "a pagar";
ao registrar o pagamento, vira "paga".

Se a aprovação estiver ligada, a coluna **Aprovação** mostra também se a despesa está **Aguardando aprovação**,
**Aprovada** ou **Recusada**. Despesa que espera aprovação ou foi recusada não pode ser paga (veja o capítulo Aprovação
de despesas).

## A lista de despesas

![Lista de despesas](/ajuda/despesas-lista.jpg)

As abas no alto separam as despesas por situação: **Em aberto** (a aba inicial, com as que aguardam valor e as a pagar),
**Atrasadas**, **Aguardando valor**, **Pagas**, **Canceladas** e **Todas**. Com a aprovação ligada, aparece também a aba
**Para aprovar**.

- **Buscar**: o campo de busca procura pela descrição e pelo número do documento.
- **Ordenar**: clique no título de **Vencimento**, **Competência** ou **Valor**.
- **Total**: o rodapé da coluna Valor soma as despesas que estão na tela, já com os filtros aplicados.
- **Mais colunas**: o botão de colunas, ao lado da busca, mostra Fornecedor, Competência e Nº do documento.
- **Abrir**: clique numa linha para ver a despesa.

### Filtros

Clique no ícone de funil para filtrar por **Situação**, **Aprovação**, **Fornecedor**, **Categoria**, **Recorrência**, **Centro de
custo**, **Planilha importada**, período de **vencimento** e período de **competência**. Escolher uma categoria principal (Telefonia) traz também
as subcategorias dela (Linhas móveis, Internet).

![Filtros da lista de despesas](/ajuda/despesas-filtros.jpg)

> Exemplo: para saber quanto a empresa pagou de telefonia no trimestre, abra a aba **Pagas**, filtre a categoria
> **Telefonia** e o período de competência. O total aparece no rodapé.

## Lançar uma despesa

1. Clique em **Nova despesa**.
2. Preencha a seção **Despesa**:
   - **Descrição**: o que é a conta, por exemplo "Aluguel da sede (12/2026)".
   - **Fornecedor**: quem cobra. Se não está na lista, cadastre antes em Cadastros › Fornecedores.
   - **Categoria**: obrigatória. Veja abaixo como funciona a sugestão.
   - **Centro de custo**: a área que arca com a despesa.
   - **Nº do documento**: número da nota fiscal, do boleto ou da fatura.
3. Em **Valor e datas**:
   - **Valor**: no formato `1.234,56`. Se ainda não sabe, deixe em branco: a despesa fica "aguardando valor".
   - **Vencimento**: obrigatório.
   - **Competência**: o mês a que a despesa se refere. Em branco, o sistema usa o mês do vencimento.
4. Em **Observações e anexos**, anexe o boleto, a nota ou o contrato (PDF, imagem, XML ou planilha, até 10 MB cada).
5. Clique em **Criar**. A despesa abre já salva.

![Formulário de nova despesa, com a categoria sugerida](/ajuda/despesa-nova.jpg)

### Categoria sugerida

Quando você sai do campo **Descrição** ou escolhe o **Fornecedor**, o sistema sugere a categoria e explica de onde veio a
sugestão, logo abaixo do campo:

- **pelo histórico**: despesas com a mesma descrição já foram lançadas nessa categoria;
- **pelo fornecedor**: as despesas anteriores do fornecedor costumam ir para essa categoria;
- **pelo Claude**: quando não há histórico, a inteligência artificial sugere pela descrição (só se a integração do
  Claude estiver ativa). Confira antes de salvar.

A sugestão nunca troca uma categoria que você escolheu à mão.

### Competência ou vencimento?

A **competência** é o mês do consumo; o **vencimento** é o dia de pagar. A conta de telefone de novembro, que vence em
10 de dezembro, tem competência 11/2026 e vencimento 10/12/2026. O painel e os relatórios de gasto usam a competência; a
lista de contas a pagar usa o vencimento.

## Importar uma planilha

Para trazer de uma vez as despesas que vocês controlavam em planilha (inclusive as já pagas), clique em **Importar
planilha**, no alto da lista. O botão aparece para quem tem a permissão "Importar despesas de planilha" (o perfil
Financeiro já vem com ela). São três etapas, e nada é gravado antes da última.

**1. Arquivo.** Envie a planilha em Excel (.xlsx), LibreOffice (.ods) ou CSV, até 5 MB e 2.000 linhas. Uma despesa por
linha, com os nomes das colunas na primeira linha; só a primeira aba é lida. Pode ser a planilha que vocês já usam.
Se preferir começar do zero, clique em **Baixar planilha-modelo**: ela vem com as colunas, dois exemplos e uma aba
explicando cada coluna.

![Primeira etapa: envio da planilha](/ajuda/importar-arquivo.jpg)

**2. Colunas.** O sistema mostra as primeiras linhas da planilha e já escolhe as colunas cujos nomes reconhece
("Histórico" vira Descrição, "Valor (R$)" vira Valor, "Favorecido" vira Fornecedor). Confira e escolha as que faltam;
o que ficar em "Não importar" é ignorado. Só **Descrição** e **Vencimento** são obrigatórias.

| Coluna | Como é lida |
| --- | --- |
| **Fornecedor** e **CNPJ ou CPF** | Procura pelo CNPJ/CPF e, sem ele, pelo nome, sem diferenciar maiúsculas e acentos. Fornecedor que não existe é cadastrado. |
| **Categoria** | Pelo nome, ou "Pai › Filha" (também vale "Pai > Filha"). Categoria que não existe é cadastrada. Se a planilha não tem categoria, escolha uma em **Categoria para as linhas sem categoria**. |
| **Centro de custo** | Pelo código ou pelo nome. O que não existe é cadastrado. |
| **Valor** | `1.234,56`, `R$ 1.234,56` ou número do Excel. Em branco, a despesa entra aguardando valor. |
| **Vencimento**, **Pago em** | Datas como `10/01/2026`, `10/1/26` ou `2026-01-10`. |
| **Competência** | `01/2026`, `jan/2026` ou uma data. Em branco, usa o mês do vencimento. |
| **Pago em**, **Valor pago**, **Conta** | Com "Pago em" preenchido, a despesa entra **já paga**, com o pagamento registrado. Valor pago em branco é igual ao valor; a conta que não existe é cadastrada. |

![Segunda etapa: qual coluna é qual](/ajuda/importar-colunas.jpg)

**3. Prévia.** Mostra quantas despesas entram, quantas já pagas, o valor total, os **cadastros novos** que serão criados e
as **linhas que ficam de fora**, com o número da linha na planilha e o motivo. Confira com atenção os cadastros novos: um
fornecedor escrito de outro jeito ("Nuvem Telecom" e "Nuvem Telecom S.A.") vira um cadastro a mais. Nesse caso, corrija a
planilha e envie de novo. Clique em **Importar** para gravar.

![Terceira etapa: prévia antes de importar](/ajuda/importar-previa.jpg)

Depois de importar, a lista abre filtrada pelas despesas daquela planilha.

- **Não duplica.** Linha com a mesma descrição, valor e vencimento de uma despesa que já está no sistema fica de fora.
  Dá para importar de novo a mesma planilha depois de corrigir as linhas com erro: só as que faltavam entram.
- **Aprovação.** Despesas em aberto seguem a regra de aprovação, como as lançadas à mão. As que já foram pagas entram
  pagas, sem passar pela aprovação.
- **Pagamentos.** Linhas com "Pago em" só entram para quem também pode registrar pagamentos.
- **Histórico.** No pé da página de importação ficam as últimas planilhas importadas: o arquivo enviado (clique para
  baixar), quem importou, quantas despesas entraram e as linhas que ficaram de fora, com o motivo.

## Ver uma despesa

A página da despesa mostra todos os dados, quem lançou e quando, e os anexos (clique para abrir; o link vale 30 minutos).
No alto ficam os botões do que dá para fazer com ela, conforme a situação e o seu perfil.

![Página de uma despesa](/ajuda/despesa-ver.jpg)

Abaixo dos dados ficam as abas:

- **Pagamentos**: os pagamentos registrados, inclusive os estornados (veja o capítulo Pagamentos).
- **Importações**: só nas despesas cujo valor vem de uma integração (veja o capítulo Recorrências e integrações).

## Editar

Clique em **Editar**, mude o que precisa e clique em **Salvar alterações**. Despesa **paga** ou **cancelada** não pode
ser editada. Para corrigir uma despesa paga, estorne o pagamento antes.

Com a aprovação ligada, mudar o valor ou o fornecedor de uma despesa aprovada a devolve para aprovação.

## Cancelar

Use quando a conta não vai mais ser paga (serviço cancelado, cobrança indevida, lançamento em duplicidade).

1. Na lista, abra o menu **⋮** da linha; na página da despesa, abra o menu **⋮** ao lado dos botões.
2. Clique em **Cancelar despesa**.
3. Escreva o **Motivo** e confirme em **Cancelar despesa**. Para desistir, clique em **Voltar**.

![Janela de cancelamento](/ajuda/despesa-cancelar.jpg)

A despesa sai das contas em aberto, mas continua na aba **Canceladas**, com o motivo. Despesa paga não pode ser
cancelada: estorne o pagamento antes.

> Nada é excluído no CPO Flow. Uma despesa lançada errado é cancelada com motivo, e fica o registro de quem lançou e de
> quem cancelou.
