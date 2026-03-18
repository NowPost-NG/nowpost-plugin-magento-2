#!/bin/bash
#
# NowPost Magento 2 development setup script.
# Keeps Paystack payment configuration when the Paystack module is available.
#
# Prerequisites:
#   1. cp .env.example .env
#   2. docker compose up -d   (wait ~3 minutes for Magento to install)
#   3. bash setup.sh
set -e

# Prevent Git Bash (MSYS/MinGW) from converting Unix paths to Windows paths
export MSYS_NO_PATHCONV=1

source .env

# Helper: run magento CLI as www-data to avoid root-owned file permission issues
mage() {
    docker compose exec --user www-data magento php bin/magento "$@"
}

composer_in_magento() {
    docker compose exec --user www-data -e COMPOSER_ALLOW_SUPERUSER=1 magento composer "$@"
}

echo "==> Waiting for Magento to be ready..."
until mage --version 2>/dev/null; do
    echo "    Still initializing... (this can take a few minutes on first run)"
    sleep 10
done

echo ""
echo "==> Fixing file ownership..."
docker compose exec magento chown -R www-data:www-data \
    /var/www/html/var \
    /var/www/html/generated \
    /var/www/html/pub/static \
    /var/www/html/app/etc

echo ""
echo "==> Configuring admin security for local development..."
mage config:set admin/security/lockout_failures 0
mage config:set admin/security/lockout_threshold 0
mage config:set admin/security/password_is_forced 0
mage config:set admin/security/password_lifetime 0

echo ""
echo "==> Disabling 2FA for local development..."
mage module:disable Magento_AdminAdobeImsTwoFactorAuth Magento_TwoFactorAuth --clear-static-content

echo ""
echo "==> Ensuring Paystack module is installed..."
if composer_in_magento show pstk/paystack-magento2-module >/dev/null 2>&1; then
    echo "    Paystack module already present."
else
    composer_in_magento require pstk/paystack-magento2-module:^3 --no-update --no-interaction --no-progress
    composer_in_magento update pstk/paystack-magento2-module --with-all-dependencies --no-dev --prefer-dist --no-interaction --no-progress
fi

echo ""
echo "==> Enabling NowPost_ClickCollect module..."
mage module:enable NowPost_ClickCollect --clear-static-content

echo ""
echo "==> Enabling Pstk_Paystack module..."
mage module:enable Pstk_Paystack --clear-static-content

echo ""
echo "==> Running setup:upgrade..."
mage setup:upgrade

echo ""
echo "==> Switching to developer mode..."
mage deploy:mode:set developer

echo ""
echo "==> Compiling DI..."
mage setup:di:compile

echo ""
echo "==> Configuring Paystack payment method..."
if mage config:show payment/pstk_paystack/active >/dev/null 2>&1; then
    mage config:set payment/pstk_paystack/active 1
    mage config:set payment/pstk_paystack/test_mode 1
    mage config:set payment/pstk_paystack/test_public_key "$PAYSTACK_TEST_PK"
    mage config:set payment/pstk_paystack/test_secret_key "$PAYSTACK_TEST_SK"
    mage config:set payment/pstk_paystack/integration_type inline
else
    echo "    Warning: Paystack payment config path is unavailable in this Magento image."
    echo "    Paystack payment config was skipped."
fi

echo ""
echo "==> Configuring NowPost shipping method..."
mage config:set carriers/nowpost_pudo/active 1
mage config:set carriers/nowpost_pudo/title "NowPost Click & Collect"
mage config:set carriers/nowpost_pudo/require_selection 1
mage config:set carriers/nowpost_pudo/production_mode 0
if [ -n "${NOWPOST_WIDGET_TOKEN:-}" ]; then
    mage config:set carriers/nowpost_pudo/token "$NOWPOST_WIDGET_TOKEN"
else
    echo "    Warning: NOWPOST_WIDGET_TOKEN is empty; set it in .env to use live widget selection."
fi

echo ""
echo "==> Setting store currency to NGN..."
mage config:set currency/options/base NGN
mage config:set currency/options/default NGN
mage config:set currency/options/allow NGN

echo ""
echo "==> Creating test products with images..."
docker compose exec --user www-data magento php app/code/NowPost/ClickCollect/dev/seed-products.php

echo ""
echo "==> Reindexing..."
mage indexer:reindex

echo ""
echo "==> Flushing cache..."
mage cache:flush

echo ""
echo "============================================"
echo "  Setup complete!"
echo ""
echo "  Storefront:  http://localhost:8080"
echo "  Admin panel: http://localhost:8080/admin"
echo "  Admin login: admin / Admin12345!"
echo "  Dev log:     /var/www/html/var/log/nowpost-ephemeral.log"
echo ""
echo "  Test card:   4084 0840 8408 4081"
echo "  Expiry:      12/30"
echo "  CVV:         408"
echo "  PIN:         0000"
echo "  OTP:         123456"
echo "============================================"
