# CPO Flow

Sistema interno de controle de despesas da Unicpo. Laravel 13 (Blade + JavaScript puro), PHP 8.3+, interface e domínio em português.
Visão geral, perfis e auditoria no [README](README.md); deploy em [docs/DEPLOY.md](docs/DEPLOY.md).

## Comandos

- Testes: `php artisan test` (SQLite em memória; tudo tem de passar antes de commitar). O CI repete no MySQL 8:
  SQL escrito à mão (`orderByRaw`, `whereRaw`) precisa valer nos dois
- Estilo: `vendor/bin/pint` (o CI roda `pint --test`)
- Servidor local: `composer dev`
- Administrador: `php artisan cpo:criar-admin`
- Perfis: `php artisan cpo:sincronizar-perfis` depois de mudar `app/Support/Perfis.php`. Os perfis são editáveis na tela
  (`App\Models\Perfil`): permissão nova entra em `PERMISSOES` e no `mapa()`, e o sincronizar a entrega aos perfis
  prontos sem desfazer o que foi mudado na tela

## Convenções

- Nomes de domínio em português: tabelas, colunas, models, enums, métodos e mensagens (`despesas`, `ativo`,
  `definirPerfil()`). Nomes que vêm do framework ou de pacotes ficam como estão (`users`, `name`, `password`).
- Dinheiro em centavos, `BIGINT`, nunca `float`. Na tela, o campo de dinheiro tem a máscara de `CPO.tela`
  (digita "1.234,56", manda centavos) e a exibição usa `CPO.fmt`; no servidor, conversões em `App\Support\Dinheiro`.
  Datas exibidas como `d/m/Y`, fuso `America/Sao_Paulo`.
- Regras de negócio ficam no model (`Despesa::registrarPagamento()`, `estornarPagamento()`, `cancelar()`), que lança
  `App\Exceptions\OperacaoInvalida`; a tela só chama e mostra a mensagem.
- Arquivos (anexos, comprovantes) são privados, no disco padrão; links por `App\Support\Arquivos::link()`.
- Telas no estilo do Sobrou (Blade + JavaScript puro, sem npm/Vite; o Filament saiu na fase D5). Tela nova: rota em `routes/web.php` no grupo `AreaLogada` (sessão, usuário ativo e 2FA), view em
  `resources/views/telas` (layout `layouts.base`, janelas `<dialog class="folha">`), CSS em `public/css/cpo.css` e script em
  `public/js` (`window.CPO`: `fmt`, `api`, `contas`, `ui` e um controlador por tela).
  Os dados vão e vêm em JSON por `/dados/*` (controllers em `App\Http\Controllers\Dados`, nomes em camelCase, dinheiro
  em centavos); cada ação confere a policy no servidor e as regras ficam no model (`OperacaoInvalida` vira 422).
  O JavaScript não é otimista: manda, espera e recarrega. Texto no HTML sempre por `CPO.ui.esc()`. O menu vem de
  `App\Telas\Menu` (só o que o perfil abre).
  O que toda tela tem em comum fica em `CPO.tela.iniciar()` (`public/js/tela.js`: aviso, confirmação, erros de campo,
  máscara de dinheiro, fechar janela e o "+" de cadastro rápido) e em `telas.partes.comuns` (aviso, janelas de cadastro
  e de confirmação, menu); o topo é o componente `x-topo`. Cadastros (`/cadastros/{tipo}`, `App\Cadastros\TipoDeCadastro`,
  `CadastroRequest`), recorrências (`/recorrencias`, `RecorrenciaRequest`), integrações (`/integracoes`), faturas recebidas
  (`/faturas`, `Dados\FaturaController`), a importação de planilha (`/importar-planilha`), o painel (`/painel`), a lista e
  o detalhe de despesas (`/despesas`, `/despesas/{id}`), a fila de aprovações (`/aprovacoes`), os relatórios (`/relatorios`) e usuários e perfis (`/usuarios`, `/perfis`, com as regras de
  aprovação; `Dados\UsuarioController`, `Dados\PerfilController`), as trilhas de auditoria (`/auditoria/acessos`,
  `/auditoria/acoes`, `Dados\AuditoriaController`) e o manual (`/manual/{capitulo}`) seguem esse padrão. Seletor de
  cadastro (fornecedor, categoria, centro de custo, conta) tem o "+" de cadastro rápido, que checa a `CadastroPolicy`, e valida com a regra `App\Rules\CadastroAtivo` (ativo, ou o que já estava escolhido).
  Login (`/entrar`, depois `/entrar/codigo`), esqueci a senha, configuração do 2FA (`/configurar-2fa`) e Minha conta
  (`/minha-conta`) são telas novas em `App\Http\Controllers\Acesso`; o 2FA passa por `App\Acesso\DoisFatores`
  (`pragmarx/google2fa`; segredo e hashes dos códigos de recuperação criptografados em `users.app_authentication_*`,
  o mesmo formato de quando era do Filament, para ninguém precisar configurar de novo) e é exigido pelo
  `ExigirDoisFatores`. Rota que tem de abrir antes do 2FA vai no grupo `AreaLogada::SEM_DOIS_FATORES`. Os endereços do
  sistema antigo (`/antigo/...`) só redirecionam para as telas equivalentes (`routes/web.php`).
