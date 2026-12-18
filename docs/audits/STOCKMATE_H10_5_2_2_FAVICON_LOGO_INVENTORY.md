# StockMate H10.5.2.2 — Favicon & Logo Asset Inventory

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit`  
**Branch:** `audit/h10-5-2-2-favicon-logo`  
**Base Commit (`origin/main`):** `9f14bee94e58f75c4f5509f93e670e218a877754` (PR #15 merged)  
**Scope:** Strictly read-only inventory of all favicon, touch/PWA icon, and logo assets across the repository (excluding `.git`, `vendor`, `node_modules`, `docs`).

---

## 1. Executive Summary

- **Total Favicon/Logo Assets Identified:** `40` files (`38` pattern-matched + `2` `infyom.png` legacy branding copies) totaling **`3,752,701 B` (`3.58 MiB`)**.
- **Duplicate SHA-256 Groups:** `10` groups (including `4`-copy groups across `resources/images/` -> `public/images/` Mix copies and legacy aliases).

---

## 2. Complete Asset Inventory (Sorted by Size Descending)

| Size (Bytes) | Format | Dimensions | Alpha | SHA-256 (prefix) | Path |
|---:|---|---|---|---|---|
| 380,456 | `.png` | `1000x1000` | `yes` | `ba633af6ee0c` | `public/images/logo/fevicon.png` |
| 380,456 | `.png` | `1000x1000` | `yes` | `ba633af6ee0c` | `public/images/logo/stockmate-favicon.png` |
| 380,456 | `.png` | `1000x1000` | `yes` | `ba633af6ee0c` | `resources/images/logo/fevicon.png` |
| 380,456 | `.png` | `1000x1000` | `yes` | `ba633af6ee0c` | `resources/images/logo/stockmate-favicon.png` |
| 302,411 | `.png` | `512x512` | `yes` | `d75a139a7b39` | `public/logo512.png` |
| 302,411 | `.png` | `512x512` | `yes` | `d75a139a7b39` | `resources/pos/public/logo512.png` |
| 245,496 | `.png` | `3275x2183` | `yes` | `2b7cb1a42159` | `public/images/infycare-logo.png` |
| 245,496 | `.png` | `3275x2183` | `yes` | `2b7cb1a42159` | `resources/images/infycare-logo.png` |
| 245,496 | `.png` | `3275x2183` | `yes` | `2b7cb1a42159` | `public/images/infyom.png` |
| 245,496 | `.png` | `3275x2183` | `yes` | `2b7cb1a42159` | `resources/images/infyom.png` |
| 79,052 | `.jpeg` | `680x600` | `no` | `2665a8a6b137` | `public/images/productCategory_logo.jpeg` |
| 79,052 | `.jpeg` | `680x600` | `no` | `2665a8a6b137` | `resources/images/productCategory_logo.jpeg` |
| 79,052 | `.jpeg` | `680x600` | `no` | `2665a8a6b137` | `resources/pos/src/assets/images/productCategory_logo.jpeg` |
| 50,187 | `.png` | `192x192` | `yes` | `6f489c1697ce` | `public/logo192.png` |
| 50,187 | `.png` | `192x192` | `yes` | `6f489c1697ce` | `resources/pos/public/logo192.png` |
| 44,615 | `.png` | `180x180` | `yes` | `fb2ea9607fa5` | `public/apple-touch-icon.png` |
| 25,561 | `.png` | `600x600` | `yes` | `a8c9b7ac1c53` | `public/images/brand_logo.png` |
| 25,561 | `.png` | `600x600` | `yes` | `a8c9b7ac1c53` | `resources/images/brand_logo.png` |
| 25,561 | `.png` | `600x600` | `yes` | `a8c9b7ac1c53` | `resources/pos/src/assets/images/brand_logo.png` |
| 20,380 | `.webp` | `500x166` | `yes` | `5fc89202443c` | `public/images/logo/stockmate-logo.webp` |
| 20,380 | `.webp` | `500x166` | `yes` | `5fc89202443c` | `public/images/logo/store-mate-logo.webp` |
| 20,380 | `.webp` | `500x166` | `yes` | `5fc89202443c` | `resources/images/logo/stockmate-logo.webp` |
| 20,380 | `.webp` | `500x166` | `yes` | `5fc89202443c` | `resources/images/logo/store-mate-logo.webp` |
| 16,742 | `.webp` | `500x167` | `yes` | `ab2e44663383` | `public/images/logo/logo-white.webp` |
| 15,586 | `.webp` | `500x166` | `yes` | `c6705d6da725` | `public/images/logo/logo-black.webp` |
| 11,516 | `.ico` | multi-res | `-` | `f348790e1cc9` | `public/favicon.ico` |
| 11,516 | `.ico` | multi-res | `-` | `f348790e1cc9` | `resources/pos/public/favicon.ico` |
| 8,206 | `.png` | `64x64` | `yes` | `e3922438f19a` | `public/favicon.png` |
| 5,617 | `.png` | `48x48` | `yes` | `7d0b609c2da5` | `public/favicon-48x48.png` |
| 5,603 | `.png` | `195x54` | `yes` | `72f2f902ebf7` | `public/assets/images/logo.png` |
| 3,870 | `.ico` | legacy | `-` | `3d10f7da6c60` | `public/images/favicon.ico` |
| 3,870 | `.ico` | legacy | `-` | `3d10f7da6c60` | `resources/images/favicon.ico` |
| 3,624 | `.png` | `32x32` | `yes` | `f417995405e4` | `public/favicon-32x32.png` |
| 3,394 | `.png` | `195x53` | `yes` | `34bc0b79bf57` | `public/assets/images/footer-logo.png` |
| 2,873 | `.png` | `86x42` | `yes` | `ab79e4e8e4d5` | `public/assets/images/favicon.png` |
| 2,632 | `.svg` | `0 0 841.9 595.3` | `vector` | `6000b0e9b0b0` | `resources/pos/src/logo.svg` |
| 2,221 | `.png` | `16x16` | `yes` | `fe447b524313` | `public/favicon-16x16.png` |
| 2,151 | `.png` | `120x56` | `yes` | `ef92f4d47405` | `public/images/logo.png` |
| 2,151 | `.png` | `120x56` | `yes` | `ef92f4d47405` | `resources/images/logo.png` |
| 2,151 | `.png` | `120x56` | `yes` | `ef92f4d47405` | `resources/pos/src/assets/media/logos/logo.png` |

---

## 3. Exact Duplicate SHA-256 Groups

1. `ba633af6ee0c4e09eef52abb64de7c0f79932f60e37223ae2ccca98697c0f86d` (`380,456 B`, `4` copies): `fevicon.png` + `stockmate-favicon.png` in both `public/images/logo/` and `resources/images/logo/` (`webpack.mix.js:34-35` copies `resources/images` -> `public/images`).
2. `2b7cb1a42159f2011e4f48d2a3bee45cd2d0ab882449e53f49b1d9d63fc8ce84` (`245,496 B`, `4` copies): `infycare-logo.png` + `infyom.png` in both `public/images/` and `resources/images/`.
3. `5fc89202443c421d12d3c3a30a490e19dd5439b3507d04ee5c44bc3c9ef56995` (`20,380 B`, `4` copies): `stockmate-logo.webp` + `store-mate-logo.webp` in both `public/images/logo/` and `resources/images/logo/`.
4. `a8c9b7ac1c53b548176e33145b9aaa3d8736603719c47d73edf98bbbd49f20ff` (`25,561 B`, `3` copies): `brand_logo.png` in `public/images/`, `resources/images/`, `resources/pos/src/assets/images/`.
5. `2665a8a6b13720f6b837389d509691b306b863f31745bf672b9300fdddcb333f` (`79,052 B`, `3` copies): `productCategory_logo.jpeg` in `public/images/`, `resources/images/`, `resources/pos/src/assets/images/`.
6. `ef92f4d47405e053b79ce82702e918ac040c095eb4a569080adb83972a17ed71` (`2,151 B`, `3` copies): `logo.png` in `public/images/`, `resources/images/`, `resources/pos/src/assets/media/logos/`.
7. `d75a139a7b398de9631011d6a0086a0cc7cc7b8b8f5e3bc3f3964109e25daff5` (`302,411 B`, `2` copies): `public/logo512.png`, `resources/pos/public/logo512.png`.
8. `6f489c1697ce5a3380e54fff3355481730190c62339215dae328b3fd6103797d` (`50,187 B`, `2` copies): `public/logo192.png`, `resources/pos/public/logo192.png`.
9. `f348790e1cc9c118322fd9e1ac105b0b4b47556585e148da5eed8cece6462a01` (`11,516 B`, `2` copies): `public/favicon.ico`, `resources/pos/public/favicon.ico`.
10. `3d10f7da6c603178340081668c4ac5b3ae9743ca9a262ab0fcd312fbb9f48bdd` (`3,870 B`, `2` copies): `public/images/favicon.ico`, `resources/images/favicon.ico`.
