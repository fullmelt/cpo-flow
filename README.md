# CPO Flow

Controle interno de despesas da Unicpo: lançamento de despesas, registro de pagamentos com comprovante,
despesas recorrentes de valor variável importadas de sistemas terceiros (CloudTalk e outros), faturas em PDF lidas
automaticamente de uma pasta do Google Drive e painel de acompanhamento.

Uso interno do time financeiro, com 2FA obrigatório e trilha de auditoria de acessos e de ações.

## Situação

| Fase | Conteúdo | Situação |
| --- | --- | --- |
| 1. Base | Login com 2FA, perfis, usuários, auditoria, temas, Railway, CI | Feita |
| 2. Cadastros e despesas | Fornecedores, categorias, centros de custo, despesas, pagamentos, anexos | Feita |
| 3. Recorrências e integrações | Recorrências, conector do CloudTalk com câmbio pela PTAX | Feita |
| 3b. Faturas do Drive | Pasta do Google Drive lida de hora em hora, leitura do PDF pela API da Anthropic, fila de conferência | Feita |
| 4. Painel | Indicadores, vencimentos, gastos por categoria e centro de custo | Feita |
| Manual | Manual de utilização dentro do sistema (Ajuda › Manual), com capturas de tela e PDF | Feito |
| 5a. Perfis e aprovação | Perfis e permissões editáveis na tela, perfil Aprovador, aprovação de despesas antes do pagamento | Feita |
| 5b. Importação de planilha | Despesas (inclusive já pagas) de CSV, Excel ou ODS, com mapeamento de colunas e prévia | Feita |
| Contas do mês | Despesas abrem no mês, com resumo, abas e grupos por categoria; menu lateral recolhível só com ícones | Feita |
| Telas novas A | Visual do Sobrou (Blade + JavaScript puro): contas do mês com lançar, pagar, aprovar e mover; Filament em `/antigo` | Feita |
| Telas novas B1 | Cadastros (com exclusão de categoria e árvore) e recorrências no visual novo | Feita |
| Telas novas B2 | Login, 2FA, esqueci a senha e minha conta no visual novo | Feita |
| Telas novas C1 | Integrações no visual novo | Feita |
| Telas novas C2 | Faturas recebidas no visual novo | Feita |
| Telas novas C3 | Importação de planilha e "Importar valor" (nas contas do mês) no visual novo | Feita |
| Telas novas D1 | Painel no visual novo | Feita |
| Telas novas D2 | Lista de despesas (abas, busca, filtros, ordem, páginas) e página da despesa no visual novo | Feita |
| Telas novas D3 | Usuários, perfis e permissões e regras de aprovação no visual novo | Feita |
| Telas novas D4 | Trilhas de auditoria e manual no visual novo | Feita |
| Telas novas D5 | Sem Filament: 2FA próprio, endereços antigos (`/antigo/...`) redirecionam | Feita |
| 5c. Avisos de vencimento | E-mail nos dias úteis com as contas atrasadas e a vencer, para quem pede em Minha conta (1 a 15 dias de antecedência) | Feita |
| 5d. Relatórios e exportação | Tabela mês a mês (gasto ou pago, por categoria, fornecedor, centro de custo ou conta) e lista de despesas em Excel ou CSV, com registro na trilha de ações | Feita |
| 6a. Alertas e aprovação automática | Antes de aprovar ou pagar: despesa repetida, valor acima do anterior, fornecedor novo, boleto que não confere (dígito, valor, vencimento, CNPJ). Recorrência com valor perto do mês anterior aprovada pelo sistema, até um teto | Feita |
| 6b. Fila de aprovações | Tela Aprovações: o que espera aprovação, do alerta "Conferir" ao sem alerta, com atalhos de teclado (J/K, A, R, X, O) e aprovação de várias de uma vez | Feita |
| 6c. Lembretes e aprovar pelo e-mail | Lembrete diário a quem aprova, aviso aos administradores das despesas paradas e, opcional, aprovar ou recusar pelo link assinado do lembrete (até um valor, sem alerta "Conferir") | Feita |
| 6d. Indicadores de desempenho | Tempo até aprovar, paradas na aprovação, % automáticas, % pagas no prazo, acréscimos por atraso, faturas sem conferência e despesas lançadas pelo sistema, no painel | Feita |

## Stack

- PHP 8.3+, Laravel 13; telas em Blade + JavaScript puro (sem npm/Vite); 2FA por aplicativo com `pragmarx/google2fa`
- `spatie/laravel-permission` para perfis e `spatie/laravel-activitylog` (v4) para a trilha de ações
- MySQL no Railway (SQLite no desenvolvimento; os testes rodam no SQLite e, no CI, também no MySQL 8)
- Bucket do Railway, compatível com S3, para anexos; e-mail pelo Resend

