#!/usr/bin/env bash
#
# hostinger-setup.sh — one-time idempotent bootstrap script run ON the Hostinger
# server via SSH to prepare directory layout, persistent shared storage, and
# `public_html` bridge outside the Laravel application root.
#
# Usage:
#   bash deploy/hostinger-setup.sh /home/u123456/domains/example.com/devfolio /home/u123456/domains/example.com/public_html [symlink|bridge]
#
set -euo pipefail

DEPLOY_PATH="${1:?deploy path is required (e.g. /home/u123456/domains/example.com/devfolio)}"
PUBLIC_HTML="${2:?public_html path is required (e.g. /home/u123456/domains/example.com/public_html)}"
MODE="${3:-symlink}"
SHARED_PATH="${DEPLOY_PATH}.shared"
PHP_BIN="${PHP_BIN:-php}"

echo "==> Bootstrapping Hostinger layout"
echo "    App path:    $DEPLOY_PATH"
echo "    Shared path: $SHARED_PATH"
echo "    Web root:    $PUBLIC_HTML (mode: $MODE)"

mkdir -p \
  "$DEPLOY_PATH" \
  "${SHARED_PATH}/storage/app/private" \
  "${SHARED_PATH}/storage/app/public" \
  "${SHARED_PATH}/storage/logs"

chmod -R 775 "${SHARED_PATH}/storage" || true

if [ "$MODE" = "symlink" ]; then
  if [ -d "$PUBLIC_HTML" ] && [ ! -L "$PUBLIC_HTML" ]; then
    mv "$PUBLIC_HTML" "${PUBLIC_HTML}.backup.$(date +%Y%m%d%H%M%S)"
  fi
  ln -sfn "${DEPLOY_PATH}/public" "$PUBLIC_HTML"
  echo "==> Linked $PUBLIC_HTML -> ${DEPLOY_PATH}/public"
elif [ "$MODE" = "bridge" ]; then
  mkdir -p "$PUBLIC_HTML"
  cat > "${PUBLIC_HTML}/index.php" <<PHP
<?php

require '${DEPLOY_PATH}/public/index.php';
PHP
  ln -sfn "${DEPLOY_PATH}/public/build" "${PUBLIC_HTML}/build"
  ln -sfn "${DEPLOY_PATH}/public/storage" "${PUBLIC_HTML}/storage"
  if [ -f "${DEPLOY_PATH}/public/.htaccess" ]; then
    cp -f "${DEPLOY_PATH}/public/.htaccess" "${PUBLIC_HTML}/.htaccess"
  fi
  echo "==> Installed index.php bridge in $PUBLIC_HTML"
else
  echo "ERROR: unknown mode '$MODE' (expected 'symlink' or 'bridge')." >&2
  exit 1
fi

echo "==> Checking Hostinger PHP runtime: $("$PHP_BIN" -v | head -n1)"
missing_ext=""
for ext in pdo_mysql mbstring openssl tokenizer xml dom fileinfo curl ctype json zip; do
  if ! "$PHP_BIN" -r "exit(extension_loaded('$ext') ? 0 : 1);"; then
    missing_ext="$missing_ext $ext"
  fi
done

if [ -n "$missing_ext" ]; then
  echo "WARN: enable missing PHP extensions in hPanel -> PHP Configuration -> Extensions:$missing_ext" >&2
else
  echo "==> All required PHP extensions are enabled."
fi

echo "==> Hostinger server bootstrap complete. Push to main/production to trigger automatic deployment."
