# Despesas

A despesa é uma conta a pagar: o que é, de quem, quanto, quando vence e a que mês se refere. A tela inicial do
sistema, **Contas do mês**, mostra as despesas que vencem no mês; a **Lista de despesas** (no menu ☰, em Financeiro) mostra
todas, com busca e filtros.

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

## Contas do mês

![Contas do mês, agrupadas por categoria](/ajuda/despesas-mes.jpg)

É a tela que abre depois de entrar. Mostra as contas que **vencem** no mês escolhido, separadas por categoria. As
canceladas ficam de fora. Ela se atualiza sozinha a cada 20 segundos: se outra pessoa pagar ou aprovar uma conta, a
mudança aparece sem recarregar a página.

- **Mês**: use as setas ‹ › ao lado do nome do mês, ou clique no nome para escolher outro mês e ano. **Ir para o mês
  atual** volta para hoje. O endereço da página guarda o mês (`?mes=2027-01`), então dá para mandar o link de um mês.

![Escolha do mês](/ajuda/despesas-mes-seletor.jpg)

- **Resumo**: o cartão **Total do mês** soma tudo o que vence no mês (o pago, com juros ou desconto, mais o que falta
  pagar), com a barra de quanto já foi quitado (pela quantidade de contas). Ao lado: o **pago**, o **pendente** com o
  que está em atraso em vermelho, quantas estão **em aprovação** (e quantas foram recusadas) e quantas estão **sem
  valor**.
- **Atrasadas de meses anteriores**: se alguma conta de um mês anterior continua sem pagamento, um aviso vermelho
  aparece no alto, com o botão **Ver atrasadas**. Elas não entram nos totais do mês mostrado.
- **Filtros**: **Todas**, **Pendentes** (ainda não pagas), **Atrasadas**, **Pagas** e **Em aprovação** (esperando ou
  recusadas), com a quantidade de cada um.
- **Categorias**: cada cartão é uma categoria principal. As subcategorias aparecem como cartões dentro dele, com a cor
  e o desenho iguais, em quantos níveis houver (Setor de Tecnologia › Software › Nuvem). Em cada cartão ficam primeiro
  as contas lançadas na própria categoria e, embaixo, os cartões das subcategorias; o total do cartão soma tudo o que
  está dentro dele. Cada cartão mostra o total, a barra do que já foi pago e quanto está pago, pendente e atrasado.
  Clique no nome para recolher ou abrir; o sistema lembra dos que você recolheu neste navegador. **+ Conta**, no pé do
  cartão, lança uma despesa já nessa categoria.

Em cada linha:

| Coluna | O que mostra |
| --- | --- |
| **Círculo** | Clique no círculo vazio para **registrar o pagamento**. Verde com ✓ é conta paga: clique nele para **estornar** o pagamento (pede o motivo). Tracejado quer dizer que ainda não dá para pagar: passe o mouse para ver o motivo (sem valor, esperando aprovação, recusada ou seu perfil não registra pagamentos). |
| **Conta** | A descrição, o fornecedor e o nº do documento. Clique para editar (ou para abrir a página da despesa, para quem só consulta e nas pagas). |
| **Vencimento** | Em vermelho quando está atrasada. |
| **Tipo** | **Fixa**, **Variável** ou **Integração** para as que vêm de uma recorrência; **Avulsa** para as lançadas uma a uma. |
| **Status** | Pendente, Atrasada, Paga, Sem valor, Em aprovação ou Recusada (passe o mouse para ver o motivo da recusa). |
| **Valor** | O valor da despesa; nas pagas, o valor do pagamento (e, embaixo, o da despesa, se for diferente). |
| **Ações** | 👍 e 👎 aprovam ou recusam (só para quem aprova, nas que esperam aprovação); o lápis edita (ou o olho abre a página da despesa); o ⊗ cancela, pedindo o motivo. |

![Registrar o pagamento pelo círculo](/ajuda/despesas-mes-pagar.jpg)

### Mover contas para outro mês

Para adiar uma ou mais contas, clique em **Selecionar**, acima das categorias, e toque nas contas (as pagas não podem
ser marcadas). Embaixo da tela aparece uma barra com quantas estão marcadas e quanto somam; **Todas** marca as do filtro
que está na tela. Clique em **Mover para outro mês** e escolha o mês. As contas saem do mês e aparecem no escolhido; se
alguma não pôde mudar, o aviso diz qual e por quê. **Cancelar** (ou a tecla Esc) sai da seleção.

