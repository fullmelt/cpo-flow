#!/usr/bin/env bash
# Gera as capturas de tela do manual (public/ajuda/*.jpg) e o PDF (public/ajuda/manual-cpo-flow.pdf).
#
# Usa um banco SQLite separado, com dados fictícios (php artisan cpo:demonstracao), e um servidor local
# na porta 8123. Não encosta no banco nem nos arquivos de quem está desenvolvendo.
# Requisitos: PHP, Node e Playwright com o Chromium (npx playwright install chromium, se faltar).
#
# Uso: scripts/manual/gerar.sh
set -euo pipefail

cd "$(dirname "$0")/../.."

PASTA=storage/manual
PORTA=8123
mkdir -p "$PASTA"

export APP_ENV=local
export APP_URL="http://127.0.0.1:${PORTA}"
export DB_CONNECTION=sqlite
export DB_DATABASE="$PWD/$PASTA/demonstracao.sqlite"
export FILESYSTEM_DISK=local
export QUEUE_CONNECTION=sync
export CACHE_STORE=array
export SESSION_DRIVER=file
export MAIL_MAILER=log
export LOG_CHANNEL=null

rm -f "$DB_DATABASE"
touch "$DB_DATABASE"
php artisan optimize:clear -q
php artisan migrate --force -q
php artisan cpo:demonstracao

php artisan serve --host=127.0.0.1 --port="$PORTA" > "$PASTA/servidor.log" 2>&1 &
SERVIDOR=$!
trap 'kill $SERVIDOR 2>/dev/null || true' EXIT

for _ in $(seq 1 30); do
  curl -s -o /dev/null "http://127.0.0.1:${PORTA}/antigo/login" && break
  sleep 1
done

node scripts/manual/capturar.mjs "http://127.0.0.1:${PORTA}" public/ajuda
