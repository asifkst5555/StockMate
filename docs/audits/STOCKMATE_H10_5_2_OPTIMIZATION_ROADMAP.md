# StockMate H10.5.2 — Phased Image & Asset Optimization Roadmap

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_Audit`  
**Branch:** `audit/h10-5-2-image-assets`  
**Base Commit (`origin/main`):** `6a3946f87dc8a72faa382ea62af72157e0dbe6be`

---

## Phase 1 — Quick Wins (Zero Behavior Risk, ~22.4 MiB Immediate Savings)

1. **Remove Unreferenced `support-img-{1,2,3}.jpeg` (`-20.95 MiB`):**
   - Delete `public/assets/images/support-img-1.jpeg` (`8,577,974 B`), `support-img-2.jpeg` (`6,716,941 B`), and `support-img-3.jpeg` (`6,670,984 B`) after confirming no runtime CMS/Blade/DB reference expects them.
2. **Convert `public/assets/images/choose-bg.png` to WebP (`-1.39 MiB`, -94.7%):**
   - Generate `public/assets/images/choose-bg.webp` (`~80.6 KB` via `cwebp -q 80`) and update `resources/views/web/home.blade.php:95` (with CSS fallback or WebP background).
3. **Right-Size Default Favicon & Remove `fevicon.png` (`-1.45+ MiB`):**
   - Resize `resources/images/logo/stockmate-favicon.png` from `1000x1000` (`380,456 B`) to `192x192` / `32x32` (measured `6,596 B` at `192x192` WebP, or `< 15 KB` PNG/ICO) and remove unreferenced `resources/images/logo/fevicon.png` and `public/images/logo/fevicon.png`.
   - Update `app/helpers.php:67` only if filename/extension changes; otherwise keep `stockmate-favicon.png` path intact at `192x192` for zero-regression compatibility.

## Phase 2 — Blade & React Loading Attributes (Safe UX & LCP/CLS Improvement)

1. **Blade Landing & Auth Views (`resources/views/` — 38 `<img>` tags, currently 0 `loading="lazy"`):**
   - Keep above-the-fold hero (`resources/views/web/home.blade.php:33`) eager (`fetchpriority="high"` optional, `decoding="async"`).
   - Add `loading="lazy" decoding="async"` and explicit `width`/`height` attributes to below-the-fold images (`home.blade.php` service icons, partner logos, why-choose images, features, steps, testimonials, FAQ toggle icons).
2. **React POS Components (`resources/pos/src/` — 52 `<img>` tags):**
   - Add `loading="lazy" decoding="async"` to the remaining ~35 `<img>` elements in secondary admin tables, modals, and avatars (preserving eager loading for active POS header/logo).

## Phase 3 — Format Modernization & Duplicate Cleanup (`public/images/`, `resources/images/`, `public/logo512.png`)

1. **Compress Remaining Large PNGs/JPEGs (`public/images/`, `resources/pos/`):**
   - Convert or recompress `logo512.png` (`302,411 B`), `infycare-logo.png` (`245,496 B` -> `98,850 B` WebP), and `productCategory_logo.jpeg` (`79,052 B`).
   - Audit and prune verified-unused legacy `infyom.png` / `infycare-logo.png` duplicates once confirmed unused by SuperAdmin/email templates.
2. **Responsive `<picture>` / `srcset` for Landing Hero & Feature Banners:**
   - Serve `<picture>` with `.webp` + fallback `.png`/`.jpeg` for `home.blade.php` hero and feature cards.

## Phase 4 — Upload Pipeline Guardrails (Multi-Tenant Safe)

1. **Upload-Time Optimization:**
   - Enforce max bounding dimensions (e.g., `1600px` max edge for product/landing images) and optional WebP derivative generation in upload/media handlers while keeping `public/uploads/` tenant-scoped paths and `local_protected` private file rules untouched.

---

## Success Criteria for Future Implementation PRs

- No broken `<img>` or CSS `background-image` URLs in Blade landing pages or React POS/Admin routes.
- `resources/images/` -> `public/images/` remains synchronized via `npm run prod` / `webpack.mix.js`.
- Verified before/after byte totals and Chrome visual QA across landing page, POS, and Admin dashboard.