- O **vencimento** vai para o mesmo dia no mês escolhido. Se o dia não existe (31 em fevereiro, por exemplo), vai para o
  último dia do mês.
- A **competência** não muda: ela é o mês a que a conta se refere. Se quiser mudá-la também, edite a despesa.
- Contas **pagas** e **canceladas** não mudam de mês. Para mover uma paga, estorne o pagamento antes.
- A mudança fica na trilha de ações, como qualquer edição.

Na **Lista de despesas** dá para fazer o mesmo: clique em **Selecionar**, toque nas linhas e use **Mover para outro mês**.

![Contas marcadas e a janela de mover para outro mês](/ajuda/despesas-mes-mover.jpg)

No alto, **+ Despesa** lança uma conta nova. A **Lista de despesas**, a **Importação de planilha** e as outras seções
ficam no menu **☰**.

## Lista de despesas

![Lista de despesas](/ajuda/despesas-lista.jpg)

A **Lista de despesas** (menu ☰ › Financeiro) mostra as despesas de todos os meses, com busca, filtros e ordenação. Os
botões no alto separam por situação, com quantas despesas há em cada um: **Em aberto** (o inicial, com as que aguardam
valor e as a pagar), **Atrasadas**, **Aguardando valor**, **Pagas**, **Canceladas** e **Todas**. Com a aprovação
ligada, aparece também **Para aprovar**.

- **Buscar**: o campo de busca procura pela descrição, pelo nome do fornecedor e pelo número do documento.
- **Ordenar**: escolha em **Ordenar por** (vencimento, valor, descrição ou competência).
- **Total**: acima da lista aparecem quantas despesas há e a soma delas, já com a busca e os filtros.
- **Abrir**: clique no nome da despesa para ver a página dela. O lápis abre a edição e o ✕ cancela, como nas contas do
  mês; o círculo registra o pagamento.
- **Páginas**: a lista mostra 50 despesas por vez; **Próxima** e **Anterior** ficam no fim.

A busca, os filtros, a ordem e a página ficam no endereço da página: dá para voltar, recarregar ou mandar o link para
alguém e a lista abre do mesmo jeito. Ao sair da página de uma despesa por **Lista de despesas**, a lista volta como estava.

### Filtros

Clique em **Filtros** para filtrar por **Fornecedor**, **Categoria**, **Centro de custo**, **Aprovação**,
**Recorrência**, **Planilha importada**, período de **vencimento** e período de **competência**. O número ao lado de
**Filtros** diz quantos estão ligados; **Limpar filtros** tira todos. Escolher uma categoria (Telefonia) traz também
as que estão dentro dela, em qualquer nível (Linhas móveis, Internet).

![Filtros da lista de despesas](/ajuda/despesas-filtros.jpg)

> Exemplo: para saber quanto a empresa pagou de telefonia no trimestre, abra a **Lista de despesas**, clique em
> **Pagas**, filtre a categoria **Telefonia** e o período de competência. O total aparece acima da lista.

### Exportar

**Exportar**, no alto da lista, baixa as despesas em **Excel (.xlsx)** ou **CSV**: a aba, a busca, os filtros e a ordem
que estão na tela, com todas as páginas. A planilha tem uma linha por despesa, com fornecedor e CNPJ, categoria, centro
de custo, competência, vencimento, valor, situação, aprovação, o pagamento (data, valor e conta), o número do documento,
a recorrência e as observações. No Excel, valores e datas já vêm como número e data, prontos para somar e ordenar; o CSV
usa ponto e vírgula, como o Excel em português espera.

Cada exportação fica registrada na **Trilha de ações**, com quem exportou, o formato, quantas linhas e os filtros.

## Lançar uma despesa

1. Clique em **+ Despesa**, no alto das contas do mês ou da lista de despesas (ou em **+ Conta**, no pé do cartão de
   uma categoria).
2. Preencha:
   - **Descrição**: o que é a conta, por exemplo "Aluguel da sede (12/2026)".
   - **Fornecedor**: quem cobra. Se não está na lista, clique no **+** ao lado do campo (veja abaixo).
   - **Categoria**: obrigatória. Veja abaixo como funciona a sugestão.
   - **Valor**: no formato `1.234,56`. Se ainda não sabe, deixe em branco: a despesa fica "sem valor".
   - **Vencimento**: obrigatório. Vem com o dia de hoje no mês que está na tela.
   - **Centro de custo**: a área que arca com a despesa.
   - **Nº do documento**: número da nota fiscal, do boleto ou da fatura.
   - **Competência**: o mês a que a despesa se refere. Em branco, o sistema usa o mês do vencimento.
   - **Anexos**: o boleto, a nota ou o contrato (PDF, imagem, XML ou planilha, até 10 MB cada).
