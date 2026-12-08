#!/usr/bin/env bash
#
# hostinger-setup.sh — one-time idempotent bootstrap script run ON the Hostinger
# server via SSH to prepare directory layout, persistent shared storage, and
# `public_html` bridge outside the Laravel application root.
#
# Usage:
#   bash deploy/hostinger-setup.sh /home/u123456789/domains/shamimstack.com/devfolio /home/u123456789/domains/shamimstack.com/public_html [symlink|bridge]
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

DEPLOY_PATH="${1:?deploy path is required (e.g. /home/u123456789/domains/shamimstack.com/devfolio)}"
PUBLIC_HTML="${2:?public_html path is required (e.g. /home/u123456789/domains/shamimstack.com/public_html)}"
MODE="${3:-symlink}"
SHARED_PATH="${DEPLOY_PATH}.shared"
PHP_BIN="$(resolve_php_bin)"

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
  else
    cat > "${PUBLIC_HTML}/.htaccess" <<'HTACCESS'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    RewriteCond %{HTTP:x-xsrf-token} .
    RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]

    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
HTACCESS
  fi
  echo "==> Installed index.php + .htaccess bridge in $PUBLIC_HTML"
else
  echo "ERROR: unknown mode '$MODE' (expected 'symlink' or 'bridge')." >&2
  exit 1
fi

echo "==> Checking Hostinger PHP runtime: $PHP_BIN ($("$PHP_BIN" -v | head -n1))"
if ! "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.5.0", ">=") ? 0 : 1);'; then
  echo "WARN: CLI PHP is below 8.5. Enable PHP 8.5 in hPanel -> PHP Configuration and set GitHub variable HOSTINGER_PHP_BIN if needed." >&2
fi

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

echo "==> Hostinger server bootstrap complete. Push to v3 / main / v*.*.* tag to trigger automatic deployment."
