# StockMate POS — Product Unit Validation Fix Deployment & Smoke Test Report

**Production URL:** `https://pos.ddgbd.com`  
**Target Product Audited:** `HAF-0058` (`id = 2174`, `লিচু ফুলের মধু ৫০০ গ্রাম`)  
**Status:** Deployed (`0` migrations, `.env` and existing product/pricing/stock/media data preserved untouched).

---

## 1. Pre-Deployment Backup
**Backup Directory:** `/home/u776743488/backups/product_unit_fix_20261203_060944/`
- `backend_requests_rules_pre_fix.tar.gz` (`9.2K`, `tar -tzf` OK)
- `frontend_assets_pre_fix.tar.gz` (`1.8M`, `tar -tzf` OK)

---

## 2. Deployed Files
- **Backend (`/home/u776743488/pos_ddgbd_app`):**
  - `app/Rules/TenantUnitOrBaseUnit.php`
  - `app/Http/Requests/CreateMainProductRequest.php`
  - `app/Http/Requests/UpdateMainProductRequest.php`
- **Frontend (`/home/u776743488/domains/ddgbd.com/public_html/pos`):**
  - `js/app.js`, `js/app.js.LICENSE.txt`, `mix-manifest.json`
- **Caches Cleared:** `config:clear`, `cache:clear`, `route:clear` (`exit 0`).

---

## 3. Verification Matrix (Observed Results)

| Check | Result | Evidence |
|---|---|---|
| `HAF-0058` `MainProduct` `product_unit` API payload | **PASS** | `{ "id": 602, "name": "kilogram" }` |
| `HAF-0058` `sale_unit_name` & `purchase_unit_name` | **PASS** | `{ "id": 361, "name": "Gram", "base_unit": 602 }` |
| Production `TenantUnitOrBaseUnit` validation (`602` & `361`) | **PASS** | `validate_base_602_passes: true`, `validate_unit_361_passes: true` |
| Production `TenantUnitOrBaseUnit` rejects `"undefined"` | **PASS** | `validate_undefined_fails: true` |
| Live HTTP `js/app.js` & `mix-manifest.json` | **PASS** | `HTTP/2 200` |
| Local Jest (`editProductUnitAndImage.test.js` + `imageCropUpload.test.js`) | **PASS** | `2` suites, `9/9` passed (`0.707s`) |
| Local PHPUnit (`MediaLibraryImageProcessingIntegrationTest`) | **PASS** | `4/4` passed (`0.24s`), including `500×500` WebP storage |
| Live Chrome interactive edit & save on `HAF-0058` | **NOT VERIFIED (Browser Blocked)** | Chrome DevTools MCP on macOS is blocked by `EPERM: operation not permitted` on `DevToolsActivePort`; no live product record was altered. |
