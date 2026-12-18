# Phase 5H.6.2 — Shadow Docker Payment Security Test Preparation Report

**Project:** StockMate (`/Users/macminim4/Projects/Stock_Mate`)  
**Date:** 2026-11-30  
**Mode:** Shadow Docker Preparation & Read-Only Database Verification (no migrations run, no tests executed)

---

## 1. Guard Compatibility (`tests/TestDatabaseGuard.php`)

- **`digital_inventory_pos_shadow_test` is explicitly allowlisted** in `TestDatabaseGuard::APPROVED_MYSQL_DATABASES` (line 27) and `TestDatabaseGuard::APPROVED_MYSQL_HOSTS` includes `mysql_shadow` (line 17).
- **`TestDatabaseGuard::SHADOW_CONNECTION_REQUIREMENTS`** (lines 33–39) & `validateShadowConnectionAttributes()` (lines 187–232) enforce exact multi-attribute matching when `database === 'digital_inventory_pos_shadow_test'`:
  - `driver`: `mysql`
  - `host`: `mysql_shadow`
  - `port`: `3306`
  - `database`: `digital_inventory_pos_shadow_test`
  - `username`: `shadow_tester`
- `TestDatabaseGuard` was not modified or weakened.

---

## 2. Shadow Database Isolation Evidence

Inspected `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`, and live container state:

- **Dedicated Network:** `stockmate_shadow_net` (`driver: bridge`, `internal: true`, subnet `172.28.0.0/16`) — zero external internet or host port exposure (`Ports: 3306/tcp, 33060/tcp` internal only).
- **Dedicated Volume:** `docker_stockmate_shadow_mysql_data:/var/lib/mysql` (completely separate from `digital-inventory-with-pos_digital_inventory_pos_mysql_data` and `stock_mate_digital_inventory_pos_mysql_data`).
- **Dedicated Runner (`digital_inventory_pos_shadow_runner`):** Non-root `stockmate:stockmate` (`1000:1000`), `php:8.2-cli` (`PHP 8.2.36`), mounts repository read-only (`../:/var/www/html:ro`), with `SHADOW_DB_HOST=mysql_shadow`, `SHADOW_DB_PORT=3306`, `SHADOW_DB_DATABASE=digital_inventory_pos_shadow_test`, `SHADOW_DB_USERNAME=shadow_tester`.
- **No Dev/Prod Access:** `SHOW DATABASES` inside `digital_inventory_pos_shadow_mysql` returned **only**:
  `digital_inventory_pos_shadow_test`, `information_schema`, `mysql`, `performance_schema`, `sys`.  
  The development database `digital_inventory_pos` does not exist on this server.

---

## 3. Container Status

Started **only** the shadow stack containers via `docker start digital_inventory_pos_shadow_mysql digital_inventory_pos_shadow_runner`:

| Container Name | Image | Status | Host Ports |
| --- | --- | --- | --- |
| `digital_inventory_pos_shadow_mysql` | `mysql:8.0` | **Up** (`mysqld is alive`) | None (internal `3306/tcp`) |
| `digital_inventory_pos_shadow_runner` | `docker-shadow_runner` | **Up** | None |
| `digital_inventory_pos_mysql` | `mysql:8.0` | **Exited** (untouched) | — |
| `digital_inventory_pos_app` | `digital-inventory-with-pos-app` | **Exited** (untouched) | — |

---

## 4. Schema & Seed Readiness (`digital_inventory_pos_shadow_test`)

- **MySQL Version:** `8.0.46`
- **Container Hostname / Port:** `fb18338626d5` (`mysql_shadow`) / `3306`
- **Existing Tables (`SHOW TABLES`):** **0 tables (empty database)**
- **Seeded Records Check:** `ERROR 1146 (42S02): Table 'digital_inventory_pos_shadow_test.roles' doesn't exist`
- **Readiness Assessment:** **Isolation is 100% verified, but schema & seed data are NOT initialized yet.** Migrations and required baseline seeders (`roles`, `currencies`, `superadmin` user) must be run against `digital_inventory_pos_shadow_test` before executing `tests/Feature/SubscriptionAndPaymentSecurityTest.php`.

---

## 5. Exact Next Safe Commands (Awaiting Approval)

Once approved, initialize `digital_inventory_pos_shadow_test` inside `digital_inventory_pos_shadow_runner` (passing the shadow password via host env/file without printing secrets) and run `SubscriptionAndPaymentSecurityTest.php`:

```zsh
cd /Users/macminim4/Projects/Stock_Mate

# 1. Run migrations on the isolated shadow database ONLY
docker exec -e APP_ENV=testing -e DB_CONNECTION=mysql -e DB_HOST=mysql_shadow -e DB_PORT=3306 \
  -e DB_DATABASE=digital_inventory_pos_shadow_test -e DB_USERNAME=shadow_tester \
  -e DB_PASSWORD="$(cat .secrets/shadow_db_password.secret)" \
  digital_inventory_pos_shadow_runner php artisan migrate --force

# 2. Seed baseline roles, currencies, and superadmin (or verify/run minimal seeder)
docker exec -e APP_ENV=testing -e DB_CONNECTION=mysql -e DB_HOST=mysql_shadow -e DB_PORT=3306 \
  -e DB_DATABASE=digital_inventory_pos_shadow_test -e DB_USERNAME=shadow_tester \
  -e DB_PASSWORD="$(cat .secrets/shadow_db_password.secret)" \
  digital_inventory_pos_shadow_runner php artisan db:seed --force

# 3. Execute Payment Security Suite under TestDatabaseGuard shadow validation
docker exec -e APP_ENV=testing -e DB_CONNECTION=mysql -e DB_HOST=mysql_shadow -e DB_PORT=3306 \
  -e DB_DATABASE=digital_inventory_pos_shadow_test -e DB_USERNAME=shadow_tester \
  -e DB_PASSWORD="$(cat .secrets/shadow_db_password.secret)" \
  digital_inventory_pos_shadow_runner ./vendor/bin/phpunit tests/Feature/SubscriptionAndPaymentSecurityTest.php
```

**Stopped here per Phase 5 instructions. Awaiting approval before running migrations, seeders, or payment tests.**
