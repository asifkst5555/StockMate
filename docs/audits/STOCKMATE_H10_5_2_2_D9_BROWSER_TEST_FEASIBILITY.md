# StockMate H10.5.2.2-D9 — Safe Local Browser Testing Feasibility & Environment Audit

**Date:** 2026-12-07
**Audit Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`verify/h10-5-2-2-d8-post-merge`)
**Verified `main` Commit:** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`
**Final Verdict:** **`SAFE ENVIRONMENT NEEDS SETUP`**

---

## 1. Local Environment & Worktree Audit (Read-Only)

- **Native MySQL / MariaDB:** Not installed (`mysql not found`, `mysqld not found`, `mariadb not found`).
- **Docker:** Installed (`/Users/macminim4/.local/bin/docker`) and **running** (`DOCKER_RUNNING`).
- **`/Users/macminim4/Projects/Stock_Mate` (Original Repo, `fix/h4-test-harness`):**
  - Has `.env` (`APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=mysql`), `vendor/`, `node_modules/`, and `database/database.sqlite` (`43` tables; `tenants` missing; `sadmin_settings: 0` rows).
  - **Not suitable for reuse:** On an older branch (`fix/h4-test-harness`), configured for unavailable local `mysql`, and `database.sqlite` is an incomplete legacy H4 test-harness DB.
- **`/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`main` `23dc1e1`):**
  - Already has `vendor/`, `node_modules/`, and verified `npm run prod` build artifacts on `main` (`23dc1e1`).
  - Lacks `.env` and a database.

---

## 2. Safest Isolated Environment Setup & Startup Procedure

Because native MySQL is absent and full StockMate migrations fail on SQLite (`dropForeign`), **Docker MySQL 8** paired with `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` is the cleanest, zero-risk local runtime:

1. **Disposable MySQL 8 Container:**
   - Start an ephemeral MySQL 8 container bound strictly to `127.0.0.1:13306` with synthetic local-only credentials and a fresh `stockmate_d10_verify` database.
2. **Gitignored Local-Only `.env` inside `Stock_Mate_H10_5_2_2_D8_Verify`:**
   - `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:18095`
   - Fresh random `APP_KEY` via `php artisan key:generate --force`
   - `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=13306`, `DB_DATABASE=stockmate_d10_verify`
   - `SESSION_DRIVER=file`, `SESSION_SECURE_COOKIE=false`, `CACHE_DRIVER=file`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=log`
3. **Migrate & Seed Synthetic Test Data:**
   - Run `php artisan migrate --force` against the disposable MySQL container.
   - Seed synthetic non-production records only: `SadminSetting` defaults, `Currency`, `Warehouse`, `Brand`, `ProductCategory`, `Product`, `Role`/`Permission`, and a synthetic test admin user (`example.test` email + temporary local password, never printed in reports).
4. **Start Laravel Server:**
   - `php artisan serve --host=127.0.0.1 --port=18095` (stopped and Docker container removed immediately after verification).

---

## 3. Browser Regression Test Plan (Chrome)

1. **`/login`:** Verify React SPA mounts cleanly, `logo-black.webp` / `stockmate-favicon.png` (`50,187 B`) / `manifest.json` icons load (`200 OK`), zero console/network errors, and synthetic user login succeeds.
2. **`/user/dashboard`:** Verify dashboard chunks load cleanly with zero React/console errors.
3. **`/user/pos`:** Verify POS UI loads, product cards render (`brand_logo.png` fallback `24,200 B` when product has no custom image), zero failed network requests.
4. **`/user/products` & `/user/products/detail/:id`:** Verify `products.b009ccf2.js` chunk loads, product list & details render cleanly, `brand_logo.png` loads `200 OK`.
5. **`/user/product-categories`:** Verify category list & modal render cleanly, `productCategory_logo.jpeg` (`8,728 B`) loads `200 OK` (`image/jpeg`).
6. **PWA & Favicon Assets:** Verify `/images/logo/stockmate-favicon.png`, `/logo192.png`, `/logo512.png`, `/apple-touch-icon.png`, and `/manifest.json` all return `200 OK` with expected MIME types.

---

## 4. Next Steps

Await explicit user approval to execute **H10.5.2.2-D10** (spin up disposable Docker MySQL 8 + local `.env` in `Stock_Mate_H10_5_2_2_D8_Verify`, migrate/seed synthetic data, run Chrome regression across all 6 screens, and tear down the container & server afterwards).
