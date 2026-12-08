# CPO Flow

Controle interno de despesas da Unicpo: lançamento de despesas, registro de pagamentos com comprovante,
despesas recorrentes de valor variável importadas de sistemas terceiros (CloudTalk e outros) e painel de acompanhamento.

Uso interno do time financeiro, com 2FA obrigatório e trilha de auditoria de acessos e de ações.

## Situação

| Fase | Conteúdo | Situação |
| --- | --- | --- |
| 1. Base | Login com 2FA, perfis, usuários, auditoria, temas, Railway, CI | Feita |
| 2. Cadastros e despesas | Fornecedores, categorias, centros de custo, despesas, pagamentos, anexos | Feita |
| 3. Recorrências e integrações | Séries recorrentes, conectores (CloudTalk primeiro), importação de planilha | A fazer |
| 4. Painel | Indicadores, vencimentos, gastos por categoria e centro de custo | A fazer |

## Stack

- PHP 8.3+, Laravel 13, Filament 5 (Livewire 4)
- `spatie/laravel-permission` para perfis e `spatie/laravel-activitylog` (v4) para a trilha de ações
- MySQL no Railway (SQLite no desenvolvimento; os testes rodam no SQLite e, no CI, também no MySQL 9.4)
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

- **Situação**: *aguardando valor* (lançada sem valor, comum em contas variáveis), *a pagar*, *paga* e *cancelada*.
  *Atrasada* é uma despesa a pagar com vencimento passado; não é gravada, é calculada.
- **Pagamento**: data, valor pago (pode diferir do valor da despesa por juros ou desconto), conta usada e comprovante
  (obrigatório). Um pagamento errado é **estornado** com motivo: fica no histórico e a despesa volta para *a pagar*.
- **Cancelamento** pede motivo. Despesa paga não se cancela nem se edita: estorne antes.
- Nada se exclui. Fornecedores, categorias, centros de custo e contas de pagamento são desativados quando saem de uso.
- Categorias têm dois níveis (categoria e subcategoria); filtrar por uma categoria traz também as subcategorias.
- Anexos e comprovantes ficam privados no bucket e abrem por link temporário (30 minutos).

## Perfis

| Perfil | Pode |
| --- | --- |
| Administrador | Tudo, inclusive usuários, auditoria e configuração de integrações |
| Financeiro | Lançar e editar despesas, registrar pagamentos, editar cadastros, executar importações |
| Consulta | Só visualizar despesas e o painel |

As permissões de cada perfil estão em [`app/Support/Perfis.php`](app/Support/Perfis.php) e são aplicadas a cada deploy
por `php artisan cpo:sincronizar-perfis`.

## Auditoria

- **Trilha de acessos** (`auditoria_acessos`): login, falha de login (com o e-mail digitado), logout, bloqueio por excesso
  de tentativas, senha redefinida e sessão encerrada por desativação. Guarda IP real (atrás do proxy do Railway) e navegador.
- **Trilha de ações** (`activity_log`): cada criação, alteração e exclusão, com quem fez e os valores antes e depois.
  Senha e segredos do 2FA nunca entram.

Os registros não podem ser alterados nem apagados pela aplicação. Usuários não são excluídos, só desativados.

## Deploy

Railway, configurado por código em [`.railway/railway.ts`](.railway/railway.ts). O passo a passo, as variáveis e os backups
estão em [`docs/DEPLOY.md`](docs/DEPLOY.md).