- Autorização por policy com as permissões de `App\Support\Perfis`. Nunca confie só em esconder botão.
- Aprovação de despesas: regras em `App\Aprovacao\RegrasDeAprovacao` (tabela `configuracoes`); o `saving` da despesa
  põe na fila ou devolve a ela, e `registrarPagamento()` recusa o que não está aprovado. Quem lançou não aprova
  (`Despesa::podeSerDecididaPor()`). Despesa criada por código entra na regra também. A aprovação automática
  (`RegrasDeAprovacao::aprovaAutomaticamente()`) roda no mesmo `saving` e exige `Alertas::da() === []`.
  Alertas (`App\Aprovacao\Alertas`) são calculados na hora: para uma lista use `Alertas::para()` (poucas consultas
  para todas) ou `DespesaNaTela::lista()`, nunca `Alertas::da()` por linha. Linha digitável só por `App\Support\Boleto`.
  A fila (`/aprovacoes`, `App\Aprovacao\FilaDeAprovacoes`, `Dados\AprovacaoController`) decide uma despesa pelas
  mesmas rotas da despesa (`CPO.acoesDespesa`); o lote passa por `aprovarEmLote()`, que confere a policy de cada uma.
  Lembretes (`App\Aprovacao\Lembretes`, `cpo:lembrar-aprovacoes`). O link do e-mail sai só de
  `LinkDeAprovacao::para()` e é validado por `LinkDeAprovacao::problema()` no GET e no POST. O GET nunca decide (leitor
  de e-mail abre links sozinho). A decisão usa `Auth::onceUsingId()` (sem sessão) e os métodos do model.
- Importação de planilha (`App\Planilhas`): análise e gravação no `ImportadorDePlanilha`, que a tela só chama. Leitura
  pelo `openspout/openspout` (não use PhpSpreadsheet). Coluna nova entra no enum `Campo` (rótulo, ajuda e apelidos).
  A tela (`/importar-planilha`, `Dados\ImportacaoDePlanilhaController`) envia o arquivo uma vez (`POST
  /dados/planilhas/arquivo`); ele fica no disco, preso à sessão por um código (`token`), e prévia e importação mandam só
  o código e as colunas. O caminho do arquivo nunca vai para o navegador.
- Pacotes: `spatie/laravel-activitylog` está na v4 porque a v5 exige PHP 8.4. A API da v4 é `LogsActivity` +
  `getActivitylogOptions()`; não use nomes da v5.
- Integrações: tudo o que aparece na tela de integrações (`/integracoes`, `Dados\IntegracaoController`) é um
  `App\Integracoes\Integravel` registrado em `Conectores::LISTA` (credenciais, configuração, teste de conexão). Os
  campos são `App\Integracoes\CampoDeIntegracao` (tipo, ajuda, opções e regras de validação), sem Filament: a tela
  monta o formulário com eles e o servidor valida com `regras()`. Credencial nunca volta para a tela (só "salva" ou
  não). Quem fornece valor de despesa implementa também `Conector`, que só apura o valor na moeda de origem; conversão (`Cambio\BancoCentral`) e gravação ficam no
  `ImportadorDeValor`. Chamadas HTTP pelo `Http` do Laravel, para os testes usarem `Http::fake()`; nunca faça chamada
  real em teste (`Http::preventStrayRequests()` está ligado).
  Credenciais vão em `integracoes.credenciais` (criptografadas) e nunca em log, auditoria ou mensagem de erro.
