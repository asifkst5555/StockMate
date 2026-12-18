# StockMate H10.4.4 — Implementation Roadmap & Findings Summary

**Baseline:** `origin/main` @ `7cd8ea11dbf802f5e6e5be0a3ea8a5ec72170eac`  
**Current `app.js`:** `2,400,273 B` raw / `515,488 B` gz  
**Current `admin-app`:** `3,649,516 B` raw / `725,996 B` gz

---

## 1. Prioritized Findings

| ID | Sev | Area | Finding & Evidence |
|---|---|---|---|
| **H10.4.4-P1-01** | **P1** | `routes.js` | `83` eager Admin CRUD imports inflate `admin-app.79310230.js` to `3,649,516 B` (`725,996 B` gz) for POS cashiers |
| **H10.4.4-P1-02** | **P1** | `locales/index.js` | `require.context('./', true, /.json$/)` bundles all `9` UI locale JSONs (`~588 KB` raw on disk) into `app.js` |
| **H10.4.4-P2-01** | **P2** | `TopSellingProduct.js:14` | Pre-existing `import "moment/min/locales.min"` keeps `135` Moment locales in `dashboard` chunk |

---

## 2. Safe Implementation Roadmap

### Stage 1 — H10.4.4-A: Admin CRUD Route Splitting (Low Risk)
- **Scope:** Convert the `~77` non-POS Admin CRUD route imports in `resources/pos/src/routes.js` into `React.lazy` domain chunks (`sales`, `purchases`, `products`, `people`, `inventory-ops`, `quotations`, `expenses`, `settings-admin`), keeping `PosMainPage`, `PrintData`, and `CustomerDisplay` eager inside `admin-app`.
- **Dependencies:** None (reuses H10.4.1 `AdminApp.js` `Suspense` + `ChunkErrorBoundary` + `[contenthash:8]`).
- **Expected Impact:** Materially shrinks `admin-app` for POS cashiers (`/user/pos`) while loading Admin CRUD chunks on demand.
- **Backend / DB Changes:** None.

### Stage 2 — H10.4.4-B: Dynamic Locale Loading (Low–Medium Risk)
- **Scope:** Replace `require.context` in `resources/pos/src/locales/index.js` with static `en.json` fallback + explicit per-locale `import()` map (`ar`, `bn`, `cn`, `fr`, `gr`, `sp`, `tr`, `vi`) with in-memory caching and cancellation guard in `App.js`.
- **Dependencies:** Independent of Stage 1; both can ship together or sequentially.
- **Expected Impact:** Removes `~525 KB` raw (`~110–130 KB` gz) of unused locale JSONs from initial `public/js/app.js`.
- **Backend / DB Changes:** None.

### Stage 3 — Regression & Browser Verification Matrix
- **Tests Required:** `npm run production`, `71+` lazy import resolution check, `mix-manifest.json` + runtime chunk hash verification, and isolated Playwright smoke testing for:
  - Cashier login -> `/user/pos` (verify Admin CRUD chunks are NOT downloaded on `/user/pos`).
  - Admin login -> `/user/sales`, `/user/products`, `/user/customers`, `/user/settings` + nested browser refresh.
  - SuperAdmin login -> `/admin/dashboard`.
  - Locale switching (`en` -> `bn` -> `ar` RTL -> `en`), persisted `UPDATED_LANGUAGE` reload, and simulated locale chunk failure fallback to `en`.
