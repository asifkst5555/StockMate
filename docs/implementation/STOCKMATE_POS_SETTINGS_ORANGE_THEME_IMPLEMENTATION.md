# STOCKMATE POS SETTINGS — ORANGE THEME IMPLEMENTATION

**Scope:** Local development only. Scoped exclusively to Admin → Settings → POS Settings (`.pos-settings-page` and `.pos-settings-modal`). No global color changes, no backend or database changes.

## 1. Design Tokens (`PosSetting.css`)
Defined scoped CSS custom properties on `.pos-settings-page, .pos-settings-modal`:
- `--sm-orange: #FF6B00`
- `--sm-orange-hover: #E85D00`
- `--sm-orange-light: #FFF1E6`
- `--sm-orange-hover-bg: #FFF8F2`
- `--sm-orange-border: #FFD1B3`
- `--sm-text-primary: #181C32`
- `--sm-text-secondary: #6B7280`
- `--sm-success: #16A34A`
- `--sm-white: #FFFFFF`
- `--sm-border: #E5E7EB`
- `--sm-bg: #F5F7FA`
- `--sm-switch-off: #D1D5DB`

## 2. Component & Control Updates
1. **Product Grid Columns (2–6)** (`PosSetting.css`):
   - Selected (`.pos-grid-column-option.is-active`): `border: 2px solid #FF6B00`, `background-color: #FFF1E6`, count `#FF6B00`, description `#E85D00`.
   - Unselected: `#FFFFFF` background, `#E5E7EB` border.
   - Hover: `#FFF8F2` background, `#FF6B00` border, `150ms` transition.
   - Focus: `2px solid #FF6B00` outline.
2. **Warehouse Availability, Display Options & Other Switches** (`PosSetting.css`):
   - Enabled (`.pos-settings-page .form-switch .form-check-input:checked`): `#FF6B00` track & border.
   - Disabled/Unchecked (`.pos-settings-page .form-switch .form-check-input`): `#D1D5DB` track & border with white knob SVG.
   - Focus ring: `#FF6B00` border + `0 0 0 0.2rem rgba(255, 107, 0, 0.22)`.
   - Preserved `Enabled` green badge (`bg-light-success text-success`), `Disabled` gray badge (`bg-light-secondary text-secondary`), and `Show`/`Hide` labels.
3. **Badges & Audio Upload Control** (`PosSetting.css`):
   - `.pos-settings-page .badge.bg-light-primary.text-primary` (`Default`, `Selected: N Columns`): `#FFF1E6` background, `#FF6B00` text, `1px solid #FFD1B3`.
   - `.pos-settings-page .pos-audio-button .btn-outline-primary`: `#FF6B00` border/text, `#FF6B00` solid hover with white text.
4. **Save & Reset Actions + Modal** (`PosSetting.js`, `PosSetting.css`):
   - Added `className="pos-settings-modal"` to the Reset Confirmation `<Modal>` in `PosSetting.js`.
   - Save Settings & Confirm Reset `.btn-primary`: `#FF6B00` background, `#FFFFFF` text, `#E85D00` hover/active.
   - Reset to Defaults `.btn-light-secondary`: neutral `#F5F7FA` background, `#E5E7EB` border, `#181C32` text (non-destructive).
5. **Semantic Status Alerts:**
   - Preserved `.alert-success` (green), `.alert-danger` (red), and `.alert-warning` (amber).
