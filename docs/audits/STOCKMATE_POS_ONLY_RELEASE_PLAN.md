# STOCKMATE — POS-ONLY RELEASE PLAN

**Base Commit:** `main` (`3459372`)  
**Proposed Release Branch:** `release/pos-redesign-only` (branched from `origin/main` `3459372`, or merged cleanly into `main` only after isolating)

---

## 1. Branch & Commit Isolation Strategy (Preserving All Unrelated Local Work)
1. **Do NOT discard, reset, or overwrite `main`'s working tree.**
2. **Create a clean isolated worktree** from `3459372`:
   ```bash
   git worktree add ../Stock_Mate_pos_release -b release/pos-redesign-only 3459372
   ```
   This keeps all unrelated work in `/Users/macminim4/Projects/Stock_Mate` 100% untouched.
3. **Copy/apply only Category A files + surgical Category B hunks** into `../Stock_Mate_pos_release` in clean commits:
   - Commit 1: `feat(pos): add multi-price and warehouse pos_enabled migrations and backend support`
   - Commit 2: `feat(pos): complete professional POS redesign and orange theme`
4. **Verify Category D files** (`constants/index.js`, `Settings.js`, `locales/*.json`) before finalizing Commit 2.
5. **Run POS Jest suites + `npm run production` inside the isolated worktree** so `public/js/app.js`, `public/manifest.json`, and `public/mix-manifest.json` contain **only** POS-only changes.
6. **Deploy order on Hostinger (`https://pos.ddgbd.com`):**
   1. Full backup (code, `public/js`, database) outside `public_html`.
   2. Pull/deploy `release/pos-redesign-only`.
   3. Run **only** the 2 POS migrations (`php artisan migrate --path=database/migrations/2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php --path=database/migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php` or standard `migrate` since only those 2 exist on the isolated branch!) **before** serving the new frontend assets.
   4. `php artisan optimize:clear` and `php artisan optimize`.
