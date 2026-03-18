# Dev Customization Checklist

This file records the customized local Docker setup for the Magento plugin development stack.

## What was customized

- Docker Compose project/service names changed from `paystack-*` to `nowpost-*`.
- Compose image sources are configurable from `.env` (`DB_IMAGE`, `SEARCH_IMAGE`, `PHP_BASE_IMAGE`, `MAGENTO_VERSION`, `MAGENTO_IMAGE`).
- Magento code mount now targets NowPost module path:
  - local `apps/magento-plugin/` -> container `/var/www/html/app/code/NowPost/ClickCollect`
- Setup script now enables and configures `NowPost_ClickCollect` shipping.
- Setup script keeps Paystack payment configuration (when `Pstk_Paystack` is available).
- Seed data updated to NowPost-branded product names/SKUs.

## Quick validation

From `apps/magento-plugin/dev`:

1. `docker compose build --pull`
2. `docker compose up -d`
3. `bash setup.sh`
4. `docker compose exec --user www-data magento php bin/magento module:status NowPost_ClickCollect`
5. `docker compose exec --user www-data magento php bin/magento module:status Pstk_Paystack`

## Expected result

- Storefront runs on `http://localhost:8080`
- NowPost shipping method is enabled in config
- Paystack payment remains configured if module is present in the image
- Seeded products are visible under `shop.html`