- Faturas em PDF (`App\Faturas`): a API da Anthropic é chamada pelo SDK oficial (`anthropic-ai/sdk`), sempre atrás da
  interface `LeitorDeFaturas`. Em teste, troque por `Tests\Support\LeitorFalso` ou injete um transporte Guzzle falso
  em `Integracoes\Claude\Claude`. O que o modelo devolve é dado não confiável: passa por `LeituraDeFatura::deResposta()`
  e a decisão de lançar ou mandar para conferência fica em `FaturaRecebida`. Na dúvida, conferência. A tela
  (`/faturas`) só chama `lancarEm()`, `criarDespesa()`, `descartar()` e `lerDeNovo()` do model.
- Categorias em árvore, sem limite de níveis (`categoria_pai_id`): conta que junta muitas categorias usa
  `App\Categorias\Arvore` (carrega todas uma vez: caminho, categoria de cima, as de dentro), nunca `->pai->pai` por
  linha. As contas do mês mostram cards dentro de cards (`CPO.contas.cards()` em `public/js/contas.js`, com as mesmas
  regras de `ContasDoMes::grupos()`); o painel agrupa pela categoria de cima; filtro por categoria inclui as de dentro. O `saving` da
  `Categoria` recusa laço (ela dentro de uma filha dela). Categoria é o único cadastro que se exclui, sempre por
  `Categoria::excluir()` (destino para despesas e recorrências via `Despesa::reclassificar()`, que não mexe na
  aprovação; filhas sobem um nível) e `CategoriaPolicy`; os outros cadastros só se desativam. A tela nova pergunta o
  que vai acontecer em `GET /dados/categorias/{id}/exclusao` (`Categoria::consequenciasDaExclusao()`) e exclui no
  `POST` do mesmo endereço; nome repetido no mesmo nível é `Categoria::nomeRepetido()`.
- Categoria sugerida (`App\Categorias`): `SugestorDeCategoria` tenta histórico e fornecedor antes de chamar o Claude,
  que fica atrás de `ClassificadorDeCategorias` (em teste, `Tests\Support\ClassificadorFalso`). A tela usa
  `GET /dados/sugestao-de-categoria`; a sugestão nunca troca uma
  escolha feita à mão.
- Visual: tudo em `public/css/cpo.css` (tema claro e escuro por variáveis CSS), sem tema compilado.
- Despesas: a tela inicial (`/`, rota `inicio`) são as contas do mês: `resources/views/telas/despesas*` e
  `public/js/despesas.js`. O mês vem de `GET /dados/mes/{AAAA-MM}` (despesas por `App\Despesas\DespesaNaTela`, com o
  que a pessoa pode fazer em `pode`); resumo e cards saem no navegador (`contas.js`) com as regras de
  `App\Despesas\ContasDoMes`, que continua sendo a referência (`tests/Feature/Telas/DadosDoMesTest`). Lançar e editar
  por `DespesaRequest`; pagar, estornar, cancelar, aprovar e recusar chamam os métodos do model. As ações (janelas em
  `telas.partes.despesa-janelas`, lógica em `CPO.acoesDespesa`, `public/js/acoes-despesa.js`) são as mesmas nas contas
  do mês, na lista e no detalhe: cada tela só diz como achar a despesa pelo id e como recarregar. A lista (`/despesas`,
  `Dados\ListaDeDespesasController`) monta abas, busca, filtros, ordem e páginas em `App\Despesas\ListaDeDespesas`
  (parâmetros `aba`, `busca`, `fornecedor`, `categoria`, `planilha`... no endereço); links para ela usam
  `route('despesas', [...])` e para uma despesa `route('despesas.detalhe', $id)`. Mover de mês (`Despesa::moverParaOMes()`, em lote por `App\Despesas\MudancaDeMes`, `POST /dados/mover`) muda só o vencimento: a
  competência é a chave da recorrência e não muda. Despesa de integração leva `integracao` (nome do conector) e o ícone
  que abre as tentativas (`GET /dados/despesas/{id}/importacoes`) e importa o valor (`POST .../importacao-de-valor`,
  `ImportadorDeValor`, permissão `importarValor` da policy).
