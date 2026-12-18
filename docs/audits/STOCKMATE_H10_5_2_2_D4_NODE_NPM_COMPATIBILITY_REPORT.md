# StockMate H10.5.2.2-D4 — Node/npm Compatibility Matrix Verification Report

**Date:** 2026-12-07
**Verification Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D_Verify` (`verify/h10-5-2-2-d-post-merge`)
**Disposable Experiment Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D4_Temp` (detached at `36b4692545cbdf03af591fffec63d41f0e563362`, removed after matrix)
**Target Commit (`main`):** `36b4692545cbdf03af591fffec63d41f0e563362`
**Final Verdict:** **`LOCKFILE REPAIR REQUIRED`**

---

## 1. Compatibility Test Matrix Results

Command tested in each environment: `npm ci --no-audit --no-fund` (without modifying `package.json` or `package-lock.json`, and without `--force` or `--legacy-peer-deps`):

| # | Node.js | npm | `npm ci` Result | Exact Error / Blocker | `npm run prod` / Jest / Manifest |
|---|---|---|---|---|---|
| 1 | `v24.22.0` | `11.19.1` | **FAIL (`EUSAGE`)** | `Missing: typescript@7.0.2 from lock file` + `Missing: @typescript/typescript-*@7.0.2 from lock file`; `ERESOLVE` peer overrides | **NOT RUN** (blocked by `npm ci`) |
| 2 | `v16.20.2` (EOL) | `8.19.4` | **FAIL (`EUSAGE`)** | `Missing: typescript@4.9.5 from lock file`; `ERESOLVE` peer overrides (`webpack@5.73.0` vs `react-scripts@4.0.3`, `react@17.0.2` vs `react-elastic-carousel@0.11.5`) | **NOT RUN** (blocked by `npm ci`) |
| 3 | `v18.20.8` (EOL) | `9.9.0` & `10.8.2` | **FAIL (`EUSAGE`)** | `Missing: typescript@4.9.5 from lock file` | **NOT RUN** (blocked by `npm ci`) |
| 4 | `v22.23.5` (LTS) | `10.9.9` | **FAIL (`EUSAGE`)** | `Missing: typescript@4.9.5 from lock file` | **NOT RUN** (blocked by `npm ci`) |

---

## 2. Findings Breakdown

- **Root Lockfile Defect:** All tested npm versions (`npm 8.19.4`, `9.9.0`, `10.8.2`, `10.9.9`, `11.19.1`) reject the existing `package-lock.json` under `npm ci` because `typescript` (a `peerDependency` of `tsutils`, `react-scripts`, `react-intl`, `@formatjs/intl`) is absent from `package-lock.json`.
- **Peer Dependency Warnings Observed Across npm 8–11:**
  - `optimize-css-assets-webpack-plugin@5.0.4`, `webpack-manifest-plugin@2.2.0`, `workbox-webpack-plugin@5.1.4` (`react-scripts@4.0.3` expecting `webpack@^4`) vs `webpack@5.73.0` (`laravel-mix@6.0.6`).
  - `react-only-when@1.0.2` & `react-swipeable@5.5.1` (`react-elastic-carousel@0.11.5` expecting React 15/16) vs `react@17.0.2`.
- **OpenSSL / Build Errors:** Not reached because `npm ci` failed prior to build/test execution.

---

## 3. Recommended Runtime & Next Step

- **Recommended Supported Runtime:** **Node `22.x` LTS** (do **not** recommend EOL Node 16 or Node 18 for production/CI).
- **Is Separate Lockfile Repair Necessary?** **Yes.** No tested npm version (`8` through `11`) can run `npm ci` against the current `package-lock.json` without modifying the lockfile. A separately approved lockfile-repair PR is required (pinning/adding `typescript`, aligning `overrides` or `engines` in `package.json`, and regenerating `package-lock.json` under Node 22 LTS).
- **Integrity:** Zero tracked files, lockfiles, or assets were modified; disposable worktree `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D4_Temp` was removed cleanly.
