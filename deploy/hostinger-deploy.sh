#!/usr/bin/env bash
#
# hostinger-deploy.sh — runs ON the Hostinger server inside the newly uploaded
# staging release directory immediately before atomic activation.
#
# Usage:
#   bash deploy/hostinger-deploy.sh <staging_path> <live_path>
#
set -euo pipefail

STAGING_PATH="${1:?staging path is required}"
LIVE_PATH="${2:?live path is required}"
PHP_BIN="${PHP_BIN:-php}"

cd "$STAGING_PATH"

echo "==> Deploying $(basename "$STAGING_PATH") to $LIVE_PATH"
echo "==> PHP: $("$PHP_BIN" -v | head -n1)"

if [ -e .git ]; then
  echo "ERROR: $STAGING_PATH contains a .git directory." >&2
  echo "       Disable hPanel -> Advanced -> Git auto-deploy before using GitHub Actions CD." >&2
  exit 1
fi

if [ ! -f vendor/autoload.php ]; then
  echo "ERROR: vendor/autoload.php missing; release must ship CI-built vendor/." >&2
  exit 1
fi

if [ ! -f artisan ] || [ ! -f .env ]; then
  echo "ERROR: artisan or .env missing in $STAGING_PATH." >&2
  exit 1
fi

if ! "$PHP_BIN" -r 'exit(function_exists("proc_open") ? 0 : 1);'; then
  echo "WARN: proc_open is disabled (expected on Hostinger shared PHP; vendor/ is pre-built in CI)." >&2
fi

missing_ext=""
for ext in pdo_mysql mbstring openssl tokenizer xml dom fileinfo curl ctype json zip; do
  if ! "$PHP_BIN" -r "exit(extension_loaded('$ext') ? 0 : 1);"; then
    missing_ext="$missing_ext $ext"
  fi
done

if [ -n "$missing_ext" ]; then
  echo "ERROR: missing required PHP extension(s):$missing_ext" >&2
  exit 1
fi

if ! "$PHP_BIN" -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'; then
  echo "WARN: PASSWORD_ARGON2ID unavailable on this PHP build; set HASHING_DRIVER=bcrypt in HOSTINGER_APP_ENV." >&2
fi

mkdir -p \
  storage/app/private \
  storage/app/public \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  bootstrap/cache

chmod -R 775 storage bootstrap/cache || true

if ! grep -qE '^APP_KEY=base64:.+' .env; then
  echo "ERROR: APP_KEY is missing or empty in .env." >&2
  exit 1
fi

"$PHP_BIN" artisan migrate --force --no-interaction
"$PHP_BIN" artisan storage:link --force || echo "WARN: storage:link skipped"

"$PHP_BIN" artisan config:clear || true
"$PHP_BIN" artisan route:clear || true
"$PHP_BIN" artisan view:clear || true
"$PHP_BIN" artisan event:clear || true

"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan event:cache
"$PHP_BIN" artisan up || true

echo "==> Remote release preparation complete for $STAGING_PATH"
