# StockMate AI Copilot — Robot Mascot & Orange Face Branding Report

## 1. Original Asset Inspection

- **Source Reference**: `https://surma-agro.com/storage/logos/chat.json` (Lottie vector animation, `v5.7.0`, `682×902` viewBox, `30 fps`, `180` frames / 6s loop).
- **Local Mascot Files**:
  - Animated Lottie JSON: `public/images/ai/surma-robot-mascot.json`
  - Static / Reduced-Motion / Fallback PNG: `public/images/ai/stockmate-robot-static.png` (`512×680`, RGBA transparent background)
- **Original Layer Inventory** (`10` layers):
  - `ind=1` (`eyes`, parent `2`): 6 shape groups (right eye, mouth glow, right eye glow, smiling mouth fill, left eye, left eye glow) with blink (`tr.s` frames `17–22` and `110–115`) and glance (`ks.p` across frames `0–165`).
  - `ind=2` (`Face`, parent `3`): 1 rounded display panel (`Group 1`, radial gradient `t=2`, originally `#113C30` → `#163E33` → `#091C17`).
  - `ind=3` (`head`, parent `5`), `ind=4` (`ears`, parent `3`), `ind=5` (`body`), `ind=6/7` (`r hand 2` / `r hand`, parent `5`), `ind=8/9` (`l hand 2` / `l hand`, parent `5`), `ind=10` (`Objects` ground shadow): white/silver 3D body, antenna, ears, arms, specular highlights, floating bob, arm sway, and shadow scale.

All `180` frames, transforms, blinks, directional glances, body float, arm sway, and white/silver body layers (`ind=3` through `ind=10`) were preserved untouched.

---

## 2. Exact Colors Applied

| Element | Target Token / Purpose | Hex / Alpha Applied | Normalized Lottie RGB |
|---|---|---|---|
| Face Display Highlight (center) | Face highlight | `#FF8A3D` (stop `0.0`) | `[1.0, 0.541176, 0.239216]` |
| Face Display Primary | Dashboard orange | `#F45B0B` (stop `0.45`) | `[0.956863, 0.356863, 0.043137]` |
| Face Display Rim Depth | Face shadow/depth | `#9A3412` (stop `1.0`) | `[0.603922, 0.203922, 0.070588]` |
| Left & Right Eyes | Main LED & warm edge | `#FFFFFF` → `#FFF7ED` | `[1.0, 1.0, 1.0]` → `[1.0, 0.968627, 0.929412]` |
| Smiling Mouth | Main LED fill | `#FFFFFF` | `[1.0, 1.0, 1.0]` |
| Eye & Mouth LED Halos | Soft radial LED glow | `#FFFFFF` → `#FFF7ED` (`alpha: 0.75 → 0.28 → 0.0`, group opacity `70`) | Feathered radial glow |
| Launcher Ambient Glow | Orange glow + navy shadow | `#F45B0B` / `#F97316` + `#092B48` | CSS `drop-shadow` |
| Speaking Waveform | Branded speaking bars | `#FFFFFF` → `#F97316` | CSS linear gradient |

---

## 3. Lottie Layers Modified

Only the two face/expression layers in `public/images/ai/surma-robot-mascot.json` were edited:

1. **Layer `ind=2` (`nm: "Face"`) → `Group 1` (`gf` radial gradient)**
   - Replaced the dark emerald radial gradient (`#113C30` / `#163E33` / `#091C17`) with `#FF8A3D` (`0.0`) → `#F45B0B` (`0.45`) → `#9A3412` (`1.0`).
2. **Layer `ind=1` (`nm: "eyes"`)**
   - `Group 1` (Right Eye) & `Group 5` (Left Eye) radial gradients (`gf`): `#FFFFFF` (`0.0`–`0.65`) → `#FFF7ED` (`1.0`).
   - `Group 4` (Smiling Mouth) solid fill (`fl`): `#FFFFFF` (`[1, 1, 1]`).
   - `Group 2` (Mouth Halo), `Group 3` (Right Eye Halo), `Group 6` (Left Eye Halo): converted cyan halos (`#96F5FF` / `#75EBF7` / `#54E0EF` at opacity `6`) into soft feathered white LED glows (`#FFFFFF` → `#FFF7ED`, alpha stops `0.75 → 0.28 → 0.0`, group opacity `70`).

---

## 4. Static PNG Fallback & Minimal Launcher Polish

- **Regenerated `public/images/ai/stockmate-robot-static.png`**:
  - Rendered frame `0` of the customized `surma-robot-mascot.json` via `lottie-web` + Headless Chrome with a transparent surface (`512×680`, RGBA, corner alpha `0`).
  - Matches the Lottie robot: white/silver body, `#F45B0B` StockMate orange face, glowing white LED eyes and smile, and zero green status dot.
