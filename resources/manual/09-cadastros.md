# Cadastros

Os cadastros ficam no menu **Cadastros**: fornecedores, categorias, centros de custo e contas de pagamento. É uma tela
só, com uma aba para cada tipo. Todos os perfis consultam; Administrador e Financeiro criam e editam.

As quatro abas funcionam do mesmo jeito: a lista com busca, os botões **Ativos**, **Inativos** e **Todos** (com
quantos há em cada um), o botão **+ Novo** no alto e, para editar, um clique na linha. A criação e a edição abrem numa
janela, sem sair da lista. À direita de cada linha aparece quanto o cadastro é usado ("14 despesas").

Também dá para cadastrar sem sair da despesa ou da recorrência: o **+** ao lado dos campos Fornecedor, Centro de custo
e Pago com abre um cadastro rápido (veja o capítulo Despesas).

> **Nenhum cadastro é excluído.** O que não se usa mais é **desativado**: some das listas de escolha das despesas novas,
> mas continua nas despesas antigas e nos relatórios.

## Fornecedores

Quem cobra as despesas.

![Lista de fornecedores](/ajuda/fornecedores.jpg)

Campos: **Nome** (obrigatório), **CNPJ ou CPF**, **E-mail**, **Telefone**, **Observações** e **Ativo**.

![Cadastro de fornecedor](/ajuda/fornecedor-form.jpg)

> **Cadastre o CNPJ.** É pelo CNPJ que o sistema reconhece o fornecedor nas faturas que chegam pelo Drive. Fornecedor
> sem CNPJ faz a fatura ir para conferência.

Fornecedores cadastrados automaticamente a partir de uma fatura trazem nas observações "Cadastrado automaticamente a
partir da fatura…". Vale conferir e completar os dados.

## Categorias

Classificam as despesas para o painel e os relatórios (aluguel, telefonia, software…). Uma categoria pode ficar
dentro de outra, em quantos níveis precisar: "Setor de Tecnologia › Software › Nuvem". Na lista, cada uma aparece
com o caminho inteiro, logo abaixo da categoria de cima.

![Lista de categorias](/ajuda/categorias.jpg)

Campos: **Nome**, **Dentro de** (em branco para uma categoria principal; escolha outra categoria para criar uma
subcategoria) e **Ativa**. Na lista, a categoria principal aparece em maiúsculas com o quadradinho da cor dela (a
mesma dos cartões das contas do mês); as subcategorias vêm logo abaixo, recuadas, com o quadradinho vazado.

Para reorganizar, edite a categoria e troque o **Dentro de**: as subcategorias dela e as despesas vão junto. Por
exemplo, para juntar "Software" (com as subcategorias dela) em "Setor de Tecnologia", edite "Software" e escolha
"Setor de Tecnologia". Uma categoria não pode ficar dentro dela mesma nem de uma subcategoria dela.
Duas categorias com o mesmo nome no mesmo lugar não são aceitas ("Software" e "software" dentro de "Setor de
Tecnologia", por exemplo): edite a que já existe.

O uso à direita conta as despesas e recorrências da própria categoria (as das subcategorias contam nelas). A busca
procura pelo caminho inteiro: "tecnologia" traz "Setor de Tecnologia" e tudo o que está dentro dela, cada uma com o
caminho completo.

### Excluir uma categoria

Clique no **⊗** no fim da linha, ou em **Excluir** na janela de edição. A janela diz o que acontece antes de confirmar:

- Se a categoria tem despesas (pagas e canceladas também) ou recorrências, escolha em **Passar as despesas e
  recorrências para** a categoria que fica com elas. A aprovação das despesas não muda.
- As subcategorias dela sobem um nível: ficam dentro da categoria de cima dela, ou viram principais.
- A exclusão não se desfaz e fica na trilha de ações, com cada despesa que mudou de categoria. Para só tirar uma
  categoria da escolha nas despesas novas, desmarque **Ativa** em vez de excluir.

Exclui quem edita cadastros; se a categoria está em uso, é preciso também poder editar despesas (sem isso, o **⊗** nem
aparece). Fornecedores, centros de custo e contas de pagamento não se excluem: desative.

![Excluir categoria](/ajuda/categoria-excluir.jpg)

![Cadastro de subcategoria](/ajuda/categoria-form.jpg)

Nas contas do mês, cada subcategoria vira um cartão dentro do cartão da categoria de cima. No painel, o gasto das
subcategorias soma na categoria principal. No filtro da lista de despesas, escolher uma categoria traz também as que
estão dentro dela.

## Centros de custo

As áreas da empresa que arcam com as despesas (Administrativo, Comercial, Operação…). Campos: **Código** (opcional e
único, como "ADM"), **Nome** e **Ativo**. Nas outras telas o centro aparece como "ADM · Administrativo".

![Lista de centros de custo](/ajuda/centros-de-custo.jpg)

## Contas de pagamento

As contas e cartões usados para pagar. Aparecem no campo **Pago com** do registro de pagamento. Campos: **Nome** (por
exemplo "Itaú conta corrente"), **Tipo** (**Conta bancária**, **Cartão de crédito**, **Caixa (dinheiro)** ou **Outro**),
**Observações** e **Ativa**.

![Lista de contas de pagamento](/ajuda/contas-de-pagamento.jpg)