## Rodar localmente

```bash
composer setup
```

```bash
php artisan cpo:criar-admin
```

```bash
composer dev
```

Abra `http://localhost:8000`. No primeiro login, o sistema pede para configurar o 2FA num aplicativo autenticador
(Google Authenticator, Microsoft Authenticator, 1Password etc.) e mostra os códigos de recuperação.

## Testes e padrão de código

```bash
php artisan test
```

```bash
vendor/bin/pint
```

O GitHub Actions (`.github/workflows/testes.yml`) roda os dois em todo push para `main` e `develop` e em todo pull request,
e repete os testes num MySQL igual ao do Railway.

## Despesas

- **Contas do mês** (`/`, a tela inicial, no visual novo): as contas que vencem no mês escolhido, sem as canceladas.
  Resumo (total, pago, pendente, em aprovação, sem valor), filtros e cards por categoria, um dentro do outro. Pela
  própria tela se lança, edita (com anexos), paga (com comprovante), estorna, cancela, aprova, recusa e move de mês;
  ela se atualiza a cada 20 s. Atrasadas de meses anteriores aparecem num aviso, fora dos totais.
- **Lista de despesas** (`/despesas`): todos os meses, separados por situação (em aberto, para aprovar, atrasadas,
  aguardando valor, pagas, canceladas, todas), com busca (descrição, fornecedor, nº do documento), filtros (fornecedor,
  categoria com as de dentro, centro de custo, aprovação, recorrência, planilha importada, períodos de vencimento e de
  competência), ordem, total e 50 por página. Tudo fica no endereço, para voltar ou mandar o link. Lança, paga,
  aprova, cancela e move de mês com as mesmas janelas das contas do mês.
- **Página da despesa** (`/despesas/{id}`): dados, anexos, aprovação (quem, quando, motivo) e pagamentos (com
  comprovante e estornos), com os botões do que o perfil pode fazer.
- **Situação**: *aguardando valor* (lançada sem valor, comum em contas variáveis), *a pagar*, *paga* e *cancelada*.
  *Atrasada* é uma despesa a pagar com vencimento passado; não é gravada, é calculada.
- **Pagamento**: data, valor pago (pode diferir do valor da despesa por juros ou desconto), conta usada e comprovante
  (obrigatório). Um pagamento errado é **estornado** com motivo: fica no histórico e a despesa volta para *a pagar*.
- **Cancelamento** pede motivo. Despesa paga não se cancela nem se edita: estorne antes.
- Fornecedores, centros de custo e contas de pagamento não se excluem: são desativados quando saem de uso. Categorias
  podem ser excluídas: as despesas e recorrências passam para outra categoria e as subcategorias sobem um nível.
- Categorias em árvore, em quantos níveis precisar; filtrar por uma categoria traz também as de dentro.
- Anexos e comprovantes ficam privados no bucket e abrem por link temporário (30 minutos).
- **Categoria sugerida**: ao digitar a descrição (despesa, recorrência ou "Criar despesa" de uma fatura), o sistema
  preenche a categoria e diz de onde veio a sugestão. A ordem é: a mesma descrição já lançada antes (sem número nem mês,
  então "Linhas móveis (11/2026)" vale para "Linhas móveis - dezembro"); a categoria de sempre do fornecedor (pelo menos
  duas despesas e dois terços delas na mesma categoria); e, por último, o Claude, que recebe a descrição, o fornecedor,
  as categorias ativas e exemplos já lançados. É só sugestão: quem escolheu à mão não tem a escolha trocada, e a
  resposta do Claude só vale se for uma categoria ativa. Sem a integração do Claude ativa, ou se a API falhar, o campo
  fica vazio como antes. A mesma pergunta não vai ao Claude duas vezes em 30 dias.

### Importação de planilha

**Importar planilha** no menu (`/importar-planilha`, permissão `despesas.importar`, do Financeiro). Lê CSV (`;` ou `,`, UTF-8 ou
Windows-1252), `.xlsx` e `.ods`, até 5 MB e 2.000 linhas, só a primeira aba. Três etapas: arquivo, qual coluna é qual
(`App\Planilhas\Campo` reconhece os cabeçalhos comuns) e prévia; nada é gravado antes de **Importar**.

- `ImportadorDePlanilha::analisar()` interpreta cada linha (`Valores` converte datas, meses e dinheiro) e aponta erros
  por linha; `importar()` refaz a análise e grava numa transação só as linhas sem erro.
