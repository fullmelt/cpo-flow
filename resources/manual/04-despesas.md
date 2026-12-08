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
custo**, período de **vencimento** e período de **competência**. Escolher uma categoria principal (Telefonia) traz também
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
