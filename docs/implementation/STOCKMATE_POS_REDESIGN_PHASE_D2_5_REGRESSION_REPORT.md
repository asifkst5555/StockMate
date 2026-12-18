# STOCKMATE POS REDESIGN — PHASE D2.5 REGRESSION REPORT

- **Preserved Features:** Store switching (`changeStore`), cart-switch confirmation modal, `CustomerDropDown` (+ Add Customer), `WarehouseDropDown`, `ProductSearchbar` (`.search-bar` & barcode scan), `CartItemMainCalculation`, `PaymentButton`, `CashPaymentModel`, `HoldListModal`, `RecentSaleModal`, `RegisterDetailsModel`, `PosRegisterOpenAlertModel`, and `pos_grid_columns` (`2–6`).
- **No Backend or Production Changes:** Zero PHP files, migrations, or production database records modified.
- **No Credentials Stored:** Zero credentials saved in source, config, logs, or reports.
- **Remaining Work:** Live visual verification at `1440px`/`1600px`/`1920px`, followed by **Phase D3** (tablet & mobile responsive drawers) and **Phase D4** (all `pos_show_*` display toggles + `?pos_enabled=1` warehouse filtering).
