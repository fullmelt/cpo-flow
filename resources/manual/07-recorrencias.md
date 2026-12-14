# Recorrências e integrações

A recorrência é uma conta que se repete todo mês: aluguel, telefonia, licenças de software. Cadastrada uma vez, o
sistema cria sozinho a despesa de cada mês. Fica em **Financeiro › Recorrências**.

![Lista de recorrências](/ajuda/recorrencias-lista.jpg)

Cada linha mostra a descrição, o fornecedor e a categoria, a regra do vencimento ("Dia 10 do mês seguinte") e o
período. À direita fica o valor: o valor fixo em reais, **Variável (digitado)** ou o nome da integração de onde vem o
valor. Use a busca para achar pela descrição, fornecedor ou categoria, e os botões **Ativas**, **Inativas** e
**Todas** para filtrar.

## Os três tipos de valor

| O valor é | Quando usar | Como a despesa nasce |
| --- | --- | --- |
| **Fixo** | O valor é o mesmo todo mês (aluguel, mensalidade). | Já **a pagar**, com o valor. |
| **Variável (digitado)** | Muda todo mês e chega numa conta (energia, telefonia). | **Aguardando valor**. Alguém digita o valor quando a conta chega, ou a fatura do Drive preenche sozinha. |
| **Vem de integração** | O valor sai de um sistema com API (CloudTalk). | **Aguardando valor**. O sistema busca o valor depois que o mês fecha. |

## Cadastrar uma recorrência

1. Clique em **+ Recorrência**, no alto da tela.
2. Preencha o que vai em cada despesa gerada: **Descrição**, **Fornecedor**, **Categoria**, **Centro de custo** e
   **Observações**. Cada despesa recebe o mês no fim da descrição: "Aluguel da sede (12/2026)". Ao digitar a
   descrição, o sistema sugere a categoria (como no lançamento de despesa). O **+** ao lado do fornecedor e do centro
   de custo cadastra um novo sem sair da janela.
3. Em **O valor é**, escolha **Fixo**, **Variável (digitado)** ou **Vem de integração**:
   - **Fixo**: informe o **Valor mensal**.
   - **Vem de integração**: escolha a **Integração**.
4. Depois:
   - **Dia do vencimento**: de 1 a 31. Nos meses mais curtos vira o último dia (31 vira 28 em fevereiro).
   - **Vence**: **No próprio mês** ou **No mês seguinte**. Contas de consumo (a telefonia de novembro, paga em
     dezembro) vencem no mês seguinte.
   - **Primeiro mês** e **Último mês**: o período. Sem último mês, a recorrência não tem fim.
   - **Ativa**: desmarque para parar de gerar despesas.
5. Clique em **Salvar**.

![Formulário de recorrência](/ajuda/recorrencia-form.jpg)

Ao salvar, o sistema gera na hora as despesas que faltam e avisa quantas criou. Depois, todo dia de madrugada, ele
confere as recorrências ativas e cria as despesas até o mês seguinte ao atual. Nunca cria duas despesas do mesmo mês.

> **Atenção ao primeiro mês.** Se o **Primeiro mês** estiver no passado, o sistema cria as despesas de todos os meses
> desde então. Para uma conta que já vinha sendo lançada à mão, comece no mês seguinte ao último lançado.

### Mudar ou encerrar uma recorrência

Clique na recorrência, altere e clique em **Salvar**. A janela mostra quantas despesas ela já gerou. As mudanças valem
para as despesas que ainda vão ser geradas; as que já existem não mudam (edite cada uma nas contas do mês, se
precisar). Para encerrar, preencha o **Último mês** ou desmarque **Ativa**. Nada é excluído.

No detalhe de uma despesa gerada por recorrência, o nome da recorrência é um link que abre esta janela.

## Valores que vêm de integração

Hoje há uma integração de valor: o **CloudTalk**, a telefonia. O valor é a soma das licenças do mês (informadas na
configuração da integração) mais o custo das ligações, que o sistema lê na API do CloudTalk. A cobrança é em dólar ou
euro, e o sistema converte para reais pela **PTAX de venda** do Banco Central no último dia útil do mês, mais o
acréscimo configurado (IOF e spread do cartão).

**Quando o valor chega:** todo dia, de madrugada, o sistema tenta buscar o valor das despesas de integração cujo mês já
terminou. Se falhar, tenta de novo no dia seguinte. O mês em curso nunca é buscado, porque o valor ainda não fechou.

### Buscar o valor na hora

Nas contas do mês, a despesa de uma integração tem o ícone de integração ao lado dos outros botões. Na que está
aguardando valor ele aparece em destaque, com a dica "Importar valor (CloudTalk)". Clique nele para abrir a janela do
valor e clique em **Importar valor**. Se der certo, a despesa recebe o valor em reais e passa para **a pagar**; se der
errado, o motivo aparece na própria janela. O botão só aparece para quem pode executar integrações e enquanto a despesa
está aguardando valor.

![Janela do valor da integração, antes de importar](/ajuda/importar-valor.jpg)

### As tentativas de importação

A mesma janela lista cada tentativa, automática ou pelo botão, da mais nova para a mais antiga: quando foi, quem
importou (ou "Automática"), o valor na moeda original (com as licenças e o número de ligações), a cotação usada, o
acréscimo, o valor em reais, e o erro quando falhou. Nas despesas já com valor, o ícone continua lá só para consultar.

![Tentativas de importação, uma recusada e outra que deu certo](/ajuda/despesa-importacoes.jpg)

Erros comuns:

- **"O CloudTalk recusou as credenciais"**: a chave da API mudou ou foi revogada. Um administrador confere em
  Administração › Integrações.
- **"Não foi possível conectar"**: o CloudTalk ou o Banco Central estavam fora do ar. O sistema tenta de novo amanhã; ou
  clique no ícone e em **Importar valor** mais tarde.
- **"O mês ainda não terminou"**: espere o mês virar.

Se precisar, dá para digitar o valor à mão: abra a despesa nas contas do mês e preencha o **Valor**.
