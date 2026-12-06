#!/usr/bin/env bash
#
# hostinger-deploy.sh — runs ON the Hostinger server inside the newly uploaded
# staging release directory immediately before atomic activation.
#
# Preserves uploaded files (CVs, paid product artifacts, blog media) and logs
# across atomic swaps using a persistent sibling directory `<live_path>.shared`.
#
# Usage:
#   bash deploy/hostinger-deploy.sh <staging_path> <live_path>
#
set -euo pipefail

STAGING_PATH="${1:?staging path is required}"
LIVE_PATH="${2:?live path is required}"
SHARED_PATH="${LIVE_PATH}.shared"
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

# ---------------------------------------------------------------------------
# Persistent shared storage across atomic release swaps & rollbacks.
# Ensures uploaded CVs, paid product artifacts, blog media, and logs survive.
# ---------------------------------------------------------------------------
mkdir -p \
  "${SHARED_PATH}/storage/app/private" \
  "${SHARED_PATH}/storage/app/public" \
  "${SHARED_PATH}/storage/logs"

# First-time migration from a pre-shared live release if real directories exist
if [ -d "${LIVE_PATH}/storage/app" ] && [ ! -L "${LIVE_PATH}/storage/app" ]; then
  echo "==> Migrating existing storage/app files into ${SHARED_PATH}/storage/app"
  cp -an "${LIVE_PATH}/storage/app/." "${SHARED_PATH}/storage/app/" || true
fi

if [ -d "${LIVE_PATH}/storage/logs" ] && [ ! -L "${LIVE_PATH}/storage/logs" ]; then
  cp -an "${LIVE_PATH}/storage/logs/." "${SHARED_PATH}/storage/logs/" || true
fi

rm -rf "${STAGING_PATH}/storage/app" "${STAGING_PATH}/storage/logs"
ln -sfn "${SHARED_PATH}/storage/app" "${STAGING_PATH}/storage/app"
ln -sfn "${SHARED_PATH}/storage/logs" "${STAGING_PATH}/storage/logs"

mkdir -p \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  bootstrap/cache

chmod -R 775 "${SHARED_PATH}/storage" storage bootstrap/cache || true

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

echo "==> Remote release preparation complete for $STAGING_PATH (shared storage: $SHARED_PATH)"
