# StockMate H10.5.2.1 — Local Visual Test Feasibility Investigation

**Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background`  
**Branch:** `feat/h10-5-2-1-landing-background-webp`  
**Mode:** Strictly Read-Only Investigation (no routes, migrations, controllers, or source files modified)

---

## 1. Root Causes Blocking Direct `/` Verification

1. **Legacy `GET /` Routing ([routes/web.php](file:///Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background/routes/web.php#L22-L25)):**
   - `Route::get('/')` redirects to `/login` (`view('web.app')`, the React SPA).
   - `HomeController::index()` ([HomeController.php](file:///Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background/app/Http/Controllers/HomeController.php#L19-L31)), which renders `resources/views/web/home.blade.php`, is not currently mapped to any `GET` route in `routes/web.php`.
2. **SQLite Migration Incompatibility ([2022_05_31_123143_remove_warehouse_id_field_into_products_table.php](file:///Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background/database/migrations/2022_05_31_123143_remove_warehouse_id_field_into_products_table.php#L14)):**
   - Full `php artisan migrate` fails on SQLite because Laravel's SQLite grammar throws `BadMethodCallException: SQLite doesn't support dropping foreign keys`.
   - Local `mysql` / `mysqld` binaries are not installed on this machine (`mysql not found`).

---

## 2. Minimum Dependencies of `web.home`

### Models & Database Queries
- **`HomeController::index()`** queries 8 models:
  - `Service` (`services`)
  - `Partner` (`partners`)
  - `WhyChooseUs` (`why_choose_us`) — **must have `count() > 0`** for the `@if ($whyChooseUs->count() > 0)` section containing `.why-choose-bg` (`choose-bg.webp` / `choose-bg.png`) to render (`home.blade.php:94`).
  - `Testimonial` (`testimonials`)
  - `Faq` (`faqs`)
  - `Plan` (`plans`)
  - `Feature` (`features`)
  - `Step` (`steps`)
- **View & Layout Helpers (`app/helpers.php`):**
  - `getSadminSettingValue()` (`app/helpers.php:324-340`), `getAppName()` (`:37-46`), `getAppLogoUrl()` (`:48-57`), and `getAppFaviconUrl()` (`:59-68`) query **`SadminSetting` (`sadmin_settings`)**.
  - `getPlanFeature($plan)` (`:393`) is called only if `$plans->count() > 0`.
  - `media` table is queried by Spatie MediaLibrary `getFirstMediaUrl()` if media records exist; otherwise models fall back cleanly.

### External API / Payment / Mail / Storage Dependencies
- **Zero** external API calls, **zero** payment gateway SDK calls, **zero** outbound mail calls, and **zero** external CDN `<script>`/`<link>` tags in `resources/views/web/layouts/app.blade.php` (Tailwind Play CDN `tailwindcss.js`, `alpine.min.js`, `jquery.min.js`, `slick.min.js` are all served locally from `public/assets/`).

---

## 3. Safe Testing Options Evaluated

| Option | Description | Pros | Cons / Risks |
|---|---|---|---|
| **Option 1 (Recommended): Temporary `/tmp` PHP Built-in Server Router + Minimal Synthetic SQLite Schema** | Run `php -S 127.0.0.1:18091 -t public /tmp/h10_5_2_1_preview.php`. The `/tmp` router bootstraps Laravel (`local` env only), creates only the minimal `sadmin_settings` (and optionally `media`) table in `database/h10_5_2_1_test.sqlite` via `Schema::create()` (without touching `database/migrations/`), passes synthetic in-memory `Collection`s (including 1+ synthetic `WhyChooseUs` item) to `view('web.home', ...)->render()`, and lets `php -S` serve all real files in `public/` directly. | **Zero** repo code changes (`routes/web.php`, `HomeController.php`, `migrations/` untouched); renders the **exact** `web.home` Blade template + real `public/assets/` in Desktop & Mobile Chrome; `/tmp` script is deleted after test; impossible to leak to production. | Single-purpose preview script; does not exercise `routes/web.php` HTTP middleware or full MySQL migrations. |
| **Option 2: Temporary Local-Only Route in `routes/web.php`** | Add `if (app()->environment('local')) { Route::get('/_preview/home', ...); }` + synthetic SQLite tables. | Tests Laravel HTTP kernel directly. | Modifies tracked `routes/web.php` temporarily (must be reverted before commit); higher risk of accidental diff if not reverted. |
| **Option 3: Synthetic Models Without Any DB Writes** | Pass unsaved `Collection`s to `view('web.home', ...)`. | Zero DB writes. | **Blocked as-is** because `getSadminSettingValue()`, `getAppLogoUrl()`, and `getAppFaviconUrl()` in `app/helpers.php` directly execute `SadminSetting::where(...)` against the DB with no try/catch for missing tables. |

---

## 4. Recommended Approach

Proceed with **Option 1**:
1. Keep all repository files (`routes/web.php`, `HomeController.php`, `database/migrations/`, `home.blade.php`, `choose-bg.png`, `choose-bg.webp`) **completely untouched**.
2. Create a temporary `/tmp/h10_5_2_1_preview.php` router script (deleted immediately after verification) and initialize only `sadmin_settings` in the already-created gitignored `database/h10_5_2_1_test.sqlite` (no real data, no credentials).
3. Pass synthetic in-memory `WhyChooseUs` (and empty/synthetic `Service`, `Partner`, `Testimonial`, `Faq`, `Plan`, `Feature`, `Step`) collections to `view('web.home', ...)->render()`.
4. Start `php -S 127.0.0.1:18091 -t public /tmp/h10_5_2_1_preview.php` and run:
   - **Desktop Chrome (`1440 × 900`)**: scroll to Why Choose section, verify `choose-bg.webp` HTTP `200` + transferred bytes, verify `choose-bg.png` is **not** requested, check layout/overflow/console/network errors, capture screenshot.
   - **Mobile Chrome (`390 × 844`)**: repeat checks + verify no horizontal overflow, capture screenshot.
   - **PNG Fallback Check**: verify `choose-bg.png` loads cleanly (`200 OK`) when WebP `@supports` is not matched or via a dedicated fallback test context.
5. Stop the server, delete `/tmp/h10_5_2_1_preview.php`, and confirm `git status --short` and `choose-bg.png` SHA-256 remain unchanged.

---

## 5. Risks & Limitations

- Because `GET /` in `routes/web.php` redirects to `/login`, `resources/views/web/home.blade.php` is currently an unrouted/legacy Blade view; this verification confirms visual/CSS/asset behavior of `web.home` itself, not `GET /` SPA routing.
- `HomeController::index()` SQL queries are not executed when passing in-memory collections; however, `WhyChooseUs::all()` etc. are standard `SELECT *` queries with no complex joins.