3. Clique em **Salvar**. A conta aparece no mês do vencimento.

![Janela de nova despesa](/ajuda/despesas-mes-nova.jpg)

Para **editar**, clique no nome da conta ou no lápis: abre a mesma janela, com os anexos já enviados (clique para abrir;
**Remover** tira o anexo ao salvar). Se a despesa foi recusada, o motivo aparece no alto: corrija e salve para ela voltar
à aprovação. **Detalhes** abre a página da despesa, com a aprovação e os pagamentos; **Cancelar despesa** cancela,
pedindo o motivo.

Pela lista de despesas, a janela é a mesma. Aqui, com a categoria já sugerida pela descrição:

![Janela de nova despesa, aberta pela lista, com a categoria sugerida](/ajuda/despesa-nova.jpg)

### Cadastrar sem sair da despesa

Se o fornecedor ou o centro de custo ainda não existe, clique no **+** ao lado do campo. Abre uma janela pequena com o
nome (e o CNPJ/CPF ou o código); ao clicar em **Cadastrar**, o novo cadastro é salvo e já fica escolhido na despesa, sem
perder o que você já tinha preenchido. O **+** também aparece em **Conta de pagamento**, ao registrar um pagamento, nas
recorrências e ao lançar uma fatura recebida. Categoria nova se cadastra em **Cadastros › Categorias**,
onde se escolhe a categoria de cima.

O **+** só aparece para quem pode criar cadastros (Administrador e Financeiro, nos perfis prontos).

![Janela de novo fornecedor, aberta pelo + do formulário de despesa](/ajuda/despesa-novo-fornecedor.jpg)

### Categoria sugerida

Enquanto você digita a **Descrição** ou ao escolher o **Fornecedor**, o sistema sugere a categoria e explica de onde veio a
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

Para trazer de uma vez as despesas que vocês controlavam em planilha (inclusive as já pagas), abra **Importar
planilha** no menu ☰. O item aparece para quem tem a permissão "Importar despesas de planilha" (o perfil
Financeiro já vem com ela). São três etapas, e nada é gravado antes da última.

**1. Arquivo.** Escolha a planilha e clique em **Enviar e continuar**. Vale em Excel (.xlsx), LibreOffice (.ods) ou CSV, até 5 MB e 2.000 linhas. Uma despesa por
linha, com os nomes das colunas na primeira linha; só a primeira aba é lida. Pode ser a planilha que vocês já usam.
Se preferir começar do zero, clique em **Planilha-modelo**, no alto da página: ela vem com as colunas, dois exemplos e uma aba
explicando cada coluna.

![Primeira etapa: envio da planilha](/ajuda/importar-arquivo.jpg)

**2. Colunas.** O sistema mostra as primeiras linhas da planilha e já escolhe as colunas cujos nomes reconhece
("Histórico" vira Descrição, "Valor (R$)" vira Valor, "Favorecido" vira Fornecedor). Confira e escolha as que faltam;
o que ficar em "Não importar" é ignorado. Só **Descrição** e **Vencimento** são obrigatórias. Clique em **Ver a
prévia**; **Trocar o arquivo** volta à primeira etapa.

| Coluna | Como é lida |
| --- | --- |
| **Fornecedor** e **CNPJ ou CPF** | Procura pelo CNPJ/CPF e, sem ele, pelo nome, sem diferenciar maiúsculas e acentos. Fornecedor que não existe é cadastrado. |
| **Categoria** | Pelo nome, ou o caminho "Pai › Filha", com quantos níveis precisar (também vale "Pai > Filha"). Categoria que não existe é cadastrada. Se a planilha não tem categoria, escolha uma em **Categoria para as linhas sem categoria**. |
| **Centro de custo** | Pelo código ou pelo nome. O que não existe é cadastrado. |
| **Valor** | `1.234,56`, `R$ 1.234,56` ou número do Excel. Em branco, a despesa entra aguardando valor. |
| **Vencimento**, **Pago em** | Datas como `10/01/2026`, `10/1/26` ou `2026-01-10`. |
| **Competência** | `01/2026`, `jan/2026` ou uma data. Em branco, usa o mês do vencimento. |
| **Pago em**, **Valor pago**, **Conta** | Com "Pago em" preenchido, a despesa entra **já paga**, com o pagamento registrado. Valor pago em branco é igual ao valor; a conta que não existe é cadastrada. |

