# STOCKMATE POS SETTINGS — PHASE ORANGE THEME FIX 2 AUDIT

## 1. Root Cause of Remaining Purple/Blue Switches & Green Show Labels

### A. Winning Switch CSS Rule (`#6571FF !important`)
Inspecting `resources/pos/src/assets/css/style.css` (lines `16222–16228`) revealed the exact rule overriding `PosSetting.css`:

```css
.form-switch .form-check-input {
  cursor: pointer;
  background-image: url("data:image/svg+xml,%3csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%27-4 -4 8 8%27%3e%3ccircle r=%273%27 fill=%27%23ffffff%27/%3e%3c/svg%3e") !important;
}
.form-switch .form-check-input:checked {
  background-color: #6571FF !important;
}
```

Additionally, `style.css` (`2958`) sets `.form-check-input:checked { background-color: #6571FF; border-color: #6571FF; }`, and `custom.css` (`1121–1129`, `2375–2378`) sets `.form-check-input { background-color: #ebedf3; border-color: #ebedf3; }` and `.form-check-input:focus { outline: none !important; border-color: #ebedf3; }`.

Because `style.css:16227` uses `!important` on `background-color: #6571FF !important`, the non-`!important` rule in `PosSetting.css` lost the cascade, leaving all Warehouse Availability switches, all 8 Product Display Option switches, POS click sound switch, and Show out-of-stock switch purple (`#6571FF`) when checked.

### B. Green `Show` Labels (`PosSetting.js:323-329`)
In `PosSetting.js`, `renderDisplayToggle` applied Bootstrap's `text-success` class to every `Show` state label:
```jsx
<span className={`pos-display-toggle-card__state ${checked ? 'text-success' : 'text-muted'}`}>
    {checked ? 'Show' : 'Hide'}
</span>
```
This caused all active `Show` labels to render green instead of StockMate orange (`#FF6B00`) / neutral gray (`#6B7280`).

## 2. Fix Strategy (Scoped Strictly to POS Settings)
1. In `PosSetting.css`, scope switch overrides to `.pos-settings-page .form-switch .form-check-input` (covering unchecked, `:checked`, `:focus`, and `:checked:focus`) with `!important` on `background-color` and `border-color` to cleanly beat `style.css:16227` (`#6571FF !important`) and `custom.css:2375` without touching global `.form-switch` styles on any other page.
2. Set unchecked track to `#D1D5DB` with white thumb, checked track & border to `#FF6B00`, and focus ring to `0 0 0 0.2rem rgba(255, 107, 0, 0.20)`.
3. In `PosSetting.js` and `PosSetting.css`, replace `text-success` / `text-muted` on `.pos-display-toggle-card__state` with `.pos-display-toggle-card__state--show` (`#FF6B00`) and `.pos-display-toggle-card__state--hide` (`#6B7280`).
4. Preserve semantic green only on `Enabled` warehouse status badges (`bg-light-success text-success`) and success alerts (`.alert-success`).
