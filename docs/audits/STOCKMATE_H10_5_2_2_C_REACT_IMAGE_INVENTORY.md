# StockMate H10.5.2.2-C — React Image Asset Inventory

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_C_Audit`
**Branch:** `audit/h10-5-2-2-c-react-images`
**Base Commit (`origin/main`):** `b56ce6fc9666cebd6d9773acc85d6ca6946d3807` (PR #17 merged)
**Mode:** Strictly Read-Only Audit

---

## 1. Target Asset Inventory

### C-1: `productCategory_logo.jpeg` (3 byte-identical copies = `237,156 B`)
- **Format & Dimensions:** JPEG, `680×600`, `alpha=no`
- **SHA-256 (all 3 copies):** `2665a8a6b13720f6b837389d509691b306b863f31745bf672b9300fdddcb333f`
- **Visual Content:** Grayscale photo/landscape placeholder icon on a solid white background.
- **Copies:**
  1. `public/images/productCategory_logo.jpeg` (`79,052 B`)
  2. `resources/images/productCategory_logo.jpeg` (`79,052 B`)
  3. `resources/pos/src/assets/images/productCategory_logo.jpeg` (`79,052 B`)

### C-2: `brand_logo.png` (3 byte-identical copies = `76,683 B`)
- **Format & Dimensions:** PNG, `600×600`, `alpha=yes`
- **SHA-256 (all 3 copies):** `a8c9b7ac1c53b548176e33145b9aaa3d8736603719c47d73edf98bbbd49f20ff`
- **Visual Content:** Light-gray `"NO IMAGE"` camera-with-slash placeholder on a transparent background.
- **Copies:**
  1. `public/images/brand_logo.png` (`25,561 B`)
  2. `resources/images/brand_logo.png` (`25,561 B`)
  3. `resources/pos/src/assets/images/brand_logo.png` (`25,561 B`)

---

## 2. Related React-Imported Images (Context Only, Not In Scope)

Other images imported directly by `resources/pos/src/` components under `resources/pos/src/assets/images/`:
- `avatar.png` (`4,618 B`), `warning.png` (`12,239 B`), `reset.png` (`18,058 B`), `remove.png` (`1,603 B`)
- `paymentSuccessful.png` (`32,340 B`), `paymentFailed.png` (`27,747 B`)
- `manual.svg`, `paypal.svg`, `razorpay.svg`, `paystack.svg`, `stripe.svg` (`ComparePlan.jsx`)