- **Minimal Clean Launcher**:
  - Removed the green online/active status indicator (`.sm-copilot-status-dot`, border, ring, and pulse animation) from both `CopilotLauncher.jsx` and `copilot.css` on desktop and mobile.
  - Preserved all Copilot functionality, `aria-label="Open StockMate AI Assistant"`, keyboard interaction (`Enter`/`Space`/`Escape`), `prefers-reduced-motion` static fallback, and `idle` / `thinking` / `speaking` states.

---

## 5. Files Changed

- `public/images/ai/surma-robot-mascot.json` — StockMate orange face gradient + white illuminated LED eyes/mouth + feathered white glow.
- `public/images/ai/stockmate-robot-static.png` — Regenerated transparent `512×680` PNG matching the customized Lottie mascot.
- `resources/pos/src/components/AI/CopilotWidget.jsx` — Syncs `aiState` (`idle` / `thinking` / `speaking`) between drawer and launcher.
- `resources/pos/src/components/AI/CopilotLauncher.jsx` — Renders transparent Lottie robot with static PNG fallback, cache-busted local JSON fetch, state badges, and clean launcher without green status dot.
- `resources/pos/src/components/AI/CopilotDrawer.jsx` — Reports `thinking` / `speaking` / `idle` states and renders mascot avatar in header and welcome card while preserving all Laravel/Sanctum/SSE/Bangla/English/voice/action features.
- `resources/pos/src/components/AI/copilot.css` — StockMate `#F97316` / `#F45B0B` / `#092B48` styling, orange/navy drop-shadow glow, responsive mobile sizing (`56×66`), safe-area insets, reduced-motion support, and removal of status dot rules.
- `resources/pos/src/__tests__/aiCopilotWidget.test.js` — Updated Jest tests covering entitlements, Super Admin access, open/close/Escape, absence of `.sm-copilot-status-dot`, `prefers-reduced-motion`, Bangla UI, and SSE `thinking` → `speaking` → `idle` transitions.
- Built bundle artifacts: `public/js/chunks/ai-copilot-widget.18cb0931.js`, `public/js/app.js`, `public/mix-manifest.json`.
- `docs/ai-copilot/STOCKMATE-ROBOT-BRANDING-REPORT.md` — This report.

---

## 6. Build and Test Results

- **AI Copilot Jest Suite** (`npx jest resources/pos/src/__tests__/aiCopilotWidget.test.js --no-coverage`):
  - **Passed**: `6 / 6` tests in `1 / 1` suite (`0.953s`).
- **Frontend Production Build** (`PATH="/Users/macminim4/.nvm/versions/node/v16.20.2/bin:$PATH" npx mix --production --no-progress`):
  - Compiled with 4 pre-existing CSS `color-adjust` autoprefixer warnings in `style.css` / `style.rtl.css`; zero errors. Emitted `public/js/chunks/ai-copilot-widget.18cb0931.js` (`41,123` bytes) and updated `public/mix-manifest.json`.
- **Live Browser QA (`http://127.0.0.1:8095`, Headless Chrome CDP)**:
  - Logged in as `admin@stockmate.com`, verified desktop (`1440×900`) and mobile (`375×812`) viewports.
  - Verified `/images/ai/surma-robot-mascot.json?v=stockmate-orange` (`200`), `/images/ai/stockmate-robot-static.png` (`200`), and `/js/chunks/ai-copilot-widget.18cb0931.js` (`200`).
  - Verified thinking state (`wrapThinking: true`, `dotsVisible: true`, `badgeVisible: true`), Bangla UI & SSE reply (`banglaMsgCount: 1`), and POS screen (`/user/pos`, `hasPosScreen: true`, `hasLauncherOnPos: false`, `paymentBtnVisible: true`).
  - Browser console errors: `0`, uncaught page errors: `0`, network `>= 400` errors: `0`.

---

## 7. Desktop & Mobile QA Screenshots

Captured in conversation artifacts:
- Desktop Launcher (`1440×900`): `qa-desktop-launcher.png`
- Desktop Drawer Open (`1440×900`): `qa-desktop-drawer-open.png`
- Desktop Thinking State (`1440×900`): `qa-desktop-thinking.png`
- Desktop Bangla SSE Chat (`1440×900`): `qa-desktop-bangla-sse.png`
- Desktop POS Screen Non-Interference (`1440×900`): `qa-desktop-pos.png`
- Mobile Launcher (`375×812`): `qa-mobile-launcher.png`
- Mobile Drawer Open (`375×812`): `qa-mobile-drawer-open.png`

---

## 8. Remaining Notes / Limitations

- Local Node `v26.15.1` fails with `laravel-mix@6.0.6` due to `yargs@17.5.1` ESM resolution; building with Node `v16.20.2` (matching `package.json` `"engines": { "node": "16.x" }`) compiles cleanly.
- On `/user/pos`, `PosMainPage` renders outside `MasterLayout`, so the floating `CopilotWidget` is intentionally not rendered over POS checkout controls (`Hold`, `Reset`, `Pay Now`).
- All changes remain local on branch `feature/stockmate-ai-copilot`; no commits, pushes, database changes, or production deployments were performed.