- Fornecedor, categoria ("Pai › Filha"), centro de custo e conta são achados pelo nome sem diferenciar maiúsculas e
  acentos (fornecedor também pelo CNPJ/CPF); o que falta é cadastrado (`Cadastros`).
- Linha igual a uma despesa não cancelada (descrição, valor e vencimento) fica de fora: importar de novo não duplica.
- Linha com "Pago em" entra paga (`Despesa::salvarComoHistorica()` + `registrarPagamento()`), sem aprovação, e só para
  quem tem `pagamentos.registrar`. As demais seguem a regra de aprovação.
- Cada importação fica em `planilhas_importadas` (só inclusão), com o arquivo enviado, as contagens e as linhas que
  ficaram de fora; a despesa guarda `planilha_importada_id`, que é um filtro da lista.

## Painel

Em `/painel` (menu ☰ › Financeiro), para quem vê despesas (todos os perfis). No alto, dois filtros que valem para a página inteira:
**mês de competência** (o mês atual por padrão) e **centro de custo** (todos por padrão).

- **Situação do dia**, que não depende do mês escolhido: total *a pagar*, *atrasadas* (com link para a aba de
  atrasadas), o que *vence em 7 dias* e as *pendências* (despesas aguardando valor e faturas para conferir).
- **Gasto do mês**: soma das despesas da competência que não foram canceladas, comparada com o mês anterior. As que
  ainda aguardam valor não somam; o indicador diz quantas são.
- **Pago no mês**: pagamentos pela data em que foram feitos, sem os estornados (vale o valor pago, com juros ou desconto).
- **Gráficos**: gasto por competência nos 12 meses até o mês escolhido; gasto do mês por categoria (subcategorias
  somam na categoria de cima) e por centro de custo. Acima de 8 barras, as menores se juntam em "Outras".
- **Desempenho do processo** (`App\Painel\Desempenho`): mediana do tempo até aprovar (só as manuais), despesas paradas na
  aprovação há mais de 24 h, % aprovadas automaticamente, % pagas no prazo, acréscimos por atraso (pago menos o valor
  da despesa, quando positivo, nos pagamentos depois do vencimento; gráfico de 12 meses), % de faturas lançadas sem
  conferência e % de despesas criadas pelo sistema (`criado_por` nulo).
- **Próximos vencimentos**: as dez primeiras despesas em aberto que vencem nos próximos 30 dias, com as atrasadas no
  topo. Clicar abre as contas do mês do vencimento.

As contas ficam em `App\Painel\Resumo`; `Dados\PainelController` manda os números em JSON e `public/js/painel.js`
desenha (gráficos em SVG por `public/js/graficos.js`, com dica e tabela para leitor de tela).

## Recorrências e integrações

- **Recorrência** é a regra de uma conta que se repete todo mês (aluguel, telefonia, CloudTalk). Ela gera as despesas
  do mês corrente e do seguinte, uma por competência, com a descrição "Aluguel da sede (12/2026)". Editar a recorrência
  não muda despesas já geradas; essas se editam uma a uma.
- O valor pode ser **fixo** (vai para a despesa), **variável** (a despesa nasce *aguardando valor* e alguém digita) ou
  **vir de integração** (o sistema busca o valor depois que o mês termina).
- O vencimento é um dia do mês, no próprio mês ou no seguinte (conta de consumo). Em meses mais curtos vira o último dia.
- **CloudTalk**: valor = licenças (valor fixo informado na tela de integração) + soma do custo das ligações do mês na
  API do CloudTalk. Vem em dólar e é convertido pela PTAX de venda do Banco Central do último dia útil da competência,
  com acréscimo opcional (IOF e spread do cartão). Cada tentativa fica registrada na despesa, aba *Importações*, com
  valor original, cotação e erro, se houver.
- Credenciais das integrações ficam criptografadas no banco e nunca voltam para a tela nem para a auditoria. Só o
  administrador configura integrações (Administração › Integrações); o financeiro pode importar o valor pela despesa.
- Rotinas diárias (serviço `agendador`): 05h30 gera as despesas das recorrências (`cpo:gerar-recorrencias`); 06h00
  busca os valores pendentes das integrações (`cpo:importar-valores`). As duas podem ser rodadas à mão.

## Faturas do Drive

Para contas que não têm API (linhas de telefone, por exemplo): o PDF da fatura é colocado em uma pasta do Google Drive,
por uma pessoa ou por um robô externo, e o sistema faz o resto.

