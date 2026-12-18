# StockMate H10.5.2.2-D5 — npm Lockfile Repair Planning & Risk Assessment

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D_Verify` (`verify/h10-5-2-2-d-post-merge`)
**Target Baseline (`main`):** `36b4692545cbdf03af591fffec63d41f0e563362`
**Mode:** Strictly Read-Only Planning & Risk Assessment

---

## 1. Exact Root Cause

1. **Application TypeScript Usage:** StockMate has **0 `.ts` / `.tsx` files** in `resources/` (`webpack.mix.js` resolves `['.js', '.jsx']`). TypeScript is **not** used by application code or the Laravel Mix build.
2. **Transitive/Direct `peerDependencies` Requiring `typescript`:**
   - `react-scripts@4.0.3`: `"typescript": "^3.2.1 || ^4"`
   - `react-intl@5.25.1`: `"typescript": "^4.5"`
   - `@formatjs/intl@2.2.1`: `"typescript": "^4.5"`
   - `tsutils@3.21.0`: `"typescript": ">=2.8.0 || ... || >= 3.7.0-beta"` (open-ended upper bound!)
3. **Why `npm ci` Fails Across npm 8–11:** `package-lock.json` (`lockfileVersion: 2`) omits `node_modules/typescript` and `package.json` omits `typescript`. During `npm ci`, npm's Arborist resolves the missing `typescript` peer dependency (`4.9.5` on npm 8–10, or `7.0.2` + `@typescript/typescript-*` platform packages on npm 11 due to `tsutils`'s open-ended `>= 3.7.0-beta`), finds it missing from `package-lock.json`, and aborts with `EUSAGE`.

---

## 2. Dependency Compatibility Findings

- **Safest Compatible `typescript` Version:** **`4.9.5`** (`^4.5` satisfies `react-scripts@4.0.3`, `react-intl@5.25.1`, `@formatjs/intl@2.2.1`, and `tsutils@3.21.0` simultaneously, and avoids TypeScript 7's platform-specific binary packages).
- **Existing Peer Dependency Conflicts (Non-Fatal Warnings Under `npm ci` Once Lockfile Is Synced):**
  - **`react-scripts@4.0.3` / `webpack@5.73.0`:** `laravel-mix@6.0.49` locks `webpack@5.73.0`, whereas `react-scripts@4.0.3` sub-packages (`optimize-css-assets-webpack-plugin@5.0.4`, `webpack-manifest-plugin@2.2.0`, `workbox-webpack-plugin@5.1.4`) declare `peerDependencies` on `webpack@^4.0.0` / `2 || 3 || 4`.
  - **`react-elastic-carousel@0.11.5` / `react@17.0.2`:** `react-elastic-carousel@0.11.5` allows `react: "15 - 17"`, while its sub-dependencies `react-only-when@1.0.2` and `react-swipeable@5.5.1` declare React `15/16`.

---

## 3. Minimal-Change Repair Proposal (Requires Separate Approval)

1. **Direct `typescript` Pin in `package.json`:** Add `"typescript": "4.9.5"` to `devDependencies` in `package.json` (so npm never resolves `tsutils` to `typescript@7.x` and `npm ci` finds `typescript@4.9.5` in `package-lock.json`).
2. **Engine Pinning in `package.json`:** Add `"engines": { "node": ">=22 <25" }` (Node `22.x` LTS recommended; avoid EOL Node 16/18).
3. **Preserve Unrelated Package Versions:**
   - Regenerate `package-lock.json` under Node `22.x` LTS (`npm 10.9.9`) while keeping `react@17.0.2`, `laravel-mix@6.0.49`, `webpack@5.73.0`, and `react-scripts@4.0.3` locked (if `npm install` hits `ERESOLVE` due to `react-scripts`/`webpack` or `react-elastic-carousel`/`react` peer conflicts, add minimal `overrides` in `package.json` rather than `--force` or `--legacy-peer-deps`).
4. **Verification Gate:** After regenerating `package-lock.json`, delete `node_modules/` and confirm `npm ci --no-audit --no-fund`, `npm run prod`, and `npx react-scripts test src/__tests__/productDetailRender.test.js --watchAll=false` all pass cleanly.

---

## 4. Risks & Rollback Strategy

- **Risks:**
  - `npm run prod` will update `public/mix-manifest.json` (pruning the 2 stale H10.5.2.2-A entries `/images/logo/fevicon.png` and `/images/logo/store-mate-logo.webp`) and may re-emit `public/js/*` hashes if Webpack output changes.
  - `react-scripts@4.0.3` Jest / Webpack 4 utilities may require `NODE_OPTIONS=--openssl-legacy-provider` on Node 22 LTS if any OpenSSL-3-incompatible hash is invoked.
- **Rollback Strategy:** All changes are isolated to `package.json` and `package-lock.json` (plus any explicitly approved build artifacts) in a dedicated PR; reverting the PR restores the exact `36b4692` state.

---

## 5. CI Recommendations (`.github/workflows/ci.yml`)

Add a separate `frontend-ci` job in a follow-up PR (after lockfile repair):
- `actions/setup-node@v4` with `node-version: '22'` and `cache: 'npm'`
- `npm ci --no-audit --no-fund`
- `npx react-scripts test --watchAll=false src/__tests__/productDetailRender.test.js` (with `CI=true`)
- `npm run prod` (verifying clean Webpack build & `public/mix-manifest.json` integrity)

---

## 6. Required Approvals Before Implementation

1. Approval to create a dedicated lockfile-repair branch/worktree from `36b4692545cbdf03af591fffec63d41f0e563362`.
2. Approval to add `"typescript": "4.9.5"` (and `engines` / minimal `overrides` if needed) to `package.json` and regenerate `package-lock.json` under Node `22.x` LTS.
3. Approval on whether `npm run prod` output (`public/mix-manifest.json` / `public/js/*`) should be committed in the same PR or verified-only.
