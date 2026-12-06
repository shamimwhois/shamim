#!/usr/bin/env bash
#
# hostinger-rollback.sh — atomically restores <live_path>.previous on Hostinger.
#
# Usage:
#   bash deploy/hostinger-rollback.sh /home/u123456/domains/example.com/devfolio
#
set -euo pipefail

LIVE_PATH="${1:?live path is required}"
PHP_BIN="${PHP_BIN:-php}"

if [ ! -d "${LIVE_PATH}.previous" ]; then
  echo "ERROR: no previous release at ${LIVE_PATH}.previous." >&2
  exit 1
fi

echo "==> Rolling back $LIVE_PATH"
rm -rf "${LIVE_PATH}.failed" || true
mv "$LIVE_PATH" "${LIVE_PATH}.failed"
mv "${LIVE_PATH}.previous" "$LIVE_PATH"

cd "$LIVE_PATH"

if [ -f artisan ]; then
  "$PHP_BIN" artisan config:clear || true
  "$PHP_BIN" artisan route:clear || true
  "$PHP_BIN" artisan view:clear || true
  "$PHP_BIN" artisan event:clear || true
  "$PHP_BIN" artisan config:cache || true
  "$PHP_BIN" artisan route:cache || true
  "$PHP_BIN" artisan view:cache || true
  "$PHP_BIN" artisan event:cache || true
  "$PHP_BIN" artisan up || true
fi

echo "==> Rollback complete. Outgoing release preserved at ${LIVE_PATH}.failed"
