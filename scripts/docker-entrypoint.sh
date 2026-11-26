#!/bin/bash
set -euo pipefail

if [[ -n "${LOCAL_UID:-}" && -n "${LOCAL_GID:-}" ]]; then
  FILE_OWNER="${LOCAL_UID}:${LOCAL_GID}"
else
  FILE_OWNER="www-data:www-data"
fi

# php-fpm runs as www-data. Config files are owned by LOCAL_UID so the host can
# edit them. Without this remap, www-data (uid 33) cannot rewrite meta.php:
# the API client file is saved, then the request dies and the one-time secret
# is never returned.
if [[ "$(id -u)" -eq 0 && -n "${LOCAL_UID:-}" && -n "${LOCAL_GID:-}" ]]; then
  if [[ "$(id -u www-data)" != "${LOCAL_UID}" || "$(id -g www-data)" != "${LOCAL_GID}" ]]; then
    groupmod -o -g "${LOCAL_GID}" www-data
    usermod -o -u "${LOCAL_UID}" -g "${LOCAL_GID}" www-data
    echo "www-data remapped to ${LOCAL_UID}:${LOCAL_GID}"
  fi
fi

maybe_chown() { [[ "$(id -u)" -eq 0 ]] && chown "$@"; }

if [[ -n "${PHP_MEMORY_LIMIT:-}" ]]; then
  for d in /etc/php/*/fpm/conf.d /etc/php/*/cli/conf.d; do
    [[ -d "$d" ]] || continue
    echo "memory_limit = ${PHP_MEMORY_LIMIT}" > "${d}/99-memory-limit.ini"
  done
  for f in /etc/php/*/fpm/pool.d/www.conf; do
    [[ -f "$f" ]] || continue
    sed -i '/php_admin_value\[memory_limit\]/d' "$f"
  done
fi

# Never echo PHP errors into HTTP responses (CodeIgniter development mode calls ini_set).
for f in /etc/php/*/fpm/pool.d/www.conf; do
  [[ -f "$f" ]] || continue
  if ! grep -q 'php_admin_flag\[display_errors\]' "$f"; then
    printf '\nphp_admin_flag[display_errors] = Off\n' >> "$f"
  fi
  # PHP 8: opcache.enable is startup-only (cannot be enabled via php_admin_value);
  # opcache.fast_shutdown was removed in 7.2. Other opcache.* belong in conf.d.
  sed -i '/php_admin_value\[opcache\./d' "$f"
done

wait_for_mysql() {
  local host="${DB_HOST:-mysql}"
  local port="${DB_PORT:-3306}"
  echo "Waiting for MySQL at ${host}:${port}..."
  for _ in $(seq 1 60); do
    if php -r "
      \$errno = 0;
      \$errstr = '';
      \$fp = @fsockopen('${host}', (int) '${port}', \$errno, \$errstr, 1);
      if (is_resource(\$fp)) { fclose(\$fp); exit(0); }
      exit(1);
    "; then
      echo "MySQL is ready."
      return 0
    fi
    sleep 1
  done
  echo "MySQL did not become ready within 60 seconds." >&2
  return 1
}

if [ "${DEPLOYMENT_MODE:-multi}" = "single" ]; then
  if [ ! -f /app/vendor/autoload.php ]; then
    echo "Installing PHP dependencies (vendor/ missing — dev volume mount)..."
    composer install --no-dev --no-interaction --optimize-autoloader
    maybe_chown -R "${FILE_OWNER}" /app/vendor
  fi
  if ! wait_for_mysql; then
    echo "Warning: continuing with draft provisioning (database not reachable)." >&2
  fi
  php /app/public/index.php cli/provision run || echo "Warning: auto-provision reported an error (instance may remain in draft)." >&2
  if [ -d "/app/apis/default" ]; then
    maybe_chown -R "${FILE_OWNER}" /app/apis/default
    chmod 644 /app/apis/default/openapi.json 2>/dev/null || true
  fi
fi

exec "$@"
