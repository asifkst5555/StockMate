# StockMate H10.5.2.1 — Visual Test Dependency Follow-Up (Read-Only)

**Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background`  
**Branch:** `feat/h10-5-2-1-landing-background-webp`  
**Mode:** Strictly Read-Only Investigation (no tables created, no records inserted, no files modified)

---

## 1. Exact Cause of the `languages` Blocker

- `resources/views/web/layouts/header.blade.php:77` calls `getAllLanguages()`.
- `getAllLanguages()` (`app/helpers.php:448-457`) executes:
  - `Schema::hasColumn('languages', 'status')`
  - `Language::where('status', true)->get()` (or `Language::all()`).
- Inside the `@foreach (getAllLanguages() as $language)` loop (`header.blade.php:77-93`), the view reads:
  - `$language->iso_code` (`header.blade.php:80, 85`)
  - `$language->name` (`header.blade.php:82`)
  - `getLocalLanguage()` (`header.blade.php:85`)

### Language Schema (`languages`)
From `database/migrations/2023_01_06_052856_create_languages_table.php:14-20` and `database/migrations/2025_07_09_040018_add_status_to_languages_table.php:14-16`:
- `id` (`id()`)
- `name` (`string`)
- `iso_code` (`string(191)->unique()`)
- `is_default` (`boolean->default(false)`)
- `status` (`boolean->default(true)`)
- `timestamps` (`created_at`, `updated_at`)

---

## 2. Secondary Runtime Dependency Found (`getLocalLanguage()` -> `users` table)

Tracing every remaining call in `resources/views/web/layouts/{app,header,footer}.blade.php` and `resources/views/web/home.blade.php` uncovered one additional potential HTTP 500:

- **`getLoginUser()` (`app/helpers.php:412-419`):** Checks `if ($userId)` before calling `User::find($userId)`, so it returns `null` safely without querying `users` when unauthenticated.
- **`getLocalLanguage()` (`app/helpers.php:461-472`):** Called by `header.blade.php:85` **only when `getAllLanguages()` returns >= 1 item**. It checks `session()->get('locale')`; if `locale` is not set in session, line 465 unconditionally runs `User::find(session()->get('auth'))`, which executes `select * from "users" where "users"."id" is null limit 1` and would fail with `no such table: users`.
  - **Safe Mitigation (no code change):** Set `session()->put('locale', 'en')` in the temporary `/tmp` preview router, or keep `languages` populated with `session()->put('locale', 'en')`.

---

## 3. Complete Minimum Dependency Set for `web.home`

| Dependency | Source | Requirement |
|---|---|---|
| `sadmin_settings` table | `app/helpers.php:37-68, 324-340` | Minimal table (`id`, `key`, `value`, `timestamps`) + synthetic keys (`app_name`, `hero_*`, `footer`, etc.) |
| `languages` table | `header.blade.php:77`, `app/helpers.php:448-457` | Minimal table (`id`, `name`, `iso_code`, `is_default`, `status`, `timestamps`) + 1 synthetic row (`English`, `en`, `is_default=1`, `status=1`) |
| `session('locale') = 'en'` | `header.blade.php:85`, `app/helpers.php:461-472` | Prevents `getLocalLanguage()` from calling `User::find(null)` against `users` |
| In-memory view collections | `HomeController::index()` / `web.home` | `whyChooseUs` (`>= 1` synthetic `WhyChooseUs` with `setRelation('media', collect())`); empty `collect()` for `services`, `partners`, `testimonials`, `faqs`, `plans`, `features`, `steps` |

- **Can `languages` be supplied purely in-memory without modifying app code?** No — `getAllLanguages()` (`app/helpers.php:448-457`) directly queries the `Language` Eloquent model rather than reading a view variable.

---

## 4. Risks & Recommended Next Step

- **Risks:** None to tracked code or production; `languages` and `sadmin_settings` live strictly in the gitignored `database/h10_5_2_1_test.sqlite` with synthetic placeholder rows only.
- **Recommended Continuation Plan:**
  1. Authorize re-running Option 1 (`/tmp/h10_5_2_1_preview.php` on `127.0.0.1:18091`) with two additions in the temporary `/tmp` router only:
     - Create the minimal `languages` table (with 1 synthetic `English`/`en` row) alongside `sadmin_settings` in `database/h10_5_2_1_test.sqlite`.
     - Set `session()->put('locale', 'en')` before rendering `view('web.home', $syntheticData)->render()`.
  2. Complete Desktop (`1440 × 900`), Tablet (`768 × 1024`), and Mobile (`390 × 844`) Chrome visual verification, capture screenshots, verify `choose-bg.webp` (`200`, `image/webp`) and `choose-bg.png` fallback (`200`, `image/png`), and clean up `/tmp/h10_5_2_1_preview.php`.
