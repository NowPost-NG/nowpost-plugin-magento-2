# Installation Guide — NowPost Click & Collect for Magento 2

> ⚠️ **IMPORTANT: The two installation methods below are MUTUALLY EXCLUSIVE.**
> Use **one method only**. Installing via both Composer AND manual copy will cause
> class conflicts and crash your Magento store.

---

## Requirements

- Magento 2.4.6 or higher
- PHP 8.1 or higher
- NowPost account with API access

---

## Method A — Composer Install (Recommended)

This is the recommended method for stores already using Composer.

```bash
# From your Magento root directory:
composer require nowpost/module-click-collect
bin/magento module:enable NowPost_ClickCollect
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

To update the module in future:

```bash
composer update nowpost/module-click-collect
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

---

## Method B — Manual Install (No Composer)

Use this method only if your Magento installation does not use Composer.

### Option B1: Using the Build Script (Recommended)

The build script automates packaging of the module for distribution:

```bash
# From the monorepo root:
cd apps/magento-plugin
./build-plugin.sh
```

This generates a `.tar.gz` archive in the `dist/` directory. Extract it into your Magento installation:

```bash
# From your Magento root directory:
tar -xzf /path/to/nowpost-module-click-collect-*.tar.gz -C app/code/
bin/magento module:enable NowPost_ClickCollect
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

### Option B2: Manual Copy

Alternatively, copy files directly:

1. Download the module source (or clone this repository)
2. Create the target directory in your Magento root:
   ```bash
   mkdir -p app/code/NowPost/ClickCollect
   ```
3. Copy all files from `apps/magento-plugin/` into `app/code/NowPost/ClickCollect/`:
   ```bash
   cp -r apps/magento-plugin/* app/code/NowPost/ClickCollect/
   ```
4. Enable and install the module:
   ```bash
   bin/magento module:enable NowPost_ClickCollect
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento cache:flush
   ```
---

## Post-Installation Configuration

After installing, configure the module:

1. In the Magento Admin, go to **Stores > Configuration > Sales > Shipping Methods**
2. Scroll to **NowPost Click & Collect** and expand the section
3. Set **Enabled** to **Yes**
4. Enter your **Widget Token** (obtain from the NowPost partner portal)
5. Toggle **Production Mode** based on your environment
6. Save the configuration

---

## Troubleshooting

**Module not visible after install:**

- Ensure you ran `bin/magento setup:upgrade` after enabling
- Run `bin/magento cache:flush` to clear all caches
- Check `bin/magento module:status | grep NowPost`

**Wrong directory for manual install:**

- The module must be at `app/code/NowPost/ClickCollect/` exactly
- Check that `registration.php` exists at `app/code/NowPost/ClickCollect/registration.php`

**Composer conflict (CRITICAL):**

- **NEVER mix installation methods.** If you used Method B (manual) and then try Method A (Composer), you MUST remove the `app/code/NowPost/ClickCollect/` directory first:
  ```bash
  rm -rf app/code/NowPost/ClickCollect/
  ```
- Mixing both methods causes class conflicts and will crash your Magento store.
- Always use ONE method only.

**Cache issues after update:**

- Always run both `setup:upgrade` and `cache:flush` after any module update
