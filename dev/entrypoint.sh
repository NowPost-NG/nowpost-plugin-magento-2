#!/bin/bash
set -e

DB_HOST="${DB_HOST:-db}"
DB_NAME="${DB_NAME:-magento}"
DB_USER="${DB_USER:-magento}"
DB_PASSWORD="${DB_PASSWORD:-magento}"
SEARCH_HOST="${SEARCH_HOST:-search}"
SEARCH_PORT="${SEARCH_PORT:-9200}"
BASE_URL="${BASE_URL:-http://localhost:8080}"

# Only run Magento setup on first boot
if [ ! -f /var/www/html/app/etc/env.php ]; then
    echo "==> Waiting for database to be ready..."
    until php -r "new PDO('mysql:host=${DB_HOST};dbname=${DB_NAME}', '${DB_USER}', '${DB_PASSWORD}');" 2>/dev/null; do
        sleep 2
    done

    echo "==> Installing Magento..."
    php bin/magento setup:install \
        --base-url="${BASE_URL}" \
        --db-host="${DB_HOST}" \
        --db-name="${DB_NAME}" \
        --db-user="${DB_USER}" \
        --db-password="${DB_PASSWORD}" \
        --search-engine=opensearch \
        --opensearch-host="${SEARCH_HOST}" \
        --opensearch-port="${SEARCH_PORT}" \
        --admin-firstname=Admin \
        --admin-lastname=MyStore \
        --admin-email=admin@example.com \
        --admin-user=admin \
        --admin-password='Admin12345!' \
        --backend-frontname=admin \
        --language=en_US \
        --currency=NGN \
        --timezone=Africa/Lagos \
        --use-rewrites=1 \
        --cleanup-database

    chown -R www-data:www-data /var/www/html
    echo "==> Magento installation complete."
fi

exec "$@"
