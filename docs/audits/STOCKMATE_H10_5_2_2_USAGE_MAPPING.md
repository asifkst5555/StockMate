# StockMate H10.5.2.2 — Favicon & Logo Usage and Reference Mapping

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit`  
**Branch:** `audit/h10-5-2-2-favicon-logo`  
**Base Commit (`origin/main`):** `9f14bee94e58f75c4f5509f93e670e218a877754`

---

## 1. Dynamic Branding & Fallback Pipeline

### `getAppFaviconUrl()` ([app/helpers.php:59-68](file:///Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit/app/helpers.php#L59-L68))
- Queries `SadminSetting::where('key', 'app_favicon')->first()`.
- **Default fallback:** `asset('images/logo/stockmate-favicon.png')` (**`380,456 B`**, `1000x1000` PNG!).
- Used in:
  - `resources/views/web/app.blade.php:12` (React SPA shell: `/login`, `/register`, `/user/*`)
  - `resources/views/web/layouts/app.blade.php:18` (Landing layout)
  - `resources/views/web/email-verify.blade.php:9`
  - `app/Http/Controllers/API/SettingAPIController.php:194, 212`
  - `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:51`

### `getAppLogoUrl()` & `getStoreLogo()` ([app/helpers.php:48-79](file:///Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit/app/helpers.php#L48-L79))
- `getAppLogoUrl()` queries `SadminSetting::where('key', 'app_logo')->first()`, falling back to `asset('images/logo/logo-black.webp')` (`15,586 B`, `500x166` WebP).
- `getStoreLogo()` checks tenant `getSettingValue('store_logo')` and falls back to `getAppLogoUrl()`.
- `SadminSetting.php:130` and `Setting.php:65` also fall back to `asset('images/logo/logo-black.webp')`.
- `config/image_processing.php:70-89` maps `app_logo`, `app_favicon`, `settings`, `dual_screen`, `store_dashboard_banner` uploads to `aspect_preserving` Spatie MediaLibrary processing.

---

## 2. Classification by Usage Role

| Asset Path | Role | Exact References |
|---|---|---|
| `public/images/logo/stockmate-favicon.png` | **Default Fallback (Oversized)** | `app/helpers.php:67` (`getAppFaviconUrl()`), served on React SPA, Blade web layout, and `email-verify` when `app_favicon` is unset |
| `public/images/logo/fevicon.png` / `resources/images/logo/fevicon.png` | **Legacy / Unreferenced** | Zero codebase references (typo duplicate of `stockmate-favicon.png`) |
| `public/favicon.ico`, `public/favicon-32x32.png`, `public/favicon-16x16.png`, `public/apple-touch-icon.png` | **Globally Used** | `resources/views/web/app.blade.php:9-13`, `resources/views/web/layouts/app.blade.php:15-19`, `public/manifest.json:5`, `resources/pos/public/index.html:5,12` |
| `public/favicon.png` (`64x64`, `8,206 B`) | **React Default Fallback** | `resources/pos/src/shared/tab-title/TabTitle.js:12` (`frontSetting?.value?.app_favicon \|\| "/favicon.png"`) |
| `public/logo192.png`, `public/logo512.png` (and `resources/pos/public/` copies) | **PWA Manifest Icons** | `public/manifest.json:9-17`, `resources/pos/public/manifest.json:9-17` |
| `public/images/favicon.ico` | **Legacy Export View Icon** | `resources/views/excel/*.blade.php:6` (7 Blade Excel export views) |
| `public/images/logo/logo-black.webp` (`15,586 B`) | **Global & Tenant Default Logo** | `app/helpers.php:56`, `SadminSetting.php:130`, `Setting.php:65`, `resources/pos/public/index.html:34`, `asideMenu.js:279`, `Login.js:146` |
| `public/images/logo/logo-white.webp` (`16,742 B`) | **Dark-Background Footer Logo** | `resources/views/web/layouts/footer.blade.php:9` |
| `public/images/logo/stockmate-logo.webp` (`20,380 B`) | **Seeder Default** | `database/seeders/DefaultSettingSeeder.php:187` |
| `public/images/logo/store-mate-logo.webp` (`20,380 B`) | **Legacy / Unreferenced** | Zero codebase references (duplicate of `stockmate-logo.webp`) |
| `public/images/brand_logo.png` (`25,561 B`) | **Default Placeholder (Product/Business)** | `BusinessInformation.php:25`, `Product.js`, `ProductDetail.js`, `ProductSearchbar.js`, `CategoryProductsPage.js` |
| `public/images/productCategory_logo.jpeg` (`79,052 B`) | **Default Placeholder (Category)** | `CategoryProductsPage.js:39` (and React category components) |
| `public/images/infycare-logo.png`, `public/images/infyom.png` (4 copies, `245,496 B` each) | **Legacy / Unreferenced** | Zero codebase references (upstream template branding) |
| `public/assets/images/logo.png`, `footer-logo.png`, `favicon.png`, `resources/pos/src/logo.svg` | **Legacy / Unreferenced** | Zero active references in `app/`, `resources/`, or `config/` |