1. De hora em hora (minuto 10) o `agendador` roda `cpo:buscar-faturas`, que baixa os PDFs novos da pasta e guarda cada
   um no bucket. O Drive é só lido: nada é movido nem apagado lá. Só valem PDFs soltos na pasta (subpastas não entram).
2. O `worker` manda cada PDF para a API da Anthropic (Claude), que devolve emissor, CNPJ, valor, vencimento, mês de
   referência, número do documento e linha digitável. Campo que não está claro no documento volta vazio.
3. **Lançamento automático**: se o CNPJ é de um fornecedor cadastrado e existe **uma única** despesa *aguardando valor*
   desse fornecedor naquele mês, o valor e o vencimento vão para ela e o PDF vira anexo. Fica registrado na trilha de
   ações como feito pelo sistema.
4. **Fila de conferência** (Financeiro › Faturas recebidas): tudo o que não fecha sozinho. A tela diz o porquê
   (fornecedor não cadastrado, nenhuma ou mais de uma despesa esperando, valor ilegível, documento que não é cobrança,
   falha na leitura) e o financeiro escolhe: lançar em uma despesa existente, criar uma despesa nova, ler de novo ou
   descartar com motivo.

**Fornecedor novo**: se o CNPJ da fatura é válido (dígitos conferidos) e não está cadastrado, o fornecedor é cadastrado
sozinho com o nome e o CNPJ do documento, e a fatura vai para a conferência dizendo isso. Ao criar a despesa pela fatura,
fornecedor e categoria já vêm preenchidos. Da segunda fatura em diante o fornecedor já existe.

Para lançar sozinho: o fornecedor precisa ter o CNPJ no cadastro (vale também a mesma raiz de CNPJ, se for única) e a conta
precisa de uma recorrência de valor **variável**, que é quem cria a despesa *aguardando valor* todo mês.

O mesmo arquivo nunca é lido duas vezes: o sistema lembra o ID do arquivo no Drive e o conteúdo (um PDF idêntico com
outro nome entra como descartado). Arquivos acima de 20 MB não são lidos.

Configuração, só pelo administrador, em Administração › Integrações:

- **Google Drive (faturas)**: chave JSON de uma conta de serviço do Google Cloud (com a API do Google Drive ativada no
  projeto) e o link da pasta. A pasta precisa ser compartilhada, como leitor, com o e-mail da conta de serviço, que a
  tela mostra depois de salvar a chave.
- **Claude (leitura de faturas)**: chave da API da Anthropic, usada também para sugerir categorias. O uso é cobrado
  pela Anthropic por pedido. O
  modelo padrão é `claude-opus-5-5`; para trocar, defina `ANTHROPIC_MODELO`.

As duas precisam estar ativas. "Testar conexão" em cada tela confere a chave e, no Drive, o acesso à pasta.

Quando a busca não traz nada, ela diz por quê: a pasta não foi compartilhada com a conta de serviço (erro), não tem
PDF, tem só arquivos de outro tipo ou subpastas (que ficam de fora), ou os PDFs já tinham sido recebidos.

## Manual de utilização

Fica no sistema, em **Ajuda › Manual** (`/manual/{capítulo}`), com um botão para baixar o PDF. Cada capítulo é um arquivo Markdown em
[`resources/manual`](resources/manual) (`NN-nome.md`; o número dá a ordem, a primeira linha `# ` dá o título). As capturas
de tela e o PDF ficam em `public/ajuda` e são gerados por um script, com dados fictícios:

```bash
scripts/manual/gerar.sh
```

O script cria um banco SQLite separado em `storage/manual` com `php artisan cpo:demonstracao` (que só roda em ambiente
local com SQLite e banco vazio), sobe um servidor na porta 8123 e tira as fotos com o Playwright, pela lista de
[`scripts/manual/capturas.mjs`](scripts/manual/capturas.mjs). Precisa de Node e do Playwright com o Chromium. Para refazer
só uma parte, com o servidor no ar: `node scripts/manual/capturar.mjs http://127.0.0.1:8123 public/ajuda "Faturas"`.

Quem muda uma tela atualiza o capítulo e as capturas no mesmo PR. O teste `ManualTest` confere que toda imagem citada
existe e que toda captura é citada.

## Perfis

Perfis prontos (o sistema nasce com eles):

| Perfil | Pode |
| --- | --- |
| Administrador | Tudo, inclusive usuários, perfis, auditoria e configuração de integrações. Não se edita |
| Financeiro | Lançar, importar de planilha e editar despesas, registrar pagamentos, editar cadastros, executar importações |
| Aprovador | Ver despesas e aprovar ou recusar as que esperam aprovação |
| Consulta | Só visualizar despesas e o painel |

