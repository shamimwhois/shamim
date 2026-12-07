#!/usr/bin/env bash
#
# hostinger-deploy.sh — runs ON the Hostinger server in two safe phases:
#   Phase 1 (`prepare`, default): runs inside `<live_path>.incoming` before atomic swap.
#   Phase 2 (`activate`):         runs inside `<live_path>` right after atomic swap so
#                                 `config:cache`, `view:cache`, and `storage:link` bake
#                                 the exact final live path (never `.incoming`).
#
# Usage:
#   bash deploy/hostinger-deploy.sh prepare  <staging_path> <live_path>
#   bash deploy/hostinger-deploy.sh activate <live_path>
#   bash deploy/hostinger-deploy.sh <staging_path> <live_path>   # legacy prepare alias
#
set -euo pipefail

resolve_php_bin() {
  if [ -n "${PHP_BIN:-}" ] && command -v "$PHP_BIN" >/dev/null 2>&1; then
    echo "$PHP_BIN"
    return 0
  fi

  for candidate in \
    /opt/alt/php85/usr/bin/php \
    /usr/local/lsws/lsphp85/bin/php \
    /usr/bin/php8.5 \
    php8.5 \
    php; do
    if command -v "$candidate" >/dev/null 2>&1; then
      if "$candidate" -r 'exit(version_compare(PHP_VERSION, "8.5.0", ">=") ? 0 : 1);' 2>/dev/null; then
        echo "$candidate"
        return 0
      fi
    fi
  done

  echo "${PHP_BIN:-php}"
}

PHP_BIN="$(resolve_php_bin)"

PHASE="${1:-}"
if [ "$PHASE" = "prepare" ]; then
  STAGING_PATH="${2:?staging path is required}"
  LIVE_PATH="${3:?live path is required}"
elif [ "$PHASE" = "activate" ]; then
  LIVE_PATH="${2:?live path is required}"
  STAGING_PATH="$LIVE_PATH"
else
  # Backward-compatible signature: hostinger-deploy.sh <staging_path> <live_path>
  PHASE="prepare"
  STAGING_PATH="${1:?staging path is required}"
  LIVE_PATH="${2:?live path is required}"
fi

SHARED_PATH="${LIVE_PATH}.shared"

if [ "$PHASE" = "prepare" ]; then
  cd "$STAGING_PATH"

  echo "==> [Phase 1: prepare] $(basename "$STAGING_PATH") -> $LIVE_PATH"
  echo "==> PHP binary: $PHP_BIN ($("$PHP_BIN" -v | head -n1))"

  if ! "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.5.0", ">=") ? 0 : 1);'; then
    echo "ERROR: PHP 8.5+ CLI is required (found $("$PHP_BIN" -r 'echo PHP_VERSION;'))." >&2
    echo "       Set GitHub Actions variable HOSTINGER_PHP_BIN (e.g. /opt/alt/php85/usr/bin/php)." >&2
    exit 1
  fi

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

  if ! "$PHP_BIN" -r 'exit(extension_loaded("gd") ? 0 : 1);'; then
    echo "WARN: PHP gd extension not enabled; dynamic OG PNG cards will use fallback rendering." >&2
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

  # Clear any stale bootstrap caches before swap (final caches build in activate phase!)
  "$PHP_BIN" artisan optimize:clear || true
  "$PHP_BIN" artisan migrate --force --no-interaction

  echo "==> [Phase 1: prepare] complete for $STAGING_PATH (shared storage: $SHARED_PATH)"
  exit 0
fi

if [ "$PHASE" = "activate" ]; then
  cd "$LIVE_PATH"

  echo "==> [Phase 2: activate] rebuilding production caches in live path $LIVE_PATH"
  echo "==> PHP binary: $PHP_BIN ($("$PHP_BIN" -v | head -n1))"

  "$PHP_BIN" artisan storage:link --force || echo "WARN: storage:link skipped"

  # Strictly idempotent core seeders (preserves live admin edits while hydrating new records)
  "$PHP_BIN" artisan db:seed --class=PaymentGatewaySeeder --force --no-interaction || true
  "$PHP_BIN" artisan db:seed --class=PortfolioSeeder --force --no-interaction || true
  "$PHP_BIN" artisan db:seed --class=LlmProviderSeeder --force --no-interaction || true

  "$PHP_BIN" artisan config:clear || true
  "$PHP_BIN" artisan route:clear || true
  "$PHP_BIN" artisan view:clear || true
  "$PHP_BIN" artisan event:clear || true

  "$PHP_BIN" artisan config:cache
  "$PHP_BIN" artisan route:cache
  "$PHP_BIN" artisan view:cache
  "$PHP_BIN" artisan event:cache
  "$PHP_BIN" artisan queue:restart || true
  "$PHP_BIN" artisan up || true

  echo "==> [Phase 2: activate] complete — live release active at $LIVE_PATH"
  exit 0
fi

echo "ERROR: unknown phase '$PHASE' (expected 'prepare' or 'activate')." >&2
exit 1