![Segunda etapa: qual coluna é qual](/ajuda/importar-colunas.jpg)

**3. Prévia.** Mostra quantas despesas entram, quantas já pagas, o valor total, os **cadastros novos** que serão criados e
as **linhas que ficam de fora**, com o número da linha na planilha e o motivo. Confira com atenção os cadastros novos: um
fornecedor escrito de outro jeito ("Nuvem Telecom" e "Nuvem Telecom S.A.") vira um cadastro a mais. Nesse caso, corrija a
planilha e envie de novo (ou use **Voltar às colunas** para trocar uma coluna). Clique em **Importar** e confirme para
gravar; quando nenhuma linha pode entrar, o botão fica desativado.

![Terceira etapa: prévia antes de importar](/ajuda/importar-previa.jpg)

Depois de importar, o resultado aparece no alto da página, com o link **Ver as despesas importadas** (a lista filtrada
pelas despesas daquela planilha), e a página volta à primeira etapa para a próxima planilha.

- **Não duplica.** Linha com a mesma descrição, valor e vencimento de uma despesa que já está no sistema fica de fora.
  Dá para importar de novo a mesma planilha depois de corrigir as linhas com erro: só as que faltavam entram.
- **Aprovação.** Despesas em aberto seguem a regra de aprovação, como as lançadas à mão. As que já foram pagas entram
  pagas, sem passar pela aprovação.
- **Pagamentos.** Linhas com "Pago em" só entram para quem também pode registrar pagamentos.
- **Histórico.** No pé da página de importação ficam as dez últimas planilhas importadas: o arquivo enviado (clique
  para baixar), quem importou, quantas despesas entraram, **Ver despesas** e as linhas que ficaram de fora, com o motivo
  (clique em "linhas ficaram de fora" para abrir a lista).

## Ver uma despesa

Clique no nome de uma despesa na lista (ou em **Detalhes**, na janela de edição) para abrir a página dela. No alto
ficam a situação, o valor e os botões do que dá para fazer com ela, conforme a situação e o seu perfil: **Aprovar**,
**Recusar**, **Registrar pagamento**, **Importar valor**, **Editar**, **Estornar pagamento** e **Cancelar despesa**.

![Página de uma despesa](/ajuda/despesa-ver.jpg)

Abaixo vêm:

- **Dados**: fornecedor, categoria, centro de custo, vencimento, competência, a recorrência que gerou a despesa (o nome
  abre a recorrência, para quem pode editá-la), quem lançou e quando, observações e anexos (clique para abrir; o link
  vale 30 minutos).
- **Aprovação**: quando a despesa passa por aprovação, quem aprovou ou recusou, quando e o motivo da recusa.
- **Pagamentos**: os pagamentos registrados, inclusive os estornados (veja o capítulo Pagamentos).

Nas despesas cujo valor vem de uma integração, **Importar valor** (ou **Valor da integração**, para quem não importa)
abre as tentativas de importação, como o ícone de integração das contas do mês (veja o capítulo Recorrências e
integrações).

## Editar

Clique em **Editar** (ou no lápis da linha), mude o que precisa e clique em **Salvar**. Despesa **paga** ou
**cancelada** não pode ser editada. Para corrigir uma despesa paga, estorne o pagamento antes.

Com a aprovação ligada, mudar o valor ou o fornecedor de uma despesa aprovada a devolve para aprovação.

## Cancelar

Use quando a conta não vai mais ser paga (serviço cancelado, cobrança indevida, lançamento em duplicidade).

1. Na lista ou nas contas do mês, clique no ✕ da linha; na página da despesa, em **Cancelar despesa**.
2. Escreva o **Motivo** e confirme em **Cancelar despesa**. Para desistir, clique em **Voltar**.

![Janela de cancelamento](/ajuda/despesa-cancelar.jpg)

A despesa sai das contas em aberto, mas continua na lista, em **Canceladas**, com o motivo. Despesa paga não pode ser
cancelada: estorne o pagamento antes.

> Nada é excluído no CPO Flow. Uma despesa lançada errado é cancelada com motivo, e fica o registro de quem lançou e de
> quem cancelou.
