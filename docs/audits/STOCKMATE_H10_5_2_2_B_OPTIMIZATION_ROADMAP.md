# StockMate H10.5.2.2-B — PWA & Legacy Asset Optimization Roadmap

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B_Audit`
**Branch:** `audit/h10-5-2-2-b-pwa-legacy-assets`
**Base Commit (`origin/main`):** `c8e23965ed776a6c4fc6850dfbccc96410d1f1e9`

---

## 1. B-1: PWA Icon Lossless Optimization (Measured Samples)

Tested non-destructively in `/tmp` using Python `Pillow` (`Image.save(..., format="PNG", optimize=True)` — 100% lossless PNG, preserving dimensions, RGBA alpha, and `image/png` manifest compatibility):

| Asset | Current Size | Measured Lossless Size | Measured Savings | Copies | Total Savings |
|---|---:|---:|---:|---:|---:|
| `logo512.png` (`512×512`) | `302,411 B` | `217,581 B` | `-84,830 B` (**-28.05%**) | 2 (`public/`, `resources/pos/public/`) | **`-169,660 B`** |
| `logo192.png` (`192×192`) | `50,187 B` | `37,089 B` | `-13,098 B` (**-26.10%**) | 2 (`public/`, `resources/pos/public/`) | **`-26,196 B`** |
| `apple-touch-icon.png` (`180×180`) | `44,615 B` | `32,820 B` | `-11,795 B` (**-26.44%**) | 1 (`public/`) | **`-11,795 B`** |
| **Total (B-1 Lossless)** | **`749,811 B`** | **`542,160 B`** | — | **5 files** | **`-207,651 B` (-27.69%)** |

*(Note: `optipng`/`oxipng`/`pngquant` are not installed in this environment. Lossy palette quantization via `pngquant` could save an estimated ~65–80% more, but requires visual review on alpha anti-aliasing and is unnecessary for a zero-risk lossless pass.)*

### Assets That Should Remain Unchanged
- `public/favicon.ico`, `resources/pos/public/favicon.ico` (`11,516 B`), `public/favicon.png` (`8,206 B`), `public/favicon-32x32.png` (`3,624 B`), `public/favicon-16x16.png` (`2,221 B`) — already small and browser-compatible.
- `public/manifest.json` & `resources/pos/public/manifest.json` — keep `image/png` and default `"any"` icon purpose (do not add `"maskable"` without redrawing artwork with a 40% safe zone).

---

## 2. B-2: Legacy Infyom Branding Cleanup

- **Safe to Remove (`infycare-logo.png`, 2 copies = `-490,992 B`):** Zero codebase, seeder, config, or historical StockMate runtime references.
- **Safe to Remove with Pre-Check (`infyom.png`, 2 copies = `-490,992 B`):** Zero codebase references; recommend confirming production/staging `settings` and `sadmin_settings` tables do not store the legacy `images/infyom.png` string before deleting (or include both in B-2 if DB settings are confirmed migrated).
- **Combined B-1 + B-2 Savings:**
  - B-1 lossless PWA PNGs: **`-207,651 B`**
  - B-2 legacy `infycare-logo.png` + `infyom.png`: **`-981,984 B`**
  - **Total:** **`-1,189,635 B` (~1.13 MiB)** across 9 files with zero functional or visual risk.

---

## 3. Recommended H10.5.2.2-B Implementation Scope

1. Losslessly optimize `public/logo512.png`, `resources/pos/public/logo512.png`, `public/logo192.png`, `resources/pos/public/logo192.png`, and `public/apple-touch-icon.png` (preserving exact dimensions, PNG format, and alpha transparency).
2. Remove `public/images/infycare-logo.png` and `resources/images/infycare-logo.png` (and `public/images/infyom.png` + `resources/images/infyom.png` if legacy DB rows are confirmed clean).
3. Do not modify `manifest.json`, service worker setup, React JS imports, or tenant branding logic.
