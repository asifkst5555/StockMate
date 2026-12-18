# STOCKMATE POS SETTINGS — PHASE ORANGE THEME FIX 2 REPORT

**Scope:** Local development only. Scoped exclusively to `.pos-settings-page` and `.pos-settings-modal`. No global Bootstrap switch changes, no backend or database changes.

## Changes Applied

1. **`resources/pos/src/components/settings/PosSetting.css`**
   - Overrode `style.css:16227` (`background-color: #6571FF !important`) and `custom.css:2375` (`border-color: #ebedf3`) using `!important` scoped strictly to `.pos-settings-page .form-switch .form-check-input`:
     - **Unchecked / Disabled track:** `background-color: var(--sm-switch-off) !important;` (`#D1D5DB`), `border-color: var(--sm-switch-off) !important;`, white thumb SVG.
     - **Checked / Enabled track:** `background-color: var(--sm-orange) !important;` (`#FF6B00`), `border-color: var(--sm-orange) !important;`, white thumb SVG.
     - **Focus ring:** `border-color: var(--sm-orange) !important;`, `box-shadow: 0 0 0 0.2rem rgba(255, 107, 0, 0.20) !important;`.
   - Added `.pos-display-toggle-card__state--show` (`#FF6B00`) and `.pos-display-toggle-card__state--hide` (`#6B7280`).
   - Preserved the already-working orange Grid Column selector (`#FFF1E6`, `2px solid #FF6B00`, `#FF6B00`/`#E85D00`), Save/Reset buttons, and semantic status badges (`Enabled` green, `Disabled` gray).

2. **`resources/pos/src/components/settings/PosSetting.js`**
   - Replaced `checked ? 'text-success' : 'text-muted'` on `.pos-display-toggle-card__state` with `checked ? 'pos-display-toggle-card__state--show' : 'pos-display-toggle-card__state--hide'` so `Show` labels render in `#FF6B00` instead of green.

3. **`resources/pos/src/__tests__/posSettingsPhaseC.test.js`**
   - Updated the Orange Theme Alignment test to verify `!important` switch track rules (`var(--sm-orange) !important`, `var(--sm-switch-off) !important`) and verify that rendered `Show` / `Hide` labels use `pos-display-toggle-card__state--show` / `pos-display-toggle-card__state--hide` without `text-success`.
