# StockMate POS — ImageCropUpload Modal Scaling & Layout Bugfix Report

**Production URL:** `https://pos.ddgbd.com`  
**Status:** Fixed locally, verified in Jest & production Mix build, and deployed (`js/app.js` & `mix-manifest.json` only).

---

## 1. Root Cause Identified
1. **Unscaled Image Rendering:** `ImageCropUpload.js` rendered `<img className="crop-frame__image" />` with CSS `max-height: 100%` and no explicit cover-scaled dimensions (`displayImageMetrics`), causing wide/large images to render larger than the `300×300` crop frame and mismatch `cropUtils.js`'s `baseScale`.
2. **Missing Modal Viewport Containment:** `_image-crop-upload.scss` did not constrain `.modal-dialog` (`max-width: min(760px, calc(100vw - 1.5rem))`) or `.modal-content` (`max-height: calc(100vh - 1.5rem)`) with scrollable `.modal-body`, allowing tall modals to clip zoom controls and footer buttons (`Cancel` / `Confirm Crop`).
3. **Unclamped Drag Offsets:** `handlePointerMove` did not clamp drag offsets to scaled image boundaries.

---

## 2. Changes Applied
- `resources/pos/src/shared/image-upload/ImageCropUpload.js`
  - Added `displayImageMetrics` computing exact cover-scaled `width` and `height` from `naturalWidth`, `naturalHeight`, `rotation`, and `frameDimensions` (matching `cropUtils.js` 1:1).
  - Applied exact scaled `width` / `height` to both the main crop workspace `<img>` and the `.crop-live-preview` `<img>`.
  - Added responsive `viewportWidth` tracking (`frameDimensions` scales down cleanly on `<576px` mobile viewports) and `clampOffset()` drag boundary clamping.
- `resources/pos/src/assets/scss/components/_image-crop-upload.scss`
  - Constrained `.modal-dialog` and `.modal-content` to viewport bounds (`max-height: calc(100vh - 1.5rem)`), kept `.modal-header` / `.modal-footer` `flex-shrink: 0` (always visible), and made `.modal-body` `overflow-y: auto`.
  - Preserved `.crop-frame--square { border-radius: 0 !important; }` (4 square corners, never circular).
- `resources/pos/src/__tests__/imageCropUpload.test.js`
  - Added test covering `1200×800` landscape (`450×300`), `800×1200` portrait (`300×450`), `500×500` square (`300×300`), and `4000×3000` high-res (`347×260` on `375px` mobile viewport) with visible `Confirm crop` / `Cancel crop`.

---

## 3. Verification Results
- **Jest / RTL:** `2` suites passed, **`10/10` tests passed** (`1.235s`).
- **Production Mix Build (`npm run production`):** Exited `0` (`webpack compiled with 4 warnings` — pre-existing autoprefixer warnings only).
- **Hostinger Backup & Minimal Frontend Deploy:**
  - Pre-fix backup: `/home/u776743488/backups/crop_modal_fix_20261203_054614/public_assets_pre_crop_fix.tar.gz` (`1.8M`, `tar -tzf` OK).
  - Deployed: `js/app.js` (`8.0M`), `js/app.js.LICENSE.txt`, `mix-manifest.json` (`6.2K`) — zero backend files touched.
- **Live Browser Check Note:** Automated Chrome DevTools connection was blocked on this macOS host by `EPERM: operation not permitted` reading `DevToolsActivePort`. Please hard-refresh (`Cmd+Shift+R`) `https://pos.ddgbd.com` to confirm visually in Chrome.
