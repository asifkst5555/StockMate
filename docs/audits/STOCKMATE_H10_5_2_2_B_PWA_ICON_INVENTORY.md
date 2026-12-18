# StockMate H10.5.2.2-B — PWA & Touch Icon Asset Inventory

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B_Audit`
**Branch:** `audit/h10-5-2-2-b-pwa-legacy-assets`
**Base Commit (`origin/main`):** `c8e23965ed776a6c4fc6850dfbccc96410d1f1e9` (PR #16 merged)
**Mode:** Strictly Read-Only Audit

---

## 1. PWA, Apple Touch & Manifest Icon Inventory

| Path | Dimensions | Size (Bytes) | Format & Alpha | SHA-256 | Manifest / Code References |
|---|---|---:|---|---|---|
| `public/logo512.png` | `512×512` | `302,411` | PNG, `alpha=yes` | `d75a139a7b398de9631011d6a0086a0cc7cc7b8b8f5e3bc3f3964109e25daff5` | `public/manifest.json:14-18` (`512x512`, `image/png`) |
| `resources/pos/public/logo512.png` | `512×512` | `302,411` | PNG, `alpha=yes` | `d75a139a7b398de9631011d6a0086a0cc7cc7b8b8f5e3bc3f3964109e25daff5` | `resources/pos/public/manifest.json:14-18` |
| `public/logo192.png` | `192×192` | `50,187` | PNG, `alpha=yes` | `6f489c1697ce5a3380e54fff3355481730190c62339215dae328b3fd6103797d` | `public/manifest.json:9-13` (`192x192`, `image/png`) |
| `resources/pos/public/logo192.png` | `192×192` | `50,187` | PNG, `alpha=yes` | `6f489c1697ce5a3380e54fff3355481730190c62339215dae328b3fd6103797d` | `resources/pos/public/manifest.json:9-13` |
| `public/apple-touch-icon.png` | `180×180` | `44,615` | PNG, `alpha=yes` | `fb2ea9607fa5...` | `resources/views/web/app.blade.php:13`, `layouts/app.blade.php:19`, `resources/pos/public/index.html:12` |
| `public/favicon.ico` | `48×48` | `11,516` | ICO, `alpha=yes` | `f348790e1cc9...` | `public/manifest.json:4-8`, `app.blade.php:9`, `layouts/app.blade.php:15`, `index.html:5` |
| `resources/pos/public/favicon.ico` | `48×48` | `11,516` | ICO, `alpha=yes` | `f348790e1cc9...` | `resources/pos/public/manifest.json:4-8`, `index.html:5` |
| `public/favicon.png` | `64×64` | `8,206` | PNG, `alpha=yes` | `e3922438f19a...` | `resources/pos/src/shared/tab-title/TabTitle.js:12` |
| `public/favicon-48x48.png` | `48×48` | `5,617` | PNG, `alpha=yes` | `7d0b609c2da5...` | Legacy static icon (unreferenced in Blade/manifest) |
| `public/favicon-32x32.png` | `32×32` | `3,624` | PNG, `alpha=yes` | `f417995405e4...` | `app.blade.php:10`, `layouts/app.blade.php:16` |
| `public/favicon-16x16.png` | `16×16` | `2,221` | PNG, `alpha=yes` | `fe447b524313...` | `app.blade.php:11`, `layouts/app.blade.php:17` |
| `public/images/logo/stockmate-favicon.png` | `192×192` | `50,187` | PNG, `alpha=yes` | `6f489c1697ce5a3380e54fff3355481730190c62339215dae328b3fd6103797d` | `app/helpers.php:67` (already optimized in H10.5.2.2-A; matches `logo192.png`) |
| `resources/images/logo/stockmate-favicon.png` | `192×192` | `50,187` | PNG, `alpha=yes` | `6f489c1697ce5a3380e54fff3355481730190c62339215dae328b3fd6103797d` | Synced to `public/images/logo/` via `webpack.mix.js:34-35` |

---

## 2. Manifest, Service Worker & Compatibility Findings

- **Service Worker:** None registered in the repository (`sw.js` / `workbox` / `registerServiceWorker` absent).
- **Manifests (`public/manifest.json`, `resources/pos/public/manifest.json`):**
  - Linked by `resources/views/web/app.blade.php:14`, `resources/views/web/layouts/app.blade.php:20`, and `resources/pos/public/index.html:17`.
  - Icons declare `"sizes"` (`48x48 32x32 16x16`, `192x192`, `512x512`) and `"type": "image/png"` / `"image/x-icon"`; **no `"purpose"` field** is set (defaults to `"any"`).
- **Maskable Compatibility:** Visual inspection of `public/logo512.png` confirms the rounded orange border extends near the outer edges with minimal padding. Therefore, `logo512.png` / `logo192.png` are suitable for `"any"` purpose, **not** `"maskable"` (which requires a ~40% inner safe zone).
- **Format Constraint:** `logo192.png`, `logo512.png`, and `apple-touch-icon.png` **must remain PNG** for Android/Chrome PWA installability and iOS Safari home-screen compatibility; converting them to WebP is unsafe.
