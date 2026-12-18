# STOCKMATE POS REDESIGN — PHASE D2.5 TOPBAR LAYOUT REPORT

## Horizontal Space Distribution & Selector Alignment

Updated `resources/pos/src/frontend/components/pos-redesign.css`:

- **Left Group (`.pos-topbar__selectors`):** `flex: 0 1 auto; min-width: 0;` containing `.pos-topbar__left-group.grp-select` (`gap: 0.5rem`):
  - `StoreSwitcher`: `flex: 0 0 168px; min-width: 145px;`
  - `CustomerDropDown` & `WarehouseDropDown` `.select-box`: `flex: 0 1 190px; min-width: 150px;`
  - Takes only the width required by its controls without wasting horizontal space.
- **Center Search (`.pos-topbar__search`):** `flex: 1 1 280px; max-width: 520px; min-width: 220px;`, starting immediately after the left group and expanding smoothly into available space without pushing right-side actions off-screen.
- **Right Actions (`.pos-topbar__actions`):** `flex: 0 0 auto; margin-left: auto;` preserving Cart indicator, all POS actions, and the prominent red Close POS button.
