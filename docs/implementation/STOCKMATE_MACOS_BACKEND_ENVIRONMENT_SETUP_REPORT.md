# StockMate macOS Backend Environment Setup & Security Test Preparation Report

**Date:** 2026-11-30  
**Project:** StockMate (`/Users/macminim4/Projects/Stock_Mate`)  
**Machine / OS:** Apple Silicon (`arm64`) — macOS 27.2.1 (Build `26B131`)  
**Final Status:** **A. ENVIRONMENT READY — BACKEND TESTS CAN RUN SAFELY**

---

## 1. Initial Environment Diagnosis

Prior to setup on the macOS host:

- **PHP:** Not installed / not in `PATH` (`zsh: command not found: php`)
- **Composer:** Not installed / not in `PATH` (`zsh: command not found: composer`)
- **Homebrew:** Not installed / not in `PATH` (`zsh: command not found: brew`)
- **Common Homebrew PHP paths:** `/opt/homebrew/bin/php` and `/usr/local/bin/php` not found
- **Project files verified:** `artisan`, `composer.json`, `composer.lock`, `phpunit.xml`, `vendor/`, `.env` all present in `/Users/macminim4/Projects/Stock_Mate`

---

## 2. Project PHP Requirements (Compatibility Report)

Inspected `composer.json` and `composer.lock`:

| Component | Constraint / Locked Version |
| --- | --- |
| PHP (`composer.json` & `composer.lock` platform) | `^8.1` |
| Laravel Framework (`laravel/framework`) | `v10.49.0` (`^8.1`) |
| PHPUnit (`phpunit/phpunit`) | `9.6.27` |
| `spatie/laravel-permission` | `5.11.1` |
| `stancl/tenancy` | `v3.9.1` |
| `doctrine/dbal` | `3.10.2` |
| `barryvdh/laravel-dompdf` | `v2.2.0` |
| `carlos-meneses/laravel-mpdf` | `2.1.13` (`mpdf/mpdf v8.2.6`) |
| `maatwebsite/excel` | `3.1.67` |
| `stripe/stripe-php` | `v16.6.0` |

- `nette/schema` (`v1.3.2`) requires `8.1 - 8.4`, and `ezyang/htmlpurifier` (`v4.18.0`) / `sabberworm/php-css-parser` (`v8.9.0`) cap at `~8.4.0`.
- **`php@8.2`** was selected as the compatible target matching the project's PHP 8.2 runtime.

---

## 3. Homebrew Installation Result

**Status:** **Installed and Verified.**

- **Version:** `Homebrew 7.0.18`
- **Prefix:** `/opt/homebrew`
- **`brew doctor`:** `Your system is ready to brew.` (zero warnings)

---

## 4. PHP Version and Extensions

**Status:** **Installed, Linked, and Verified.**

