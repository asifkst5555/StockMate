# StockMate H10.5.2.2-C — React Image Optimization Roadmap

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_C_Audit`
**Branch:** `audit/h10-5-2-2-c-react-images`
**Base Commit (`origin/main`):** `b56ce6fc9666cebd6d9773acc85d6ca6946d3807`

---

## 1. Sample Optimization Measurements (Non-Destructive, `/tmp`)

| Asset | Current Size | Option A: Format-Preserving | Option B: WebP Conversion |
|---|---:|---|---|
| `productCategory_logo.jpeg` (`680×600` JPEG, `alpha=no`) | `79,052 B` (×3 = `237,156 B`) | **Progressive JPEG q85 (`optimize=True`):** **`8,728 B`** (**-70,324 B / -88.96%** per copy; **`-210,972 B`** across 3 copies). *(Lossy JPEG recompression)* | `cwebp -q 80 -m 6`: **`2,552 B`** (**-96.77%** per copy). Requires editing 3 React imports + `npm run prod` rebuild. |
| `brand_logo.png` (`600×600` PNG, `alpha=yes`) | `25,561 B` (×3 = `76,683 B`) | **Lossless PNG (`optimize=True`):** **`24,200 B`** (**-1,361 B / -5.32%** per copy; **`-4,083 B`** across 3 copies; `RGBA` pixel-identical). | `cwebp -q 85 -m 6`: **`3,208 B`** (**-87.45%** per copy). Requires editing 14 React imports + `BusinessInformation.php:25` + Jest mock + `npm run prod` rebuild. |

---

## 2. Implementation Recommendations by Category

### Safe to Optimize Immediately (Zero Code/Build/Test Risk)
- **C-1 (`productCategory_logo.jpeg` as Progressive JPEG q85):**
  - Reduces `79,052 B` -> **`8,728 B`** (**-88.96%**, saving **`210,972 B`** across 3 copies) while preserving `.jpeg` format, `680×600` dimensions, React imports, and Laravel Mix paths. (Recommend visual check at `q85` vs original to confirm crispness of the gray placeholder icon.)
- **C-2 (`brand_logo.png` Lossless PNG):**
  - Reduces `25,561 B` -> **`24,200 B`** (`-5.32%`, saving `4,083 B` across 3 copies) with zero pixel change, zero alpha change, and zero Jest/PHP/React impact.

### Requires WebP Conversion & Coordinated Build/Test Changes (Higher Churn)
- Converting `brand_logo.png` (and/or `productCategory_logo.jpeg`) to `.webp` yields an extra ~`63 KB` (for `brand_logo` ×3) + ~`18.5 KB` (for `productCategory_logo` ×3) compared to Option A, **but** touches 17 React components, `app/Models/BusinessInformation.php:25`, `resources/pos/src/__tests__/productDetailRender.test.js:11`, and requires `npm run prod` JS bundle rebuilds. Not justified solely for `brand_logo.png` unless bundled into a broader React asset modernization PR.

---

## 3. Recommended Next Implementation Phase (H10.5.2.2-C-1)

1. Optimize all 3 copies of `productCategory_logo.jpeg` in-place to progressive `quality=85` JPEG (`79,052 B` -> `8,728 B`, **-88.96%**).
2. Losslessly optimize all 3 copies of `brand_logo.png` in-place (`25,561 B` -> `24,200 B`, **-5.32%**, exact RGBA pixel match).
3. Total savings: **`215,055 B`** (`-68.52%` across the 6 files) with **zero** React, PHP, Jest, or Webpack changes required.
