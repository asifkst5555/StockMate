# Known Limitations & Deferred Decisions

1. **Legacy Inline React Delete Unit Tests (`salesStickyAction.test.js` & legacy `Delete*` wrappers):**
   - `DeleteSaleReturn`, `DeletePurchaseReturn`, `DeleteSaleAdjustMents`, and `DeleteTransfer` components remain preserved for backward-compatibility with existing isolated Jest component tests (`phaseC2Batch3B1Core.test.js`, `phaseC2Batch4BFrontend.test.js`), while all list pages (`Sales.js`, `Purchases.js`, `SaleReturn.js`, `PurchaseReturn.js`, `Adjustments.js`, `Transfers.js`, `Expenses.js`, `Quotations.js`, `Product.js`, `Customers.js`, `Suppliers.js`) invoke `LifecycleActionModal`.
   - `salesStickyAction.test.js` has a pre-existing failure when rendering `DeleteSale` without `<InteractionProvider>`, unrelated to our changes.
2. **Pre-Existing SQLite vs. MySQL Test Compatibility:**
   - Existing MySQL-native test suites (`ProfitCalculationRegressionTest`, `FifoLifecycleAndCacheIntegrityTest`, `Phase33SupplierLedgerTest`) require a MySQL database listed in `tests/TestDatabaseGuard.php` (`digital_inventory_pos_test`) rather than SQLite `:memory:`.
3. **Production `.env` & Environment Secrets:**
   - Local development and CI validation ran without inspecting or modifying production `.env`, secrets, or production tenant records.
4. **Closed POS Register Shift Accounting:**
   - Closed `pos_register` rows (`total_sale`, `total_return`, `total_amount`) remain strictly immutable snapshots by design. Post-close sale reversals create compensating stock, FIFO, and `sales_payments` ledger entries and log `closed_register_impact = true` in `lifecycle_audit_logs` rather than mutating closed register snapshots.
5. **Reversal of Purchases With Consumed Stock:**
   - Automatically blocked with `422` when any portion of an incoming `InventoryCostLayer` has been sold or transferred (`quantity_remaining < quantity_initial`); operators must issue a Purchase Return or controlled stock adjustment instead.
6. **Super Admin Global Offboarding:**
   - Automated tenant purge (`forceDelete`) is blocked whenever historical business data exists. Formal GDPR/tenant data purge after statutory retention archival remains a controlled manual DBA/offboarding workflow.
