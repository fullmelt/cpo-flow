# Deploy no Railway

O CPO Flow roda em um projeto do Railway com dois ambientes, `staging` (homologação) e `production`.
Cada ambiente tem cinco recursos:

| Recurso | O que roda | Comando |
| --- | --- | --- |
| `web` | Telas e login (Laravel). O Railway detecta o Laravel e serve com php-fpm + Caddy. | Antes do deploy: `php artisan migrate --force && php artisan cpo:sincronizar-perfis` |
| `worker` | Fila: importações, leitura das faturas em PDF, e-mails, exportações | `php artisan optimize && php artisan queue:work --tries=3 --max-time=3600` |
| `agendador` | Tarefas agendadas (`routes/console.php`): gera as despesas das recorrências às 05h30, importa os valores das integrações às 06h00, manda o aviso de vencimento por e-mail nos dias úteis às 07h30 e busca faturas novas no Google Drive de hora em hora | `php artisan optimize && php artisan schedule:work` |
| `MySQL` | Banco de dados | — |
| bucket | Anexos e comprovantes (privado, compatível com S3) | — |

A ligação entre os serviços está em [`.railway/railway.ts`](../.railway/railway.ts) (Infrastructure as Code).
O formato antigo `railway.json` / `railway.toml` está descontinuado no Railway e não deve ser usado.

## 1. Criar o projeto

1. No Railway, crie o projeto `cpo-flow` e os ambientes `staging` e `production`.
2. Em cada ambiente, crie um **bucket** (Storage Bucket). O MySQL e os serviços são criados pelo `railway.ts`.
3. Conecte o repositório `fullmelt/cpo-flow`: `staging` acompanha a branch `develop`, `production` acompanha a `main`.
   Ative a opção de aguardar o CI (GitHub Actions) antes do deploy.
4. Instale a CLI do Railway, faça login, vincule o projeto (`railway link`) e, em cada ambiente:

   ```bash
   railway config plan
   railway config apply
   ```

## 2. Shared variables (por ambiente)

Cadastre no painel, em **Shared Variables** de cada ambiente. Nenhum segredo vai para o repositório.

| Variável | Valor |
| --- | --- |
| `APP_KEY` | Gere com `php artisan key:generate --show`. **Diferente** em cada ambiente. |
| `APP_URL` | Endereço com `https://` (ex.: `https://cpoflow.suaempresa.com.br`) |
| `AWS_ACCESS_KEY_ID` | Referência ao bucket: `${{NOME_DO_BUCKET.ACCESS_KEY_ID}}` |
| `AWS_SECRET_ACCESS_KEY` | `${{NOME_DO_BUCKET.SECRET_ACCESS_KEY}}` |
| `AWS_BUCKET` | `${{NOME_DO_BUCKET.BUCKET}}` |
| `AWS_DEFAULT_REGION` | `${{NOME_DO_BUCKET.REGION}}` |
| `AWS_ENDPOINT` | `${{NOME_DO_BUCKET.ENDPOINT}}` |
| `MAIL_MAILER` | `resend` (ou `log` em homologação) |
| `MAIL_FROM_ADDRESS` | Remetente com o domínio verificado no provedor |
| `RESEND_API_KEY` | Chave do provedor de e-mail |

Opcional: `ANTHROPIC_MODELO` troca o modelo que lê as faturas em PDF (padrão `claude-opus-5-5`). As chaves do Google
Drive e da Anthropic **não** são variáveis: o administrador cola na tela Administração › Integrações, e elas ficam
criptografadas no banco com a `APP_KEY` (trocar a `APP_KEY` obriga a informar as chaves de novo).

As variáveis do banco (`DB_*`) e as fixas (`APP_ENV`, `LOG_CHANNEL` etc.) já vêm do `railway.ts`.

## 3. Domínio e HTTPS

No serviço `web`, adicione o domínio próprio e crie o registro CNAME indicado pelo Railway no DNS.
O HTTPS é emitido pelo Railway. A aplicação confia no proxy do Railway (`bootstrap/app.php`) e força `https` fora do ambiente local.

## 4. Primeiro acesso

Depois do primeiro deploy, crie o administrador pelo terminal do serviço `web`:

```bash
php artisan cpo:criar-admin
```

No primeiro login o sistema exige configurar o 2FA (aplicativo autenticador) e mostra os códigos de recuperação.

## 5. Backups

| O quê | Como | Retenção |
| --- | --- | --- |
| Volume do MySQL | Backup nativo do Railway (aba Backups do serviço), agendado diário, semanal e mensal | 6, 27 e 89 dias |
| Banco (cópia lógica) | `mysqldump` diário enviado para um storage fora do Railway | A definir com o contábil |
| Anexos | Cópia semanal do bucket para um storage fora do Railway | Igual à do banco |

Apagar o volume apaga também os backups nativos dele, e o bucket não tem backup automático: por isso as cópias externas.
Teste uma restauração completa em homologação antes de entrar em produção.

## 6. Checklist de entrada no ar

- [ ] Projeto, ambientes, bucket e serviços criados.
- [ ] Shared variables preenchidas nos dois ambientes, com `APP_KEY` diferente.
- [ ] Domínio apontado e HTTPS ativo.
- [ ] E-mail enviando (teste de redefinição de senha).
- [ ] Upload e download de anexo funcionando pelo bucket.
- [ ] Worker processando a fila e agendador rodando.
- [ ] Integrações configuradas e testadas ("Testar conexão"): CloudTalk, Google Drive e Claude.
- [ ] Backups agendados e uma restauração testada.
- [ ] Administrador criado, com 2FA ativo.
- [ ] Auditoria mostrando o IP real de um login de teste.
- [ ] Monitor de disponibilidade chamando `/up`.
