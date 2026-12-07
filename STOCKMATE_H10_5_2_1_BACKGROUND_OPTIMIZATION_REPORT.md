# StockMate H10.5.2.1 — Landing Background WebP Optimization Report

**Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background`  
**Branch:** `feat/h10-5-2-1-landing-background-webp`  
**Base Commit (`origin/main`):** `6a3946f87dc8a72faa382ea62af72157e0dbe6be` (includes H10.5.1 PR #14 `7deedf51b6c2b0578149e9284e8d99141b5654c1`)  
**Verdict:** `PASS WITH CONDITIONS`

---

## 1. Scope & Files Changed

Strictly limited to optimizing the landing page background image `choose-bg.png` in `resources/views/web/home.blade.php`:

- **Modified:** `resources/views/web/home.blade.php` (lines 94–110: replaced `bg-[url('../assets/images/choose-bg.png')]` on the below-the-fold "Why Choose" `<section>` with `.why-choose-bg` using a CSS fallback-first declaration and `@supports` `image-set(..., type("image/webp"))` enhancement; no JavaScript detection, no unrelated CSS or template edits)
- **Added:** `public/assets/images/choose-bg.webp`
- **Unchanged (Fallback Preserved):** `public/assets/images/choose-bg.png`

---

## 2. Original Asset & SHA-256 Verification

- **Original Path:** `public/assets/images/choose-bg.png`
- **Original SHA-256 (verified before & after):** `60c8470a8467d2609d06d8eec5207a7742cf5800efde91fdbedefc66e244d6c7`
- **Rendering Context:** Below-the-fold `<section>` CSS `background-image` (`bg-no-repeat bg-cover`) inside `resources/views/web/home.blade.php` (rendered with Tailwind Play CDN `public/assets/js/tailwindcss.js` per `resources/views/web/layouts/app.blade.php`).

---

## 3. Conversion Settings & Measurements

- **Tool & Command:** `cwebp -q 80 -m 6 public/assets/images/choose-bg.png -o public/assets/images/choose-bg.webp`
- **Decode Verification:** `dwebp public/assets/images/choose-bg.webp` succeeded (`1920 x 2344 (with alpha)`).

| Metric | Original PNG | Optimized WebP (`-q 80 -m 6`) |
|---|---:|---:|
| File size | `1,534,228 B` (`1,498.3 KB`) | `20,806 B` (`20.3 KB`) |
| Dimensions | `1920 × 2344` | `1920 × 2344` |
| Alpha channel | Yes | Yes (lossless alpha: `7,939 B`, `99.0 dB`) |
| Format | PNG | WebP (lossy RGB + lossless alpha) |

- **Bytes Saved:** `1,513,422 B`
- **Asset-Size Reduction:** `98.64%`
- **Note:** This measures static asset size reduction on `choose-bg.webp` vs `choose-bg.png` (and excludes `public/assets/js/tailwind-config.js:48`, which remains untouched per scope). Full-page transferred byte savings and Lighthouse scores were not measured in a live browser session (see Known Limitations).

---

## 4. Visual Quality Review

- Inspected `choose-bg.webp` (`-q 80 -m 6`, `Y-U-V-All-PSNR 53.59 dB`) alongside `q85` (`22,336 B`), `q90` (`26,216 B`), `q95` (`46,986 B`), and `-lossless` (`661,450 B`).
- Diagonal stripe geometry, subtle purple/gray gradient transitions, and alpha transparency match the lossless WebP reference with zero visible banding or blocking artifacts at `q80 -m 6`.

---

## 5. Browser Compatibility & Fallback

- **Fallback-first CSS (`resources/views/web/home.blade.php`):**
  1. `.why-choose-bg` sets `background-image: url("{{ asset('assets/images/choose-bg.png') }}");` unconditionally for legacy browsers.
  2. `@supports (background-image: image-set(url("{{ asset('assets/images/choose-bg.webp') }}") type("image/webp")))` upgrades supporting browsers (Chrome 113+, Edge 113+, Firefox 113+, Safari 17+) to `choose-bg.webp` with `choose-bg.png` listed as fallback inside `image-set(...)`.
  3. Zero JavaScript browser detection used.

---

## 6. Verification Results

- **Original PNG SHA-256 unchanged:** PASS (`60c8470a8467d2609d06d8eec5207a7742cf5800efde91fdbedefc66e244d6c7`)
- **WebP dimensions & alpha:** PASS (`1920 x 2344`, `hasAlpha: yes` via `sips` & `dwebp`)
- **PHP syntax check (`php -l resources/views/web/home.blade.php`):** PASS (`No syntax errors detected`)
- **HTTP asset delivery (`php -S 127.0.0.1:18091 -t public` + `curl -I`):**
  - `GET /assets/images/choose-bg.webp` -> `200 OK`, `Content-Type: image/webp`, `Content-Length: 20806`
  - `GET /assets/images/choose-bg.png` -> `200 OK`, `Content-Type: image/png`, `Content-Length: 1534228`
- **`git diff --check`:** PASS (exit code `0`)
- **`git status --short`:**
  - `M resources/views/web/home.blade.php`
  - `?? public/assets/images/choose-bg.webp`
  - `?? STOCKMATE_H10_5_2_1_BACKGROUND_OPTIMIZATION_REPORT.md`

---

## 7. Known Limitations

- **Full Laravel / Chrome Desktop & Mobile Rendering:** Not executed in `/Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background` because untracked `.env`, `vendor/`, `node_modules/`, and database state are absent in this fresh isolated worktree. Recommend running a quick Chrome visual/network check in the main runtime environment or CI staging after review.
- **No `npm run prod` run:** Not required because `resources/views/web/home.blade.php` is a Blade template using Tailwind Play CDN (`public/assets/js/tailwindcss.js`), and React/Mix assets were out of scope.
