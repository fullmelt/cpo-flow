// Infraestrutura do CPO Flow no Railway (Infrastructure as Code).
//
// Aplicar com a CLI do Railway, sempre conferindo a prévia antes:
//   railway config plan     # mostra o que vai mudar no ambiente selecionado
//   railway config apply    # aplica depois de confirmar
//
// Segredos e valores por ambiente NÃO ficam aqui: são "shared variables" do
// ambiente no painel do Railway (veja docs/DEPLOY.md). Este arquivo só liga
// os serviços entre si e define os comandos.
import { defineRailway, github, mysql, project, service } from "railway/iac";

export default defineRailway((ctx) => {
  const production = ctx.environment === "production";

  const db = mysql("MySQL");

  // Variáveis comuns aos três serviços da aplicação.
  const appEnv = {
    APP_NAME: "CPO Flow",
    APP_ENV: production ? "production" : "staging",
    APP_DEBUG: "false",
    APP_KEY: ctx.shared.APP_KEY,
    APP_URL: ctx.shared.APP_URL,
    APP_TIMEZONE: "America/Sao_Paulo",
    APP_LOCALE: "pt_BR",
    APP_FALLBACK_LOCALE: "en",

    DB_CONNECTION: "mysql",
    DB_HOST: db.env.MYSQLHOST,
    DB_PORT: db.env.MYSQLPORT,
    DB_DATABASE: db.env.MYSQLDATABASE,
    DB_USERNAME: db.env.MYSQLUSER,
    DB_PASSWORD: db.env.MYSQLPASSWORD,

    SESSION_DRIVER: "database",
    SESSION_LIFETIME: "60",
    SESSION_SECURE_COOKIE: "true",
    SESSION_ENCRYPT: "true",
    CACHE_STORE: "database",
    QUEUE_CONNECTION: "database",

    // Anexos no bucket do Railway. As variáveis AWS_* são shared variables
    // que referenciam o bucket (ACCESS_KEY_ID, SECRET_ACCESS_KEY, BUCKET,
    // REGION, ENDPOINT), configuradas no painel.
    FILESYSTEM_DISK: "s3",
    AWS_ACCESS_KEY_ID: ctx.shared.AWS_ACCESS_KEY_ID,
    AWS_SECRET_ACCESS_KEY: ctx.shared.AWS_SECRET_ACCESS_KEY,
    AWS_BUCKET: ctx.shared.AWS_BUCKET,
    AWS_DEFAULT_REGION: ctx.shared.AWS_DEFAULT_REGION,
    AWS_ENDPOINT: ctx.shared.AWS_ENDPOINT,
    AWS_USE_PATH_STYLE_ENDPOINT: "false",

    MAIL_MAILER: ctx.shared.MAIL_MAILER,
    MAIL_FROM_ADDRESS: ctx.shared.MAIL_FROM_ADDRESS,
    MAIL_FROM_NAME: "CPO Flow",
    RESEND_API_KEY: ctx.shared.RESEND_API_KEY,

    LOG_CHANNEL: "stderr",
    LOG_LEVEL: "warning",
  };

  const source = github("fullmelt/cpo-flow");

  // Telas e login. O Railway detecta o Laravel e serve com php-fpm + Caddy.
  // Antes do deploy: migrations e sincronização dos perfis (App\Support\Perfis).
  // Se algo falhar, o deploy para e a versão anterior continua no ar.
  const web = service("web", {
    source,
    preDeploy: "php artisan migrate --force && php artisan cpo:sincronizar-perfis",
    healthcheck: "/up",
    healthcheckTimeout: 120,
    env: appEnv,
  });

  // Fila: importações, e-mails e exportações.
  const worker = service("worker", {
    source,
    start:
      "php artisan optimize && php artisan queue:work --tries=3 --max-time=3600",
    env: appEnv,
  });

  // Agendador: roda as tarefas definidas em routes/console.php a cada minuto.
  const agendador = service("agendador", {
    source,
    start: "php artisan optimize && php artisan schedule:work",
    env: appEnv,
  });

  return project("cpo-flow", {
    resources: [db, web, worker, agendador],
  });
});