- Painel (`/painel`, `Dados\PainelController`): os números saem de `App\Painel\Resumo` e, os de desempenho do processo,
  de `App\Painel\Desempenho` (testáveis sem tela); a tela só desenha e calcula as porcentagens. Gráficos em SVG por `CPO.graficos` (`public/js/graficos.js`: `colunas()` e `barras()`, uma série na cor
  `--grafico`, dica no mouse e no teclado e "Ver em tabela"); antes de mexer em gráfico, siga a skill de visualização
  (cor validada nos dois temas, sem legenda para uma série, sem número em toda barra).
- Manual (Ajuda › Manual, `/manual/{capitulo}` no `TelasController`; o PDF sai de `/manual/completo`): capítulos em
  `resources/manual/NN-nome.md`, capturas e PDF em `public/ajuda`, gerados por
  `scripts/manual/gerar.sh` (dados de `cpo:demonstracao`, passos em `scripts/manual/capturas.mjs`). Tela nova ou mudada
  atualiza o capítulo e as capturas no mesmo PR. As capturas nunca confirmam ação que chama serviço de fora.
- Relatórios (`/relatorios`, `Dados\RelatorioController`): os números saem de `App\Relatorios\Relatorio` (gasto pela
  competência, como o painel, ou pago pela data do pagamento; até 24 meses) e a tela só desenha a tabela. Planilha para
  baixar sempre por `App\Exportacao\Planilha::baixar()` com `App\Exportacao\Coluna` (dinheiro em centavos vira número
  só ali; texto nunca vira fórmula) e registrada com `App\Exportacao\Exportacao::registrar()` na trilha de ações. A
  lista de despesas exporta pelo `GET /despesas/exportar` (`App\Despesas\ExportacaoDeDespesas`, mesmos parâmetros da lista).
- Aviso de vencimento (`App\Avisos\AvisoDeVencimento`, e-mail `App\Notifications\AvisoDeVencimentos` com a view
  `emails.aviso-de-vencimentos`): cada pessoa liga em Minha conta (`POST /minha-conta/avisos`, dias em
  `AvisoDeVencimento::DIAS`, só quem vê despesas). O `cpo:avisar-vencimentos` (dias úteis, 7h30) manda no máximo um por
  dia (`users.aviso_vencimento_enviado_em`) e só quando há conta atrasada ou a vencer. Texto do cadastro no Markdown do
  e-mail passa por `AvisoDeVencimento::texto()`.
- Railway: use só `.railway/railway.ts`. `railway.json` e `railway.toml` estão descontinuados.

## Auditoria (regras que não podem quebrar)

- Todo model de negócio novo usa `LogsActivity`, com `logOnlyDirty()` e a lista explícita de campos. Nunca registre
  senha, tokens, segredos do 2FA ou chaves de integração. Acrescente o nome de tela do model em
  `App\Support\DescricaoAtividade::TIPOS` (e os campos em `::CAMPOS`).
- `AuditoriaAcesso` e `activity_log` são só de inclusão: sem tela de edição ou exclusão, sem `update`/`delete` no código.
- Usuário não é excluído, é desativado (`ativo = false`); o middleware `App\Http\Middleware\Autenticar` encerra a sessão.
- O IP vem de `$request->ip()`, que já considera o proxy do Railway (`bootstrap/app.php`).

## Testes

- Usuários de teste vêm com 2FA configurado (`User::factory()`); use `->semDoisFatores()` para o fluxo de configuração
  e `->administrador()`, `->financeiro()`, `->consulta()` para o perfil.
- Login, 2FA e Minha conta: `tests/Feature/Acesso` (código do aplicativo nos testes:
  `app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')`).
- Telas: teste as rotas `/dados/*` com `getJson`/`postJson` (ou `post` com `UploadedFile` e `Accept: application/json`).
- Toda regra de permissão nova ganha um caso em `tests/Feature/Painel/AcessoAoPainelTest.php`.