- **Installed formula:** `php@8.2` (`8.2.36`)
- **Note:** `brew install composer` installed `php` (`8.6.0`) as a Homebrew formula dependency; `php` (`8.6.0`) was unlinked and `php@8.2` (`8.2.36`) was linked (`25 symlinks created`) so `/opt/homebrew/bin/php` resolves to PHP `8.2.36`.
- **`which php`:** `/opt/homebrew/bin/php`
- **`php -v`:** `PHP 8.2.36 (cli) (built: Nov 17 2026 14:22:14) (NTS)` with `Zend OPcache v8.2.36`
- **`php -r "echo PHP_VERSION, PHP_EOL;"`:** `8.2.36`
- **`php --ini`:** `/opt/homebrew/etc/php/8.2/php.ini` (plus `/opt/homebrew/etc/php/8.2/conf.d/ext-opcache.ini`)
- **Verified loaded extensions (`php -m`) covering all project & Laravel requirements:**
  `bcmath`, `ctype`, `curl`, `dom`, `exif`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `mysqli`, `mysqlnd`, `openssl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `Phar`, `session`, `SimpleXML`, `sqlite3`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `Zend OPcache`, `zip`, `zlib` (plus `bz2`, `calendar`, `dba`, `FFI`, `ftp`, `gettext`, `gmp`, `ldap`, `odbc`, `pcntl`, `PDO_ODBC`, `pdo_dblib`, `pdo_pgsql`, `pgsql`, `posix`, `pspell`, `random`, `readline`, `shmop`, `soap`, `sockets`, `sodium`, `sysvmsg`, `sysvsem`, `sysvshm`, `tidy`, `xsl`).

---

## 5. Composer Version

**Status:** **Installed and Verified.**

- **Installed formula:** `composer` (`2.11.3`)
- **`which composer`:** `/opt/homebrew/bin/composer`
- **`composer --version`:** `Composer version 2.11.3 2026-11-24 10:14:18` / `PHP version 8.2.36 (/opt/homebrew/Cellar/php@8.2/8.2.36/bin/php)`
- **`composer diagnose`:**
  - Composer version, vulnerabilities, PHP version (`8.2.36`), OpenSSL (`4.1.0`), curl (`8.23.0`), zip, `composer.lock`, platform settings, git (`2.54.0`), packagist/GitHub connectivity, and disk space: **OK**.
  - Minor informational warnings only: missing Composer pubkeys for self-update verification, and `version` field present in `composer.json`.

---

## 6. PATH Configuration

- Safely appended idempotently to `/Users/macminim4/.zprofile` (line 12, verified single entry, existing Docker/Bun/NVM/`~/.local/bin` entries preserved):
  ```zsh
  # Homebrew
  eval "$(/opt/homebrew/bin/brew shellenv)"
  ```
- `/Users/macminim4/.zshrc` was left untouched.

---

## 7. Laravel Artisan Verification

- **`php artisan --version`:** `Laravel Framework 10.49.0`
- **`./vendor/bin/phpunit --version`:** `PHPUnit 9.6.27 by Sebastian Bergmann and contributors.`
- **`composer validate --no-check-publish`:** `./composer.json is valid, but with a few warnings` (notes `composer.lock` differs from `composer.json` and `version` field is present — no lockfile modification performed).

---

## 8. Dependency Installation Status

- Existing `vendor/` directory and `composer.lock` were preserved untouched (no `composer install` or `composer update` run).
- **`composer check-platform-reqs`:** **All 25 platform checks passed (`success`)** on `php 8.2.36` (`composer-runtime-api 2.2.2`, `php-64bit 8.2.36`, `lib-pcre 10.49`, and all required `ext-*` extensions).

---

## 9. Database Isolation Assessment

- **`.env`:** `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_PORT=3306`, `DB_DATABASE="digital_inventory_pos"` (unchanged; credentials omitted).
- **`phpunit.xml`:** Still configured with `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`.
- **`bootstrap/cache/`:** No `config.php` present.
- **`tests/TestCase.php` & `tests/TestDatabaseGuard.php`:** Unmodified (`git diff` = 0 lines); fail-closed guard enforces SQLite `:memory:` or allowlisted local disposable MySQL test DBs only, and unconditionally rejects `digital_inventory_pos`.
- **Database actions performed:** **None** (no migrations, no seeders, no database writes).

---

## 10. Backend Test Readiness

**Ready.** PHP `8.2.36`, Composer `2.11.3`, `php artisan` (`Laravel Framework 10.49.0`), `phpunit` (`9.6.27`), all required PHP extensions, `composer check-platform-reqs`, and SQLite `:memory:` + `TestDatabaseGuard` isolation are all verified on the macOS host.

---

## 11. Git Status Before / After

- **Branch:** `main`
- **Before setup:** `modified=88`, `deleted=91`, `untracked=195`, `staged=0` (`total=374`)
- **After setup:** `modified=88`, `deleted=91`, `untracked=196` (`STOCKMATE_MACOS_BACKEND_ENVIRONMENT_SETUP_REPORT.md` only), `staged=0` (`total=375`)
- Zero StockMate application source files, `.env`, or test/config files were modified.

---

## 12. Remaining Blockers

**None.** All host environment prerequisites for running isolated Laravel/PHPUnit backend tests on macOS are satisfied.

---

## 13. Exact Commands for Phase 5H.6 Backend Security Tests

Run from `/Users/macminim4/Projects/Stock_Mate` (in a new shell, or after `eval "$(/opt/homebrew/bin/brew shellenv)"`):

```zsh
cd /Users/macminim4/Projects/Stock_Mate

# 1. Account Owner subscription access
./vendor/bin/phpunit --filter="test_account_owner_gets_lifecycle_enriched_subscription" tests/Feature/SubscriptionCustomerPortalTest.php

# 2. Account Owner payment history
./vendor/bin/phpunit --filter="test_payment_history_returns_owner_transactions" tests/Feature/SubscriptionCustomerPortalTest.php

# 3. Cashier subscription access denial & payment history denial (HTTP 403)
./vendor/bin/phpunit --filter="test_cashier_is_forbidden_from_all_customer_subscription_read_endpoints" tests/Feature/SubscriptionCustomerPortalTest.php

# 4. Cashier private offer access denial (HTTP 403)
./vendor/bin/phpunit --filter="test_cashier_is_forbidden_from_private_offer_validation_and_redemption|test_cashier_blocked_from_validate_offer|test_cashier_blocked_from_redeem_offer" tests/Feature/SubscriptionCustomerPortalTest.php

# 5. IDOR protection (user_id / store_id spoofing)
./vendor/bin/phpunit --filter="test_idor_user_id_param_cannot_leak_other_tenant_data" tests/Feature/SubscriptionCustomerPortalTest.php

# 6. Cross-tenant ownership protection
./vendor/bin/phpunit --filter="test_cross_tenant_history_isolation|test_account_owner_cannot_attach_other_tenant_store_in_create_subscription" tests/Feature/SubscriptionCustomerPortalTest.php

# 7. Super Admin access
./vendor/bin/phpunit --filter="test_super_admin_retains_account_subscription_read_access" tests/Feature/SubscriptionCustomerPortalTest.php

# 8. Legacy subscription endpoints (Account Owner access & Cashier 403)
./vendor/bin/phpunit --filter="test_cashier_is_forbidden_from_legacy_subscription_management_and_payment_sessions|test_account_owner_can_create_manual_subscription_and_user_id_cannot_be_spoofed|test_account_owner_can_activate_free_plan_via_legacy_endpoint|test_cashier_blocked_from_legacy_create_subscription" tests/Feature/SubscriptionCustomerPortalTest.php

# 9. Payment session initiation & gateway callback security
./vendor/bin/phpunit tests/Feature/SubscriptionAndPaymentSecurityTest.php

# 10. Full Phase 5H.6 / Customer Subscription Portal security & functional suite
./vendor/bin/phpunit tests/Feature/SubscriptionCustomerPortalTest.php
```
