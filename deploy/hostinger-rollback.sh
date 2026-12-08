#!/usr/bin/env bash
#
# hostinger-rollback.sh — atomically restores <live_path>.previous on Hostinger.
#
# Usage:
#   bash deploy/hostinger-rollback.sh /home/u123456789/domains/shamimstack.com/devfolio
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

LIVE_PATH="${1:?live path is required}"
PHP_BIN="$(resolve_php_bin)"

if [ ! -d "${LIVE_PATH}.previous" ]; then
  echo "ERROR: no previous release at ${LIVE_PATH}.previous." >&2
  exit 1
fi

echo "==> Rolling back $LIVE_PATH using $PHP_BIN"
rm -rf "${LIVE_PATH}.failed" || true
mv "$LIVE_PATH" "${LIVE_PATH}.failed"
mv "${LIVE_PATH}.previous" "$LIVE_PATH"

cd "$LIVE_PATH"

if [ -f artisan ]; then
  "$PHP_BIN" artisan storage:link --force || true
  "$PHP_BIN" artisan config:clear || true
  "$PHP_BIN" artisan route:clear || true
  "$PHP_BIN" artisan view:clear || true
  "$PHP_BIN" artisan event:clear || true
  "$PHP_BIN" artisan config:cache || true
  "$PHP_BIN" artisan route:cache || true
  "$PHP_BIN" artisan view:cache || true
  "$PHP_BIN" artisan event:cache || true
  "$PHP_BIN" artisan queue:restart || true
  "$PHP_BIN" artisan up || true
fi

echo "==> Rollback complete. Outgoing release preserved at ${LIVE_PATH}.failed"