As permissões existem no código, em [`app/Support/Perfis.php`](app/Support/Perfis.php). Os perfis são editados na tela
**Administração › Perfis e permissões**, onde também se criam perfis novos; cada mudança vai para a trilha de ações
("Troca de permissões"). O deploy roda `php artisan cpo:sincronizar-perfis`, que cria o que falta, mantém o
Administrador com tudo e entrega cada permissão **nova** aos perfis prontos que a têm no mapa. Ele não desfaz o que foi
mudado na tela.

### Aprovação de despesas

Ligada em **Perfis e permissões › Aprovação de despesas › Configurar** (desligada por padrão), com valor mínimo e a opção de incluir as
despesas de recorrências. Despesa que exige aprovação entra como "aguardando aprovação" e só pode ser paga depois de
aprovada por quem tem `despesas.aprovar`; quem lançou não aprova nem recusa a própria. Recusa exige motivo. Mudar valor
ou fornecedor de uma despesa aprovada, ou corrigir uma recusada, devolve a despesa para a fila. Regras em
`App\Aprovacao\RegrasDeAprovacao` (guardadas em `configuracoes`) e em `Despesa::aprovar()`/`recusar()`.

**Alertas** (`App\Aprovacao\Alertas`, calculados na hora, sem gravar): despesa repetida (mesmo fornecedor e valor com
vencimento até 5 dias de diferença, mesmo nº de documento ou mesmo boleto), valor 10% ou 50% acima da despesa anterior
(da recorrência ou, avulsa, do mesmo fornecedor e categoria), fornecedor novo e, para despesa que veio de fatura, boleto
que não confere (`App\Support\Boleto`: dígitos verificadores, valor e vencimento pelo fator) e CNPJ da cobrança diferente
do fornecedor. Aparecem nas linhas (selo Conferir/Atenção), na página da despesa e nas janelas de aprovar e pagar; não
bloqueiam nada.

**Fila de aprovações** (`/aprovacoes`, só com `despesas.aprovar`; `App\Aprovacao\FilaDeAprovacoes` e
`Dados\AprovacaoController`): as pendentes que a pessoa pode decidir, por risco e vencimento, e as que ela lançou no fim.
O menu mostra quantas esperam. `POST /dados/aprovacoes/lote` aprova até 100 de uma vez, uma a uma (`Despesa::aprovar()`),
e devolve as que ficaram de fora com o motivo.

**Lembretes** (`App\Aprovacao\Lembretes`, em `configuracoes`; `cpo:lembrar-aprovacoes`, dias úteis, de hora em hora das
8h às 18h): lembrete a quem aprova (no máximo um por dia, `users.lembrete_aprovacao_enviado_em`) e aviso aos
administradores, uma vez por despesa parada (`despesas.aprovacao_escalada_em`). Tudo desligado por padrão. Com a
aprovação pelo e-mail ligada, o lembrete leva um link assinado (`App\Aprovacao\LinkDeAprovacao`, 72 h, de uma pessoa e
de uma versão da despesa) para `/aprovar-pelo-email/{despesa}/{usuario}`: o GET só mostra, o POST decide
(`Acesso\AprovacaoPorEmailController`), e tudo é conferido de novo (teto, alertas, pessoa ativa, permissão, quem lançou).

**Aprovação automática** (opcional, com recorrências na aprovação): despesa de recorrência até um teto, com valor dentro
da tolerância em relação à anterior da mesma recorrência já aprovada ou paga, e sem nenhum alerta, é aprovada pelo
sistema (`aprovacao_automatica`, sem `aprovacao_por`). `aprovacao_pedida_em` guarda quando a despesa entrou na fila.

## Auditoria

- **Trilha de acessos** (`auditoria_acessos`): login, falha de login (com o e-mail digitado), logout, bloqueio por excesso
  de tentativas, senha redefinida e sessão encerrada por desativação. Guarda IP real (atrás do proxy do Railway) e navegador.
- **Trilha de ações** (`activity_log`): cada criação, alteração e exclusão, com quem fez e os valores antes e depois.
  Senha e segredos do 2FA nunca entram.

As duas aparecem em **Administração** (`/auditoria/acessos` e `/auditoria/acoes`), com filtros no endereço e 50
registros por página. Os registros não podem ser alterados nem apagados pela aplicação. Usuários não são excluídos, só desativados.

## Deploy

Railway, configurado por código em [`.railway/railway.ts`](.railway/railway.ts). O passo a passo, as variáveis e os backups
estão em [`docs/DEPLOY.md`](docs/DEPLOY.md).
