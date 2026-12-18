# StockMate H10.5.2.2-D3 — npm Lockfile Compatibility Investigation

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D_Verify`
**Branch:** `verify/h10-5-2-2-d-post-merge`
**Target Commit (`main`):** `36b4692545cbdf03af591fffec63d41f0e563362`
**Final Verdict:** **`ROOT CAUSE IDENTIFIED`**

---

## 1. Root Cause Summary

`npm ci --no-audit --no-fund` failed under `Node v24.22.0` / `npm 11.19.1` with `EUSAGE` (`Missing: typescript@7.0.2 from lock file` and `Missing: @typescript/typescript-*@7.0.2 from lock file`) because:

1. **`package-lock.json` (`lockfileVersion: 2`, committed in `96a7e27`) omits `node_modules/typescript`**, while `package.json` does not declare `typescript`, `engines`, or `packageManager`.
2. **Transitive `peerDependencies` with open-ended range:** Several locked packages declare `peerDependencies` on `typescript`, notably `tsutils` (`"typescript": ">=2.8.0 || ... || >= 3.7.0-beta"`), alongside `@formatjs/intl` (`^4.5`), `react-intl` (`^4.5`), and `react-scripts` (`^3.2.1 || ^4`).
3. **npm 11 Arborist peer resolution:** `npm 11.19.1` enforces peer-dependency resolution during `npm ci` tree validation. Because `typescript` is absent from `package-lock.json`, npm resolves `tsutils`'s open-ended `>= 3.7.0-beta` peer requirement to `typescript@7.0.2` (which declares optional platform-specific binaries `@typescript/typescript-<os>-<arch>@7.0.2`), detects those entries are missing from `package-lock.json`, and aborts `npm ci`.
4. **Pre-existing peer mismatches in `package.json` / `package-lock.json`:** `react-scripts@4.0.3` expects `webpack@^4.0.0` (`optimize-css-assets-webpack-plugin@5.0.4`, `webpack-manifest-plugin@2.2.0`), whereas the lockfile resolves `webpack@5.73.0` (from `laravel-mix@6.0.6`), and `react-elastic-carousel@0.11.5` expects React 15/16 while `package.json` uses React `17.0.2`.

---

## 2. Lockfile & Environment Comparison (Local vs. CI)

| Attribute | Local Environment | GitHub Actions CI (`.github/workflows/ci.yml`) |
|---|---|---|
| **Node.js / npm** | `Node v24.22.0` / `npm 11.19.1` | **Not installed or run** (PHP-only CI) |
| **Package Manager Fields (`package.json`)** | None (`engines` and `packageManager` absent) | N/A |
| **Lockfile Format (`package-lock.json`)** | `lockfileVersion: 2` (committed in `96a7e27`) | Not used in CI |
| **PHP / Composer** | PHP `8.2.36`, Composer `2.11.3` | PHP `8.2`, Composer `v2` (`composer install` + `php -l` + SQLite PHPUnit) |

---

## 3. Recommended Node/npm Versions & Safest Resolution Strategy

1. **Why `package-lock.json` needs a separately approved fix (if `npm ci` is desired on modern Node/npm):**
   - `package-lock.json` is genuinely incomplete/inconsistent for modern npm (`npm 8+` / `npm 11`) because `typescript` (required by `tsutils` / `react-scripts` / `react-intl` peerDependencies) is missing from the lockfile and `react-scripts@4.0.3` conflicts with `webpack@5.73.0` / `react@17.0.2`.
   - Note also: `react-scripts@4.0.3` and `laravel-mix@6.0.6` were built for **Node 14–16** (or Node 18 with `NODE_OPTIONS=--openssl-legacy-provider` for Webpack 4 / `react-scripts@4`), whereas Node 24 (`v24.22.0`) is far newer than `react-scripts@4.0.3` supports.
2. **Recommended Node/npm Version for Build/Jest Verification:**
   - **Node `16.x` or `18.x` (LTS)** (with `npm 8.x` / `npm 9.x`, and `NODE_OPTIONS=--openssl-legacy-provider` if using Node 18+ with `react-scripts@4`).
3. **Safest Installation & Build Strategy (Requires Separate User Approval):**
   - **Option A (Cleanest long-term):** In a separately approved maintenance PR, install **Node 18 LTS**, pin `engines` in `package.json`, and regenerate a consistent `package-lock.json` (or add explicit `typescript` devDependency / `overrides` compatible with `react-scripts@4` + `laravel-mix@6`) so `npm ci` succeeds deterministically without `--force` or `--legacy-peer-deps`.
   - **Option B (Temporary local verification without changing `package.json`):** Use a Node 16/18 environment matching the lockfile era to test whether `npm ci` succeeds there before modifying `package-lock.json`.

---

## 4. Next Steps

1. Review this investigation and decide whether to:
   - Set up **Node 18 LTS** locally to verify `npm ci` / `npm run prod` / `productDetailRender.test.js`, or
   - Authorize a dedicated lockfile-repair PR (`package-lock.json` + `engines`) for modern `npm`.
2. **Strictly read-only:** No files, lockfiles, dependencies, or assets were modified during D3.
