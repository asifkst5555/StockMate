# StockMate Phase 4B-6 — Final System Audit

**Date:** 2026-12-02  
**Scope:** Complete StockMate Import/Export, Historical Migration, Custom Report Builder, Scheduled Reporting, and Frontend UI (Phases 4B-1 through 4B-5).  
**Final Verdict:** **READY FOR USER QA**

---

## 1. Import Modules & Modes
- **Registry:** `App\Services\Importing\ImportModuleRegistry`
- **Supported Import Modes:** `operational`, `opening_balance`, `historical_migration` (enforced in `ImportJobAPIController::store` and `ImportOrchestratorService`).
- **Module Handlers (`App\Services\Importing\Handlers\`):**
  - `ProductAndVariationImportHandler`: Supports `product_cost`, `product_price`, `showroom_price`, and `wholesale_price`, plus independent variation/SKU pricing, header mapping, blank-row skipping, dry-run preview, and duplicate strategies (`skip`, `update_existing`, `upsert`, `reject`). Backward compatibility with `ProductImportQueueService` (`ProductImportQueuePhase1Test`–`Phase3Test`) is preserved.
  - `MasterDataImportHandler`: Categories, brands, units, customers, suppliers, warehouses.
  - `OpeningBalanceImportHandler`: Opening stock, customer opening dues, supplier opening payables (uses stock & ledger services without silently overwriting balances).
  - `HistoricalSalesImportHandler`, `HistoricalPurchasesAndReturnsImportHandler`, `HistoricalFinanceImportHandler`: Preserves original dates, invoice numbers, quantities, prices, `price_type`, `product_price`, `product_cost`, discounts, taxes, and payment statuses; never mutates live stock for closed historical sales/purchases.

## 2. Lineage, Reconciliation & Controlled Rollback
- **Lineage (`ImportLineageService`):** Records created/updated entity lineage with before/after snapshots and hashes.
- **Reconciliation (`ImportReconciliationService`):** Computes store-scoped reconciliation summaries per import job (`GET /api/import-jobs/{id}/reconcile`).
- **Rollback (`ImportLineageService::rollbackImportJob`):** Uses dependency checks and compensating reversals (`POST /api/import-jobs/{id}/rollback`), never silently deleting financial, stock, payment, return, or ledger records.

## 3. Custom Exports, Report Builder & Historical Profit Accuracy
- **Registry (`ReportModuleRegistry`):** Exposes store-scoped modules, allowed operators (`=`, `!=`, `>`, `>=`, `<`, `<=`, `between`, `in`, `contains`, `is_null`), and aggregations (`sum`, `count`, `avg`, `min`, `max`).
- **Query Engine (`CustomReportQueryService`):** Supports AND/OR filter trees, `group_by`, `date_grouping` (`day`, `week`, `month`, `year`), and calculated metrics (`revenue`, `actual_cost`, `estimated_cost`, `gross_profit`, `profit_margin`) distinguishing sale-time cost from current product fallback.
- **Exports (`CustomExportService`):** Generates protected XLSX, CSV, and PDF exports (`POST /api/custom-reports/export`), supports queued execution, idempotency keys, and 410 expiry enforcement on download (`GET /api/custom-reports/exports/{id}/download`).
- **Templates & Schedules (`ReportTemplateService`, `ReportScheduleService`):** Private (`private`) and store-shared (`store_shared`) templates with save/edit/duplicate/delete; daily/weekly/monthly schedules with `DB::transaction` + `lockForUpdate` and `computeRunWindow` duplicate-run prevention.
- **Console Scheduling (`app/Console/Kernel.php`):** `reports:process-scheduled` (`ProcessScheduledReportsCommand`) and `exports:purge-expired` (`PurgeExpiredExportsCommand`) registered via `scheduleInProcess` and verified returning exit code `0`.

## 4. Frontend UI & Routing
- **Pages (`resources/pos/src/components/importExport/`):**
  - `ImportWizardPage.js` (`/user/import-wizard`)
  - `CustomExportPage.js` (`/user/report/custom-export`)
  - `CustomReportBuilderPage.js` (`/user/report/custom-builder`)
- **Navigation (`routes.js`, `asideConfig.js`):** All three routes and sidebar entries are registered under `Permissions.MANAGE_REPORTS`.
- **API Integration (`importExportApi.js`):** Uses `resolveActiveStoreId`, `extractApiError`, and `downloadAuthorizedBlob` (authenticated Axios blob download instead of unauthenticated direct links).

## 5. Performance & Large-File Safety
- **Upload Limits:** `ImportJobAPIController::store` validates `mimes:csv,txt,xlsx,xls|max:10240` (10 MB cap).
- **Chunked Import Execution:** `ImportOrchestratorService::processImportJob` processes rows in 100-row DB transactions (`$chunkSize = 100`) with resumable `current_chunk` tracking.
- **Query & Filter Caps (`CustomReportQueryService`):**
  - `MAX_PREVIEW_ROWS = 100`
  - `MAX_EXPORT_ROWS = 50000`
  - `MAX_FILTER_CONDITIONS = 20`
  - `MAX_FILTER_DEPTH = 2`
