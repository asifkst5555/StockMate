# STOCKMATE POS SETTINGS — ORANGE THEME AUDIT

## 1. Files Inspected
- `resources/pos/src/components/settings/PosSetting.js`
- `resources/pos/src/components/settings/PosSetting.css`
- `resources/pos/src/__tests__/posSettingsPhaseC.test.js`
- `resources/pos/src/assets/css/style.css` (Bootstrap / theme defaults)

## 2. Purple / Blue / Indigo Accents Found

| Area | Selector / Element | Current Styling | Target StockMate Token |
| :--- | :--- | :--- | :--- |
| Grid Columns (Hover) | `.pos-grid-column-option:hover:not(:disabled)` (`PosSetting.css:112`) | `border-color: #6571ff; background-color: #f5f6ff;` | `border-color: #FF6B00; background-color: #FFF8F2;` |
| Grid Columns (Focus) | `.pos-grid-column-option:focus-visible` (`PosSetting.css:117`) | `outline: 2px solid #6571ff;` | `outline: 2px solid #FF6B00;` |
| Grid Columns (Selected) | `.pos-grid-column-option.is-active` (`PosSetting.css:122`) | `border-color: #6571ff; background-color: #eef0ff; color: #3d48d6; box-shadow: 0 0 0 1px #6571ff;` | `border: 2px solid #FF6B00; background-color: #FFF1E6; color: #FF6B00;` (description `#E85D00`) |
| Warehouse & Display Switches | `.form-switch .form-check-input` (`PosSetting.js` + `style.css`) | Theme default purple/blue `#6571ff` checked fill & focus ring | Checked `#FF6B00`, unchecked `#D1D5DB`, subtle orange focus ring `rgba(255, 107, 0, 0.25)` |
| `Default` Warehouse Badge | `.badge.bg-light-primary.text-primary` (`PosSetting.js:417`) | Theme primary blue/purple badge | Light orange `#FFF1E6`, text `#FF6B00`, border `1px solid #FFD1B3` |
| `Selected: N Columns` Badge | `.badge.bg-light-primary.text-primary` (`PosSetting.js:462`) | Theme primary blue/purple badge | Light orange `#FFF1E6`, text `#FF6B00`, border `1px solid #FFD1B3` |
| Audio Upload Button | `.pos-audio-button .btn-outline-primary` (`PosSetting.js:575`) | Theme primary purple/blue outline button | `#FF6B00` border/text, `#FFF1E6` hover |
| Save Settings Button | `.pos-settings-actions .btn-primary` (`PosSetting.js:652`) | Theme primary purple/blue button | `#FF6B00` background, `#FFFFFF` text, `#E85D00` hover |
| Confirm Reset Modal Button | `<Modal>` `.btn-primary` (`PosSetting.js:691`) | Theme primary purple/blue button | Scoped via `pos-settings-modal` to `#FF6B00` / `#E85D00` hover |

## 3. Preserved Elements
- **Semantic Status Colors:** `Enabled` (`bg-light-success text-success`), `Disabled` (`bg-light-secondary text-secondary`), `Show`/`Hide` (`text-success`/`text-muted`), `.alert-success`, `.alert-danger`, `.alert-warning`.
- **Reset to Defaults Button:** Remains neutral (`btn-light-secondary` with neutral border/text), not destructive red.
- **Business Logic & State:** Per-store settings, warehouse toggles, grid column selection (2–6), display options, audio upload, Save API, and Reset modal logic remain unchanged.
