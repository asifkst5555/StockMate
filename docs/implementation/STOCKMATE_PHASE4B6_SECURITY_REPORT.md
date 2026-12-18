# StockMate Phase 4B-6 — Security Audit Report

**Date:** 2026-12-02  
**Status:** Verified on MySQL (`digital_inventory_pos_test`)  
**Verdict:** **PASS — No Phase 4B security gaps found**

---

## 1. Tenant & Store Isolation
- **Controllers & Services:**
  - `ImportJobAPIController` (`index`, `store`, `preview`, `process`, `show`, `errors`, `failedCsv`, `reconcile`, `rollback`) and `CustomReportAPIController` (`preview`, `export`, `exportStatus`, `listExports`, `downloadExport`, `listTemplates`, `createTemplate`, `updateTemplate`, `duplicateTemplate`, `deleteTemplate`, `listSchedules`, `createSchedule`, `deleteSchedule`) all scope queries to `tenant_id` and `store_id`.
  - Every service (`ImportOrchestratorService`, `ImportReconciliationService`, `ImportLineageService`, `CustomReportQueryService`, `CustomExportService`, `ReportTemplateService`, `ReportScheduleService`) calls `ReportAuthorizationService::assertUserBelongsToStore($actor, $storeId)`.
- **Verified Cross-Tenant Tests:**
  - `Phase4B1FoundationTest`: Tenant isolation, store ownership, and template visibility (`private` vs `store_shared`).
  - `Phase4B2ImportersTest`: Cross-tenant isolation and idempotency conflict enforcement.
  - `Phase4B5ApiIntegrationTest`: `GET /api/custom-reports/exports?store_id={foreignStoreId}` returns `403`.

## 2. RBAC & Cost/Profit Field Protection
- **Route Middleware (`routes/api.php`):** Protected by `auth:sanctum`, `verified`, `active_user`, `check_subscription`, `permission:manage_reports|manage_dashboard|manage_pos_screen`, and `plan_feature:reports`.
- **Module-Level Import RBAC (`ImportOrchestratorService::assertUserCanImportModule`):** Verifies module-specific permissions (`manage_products`, `manage_sale`, `manage_purchase`, etc.) so users with only `manage_pos_screen` cannot execute unauthorized imports.
- **Cost & Profit RBAC (`ReportModuleRegistry`, `CustomReportQueryService`, `ReportAuthorizationService`):**
  - `ReportModuleRegistry::getModulesForUser` strips `sensitive_cost` fields and restricted calculated metrics (`actual_cost`, `estimated_cost`, `gross_profit`, `profit_margin`) for users lacking `manage_reports` / Admin / Super Admin privileges.
  - `CustomReportQueryService::validatePermissionsForRequest` rejects tampered requests attempting to select, filter, group, or aggregate unauthorized fields.
  - Frontend (`CustomExportPage.js`, `CustomReportBuilderPage.js`) renders only fields and metrics returned by `GET /api/custom-reports/modules` (verified by Jest `phase4B5ImportExportUi.test.js`).

## 3. Secure Downloads & Expiry Revalidation
- **Private Storage & Authorized Streaming (`CustomExportService::downloadExport`):**
  - Revalidates store membership, ownership/permission (`canDownloadExport`), and cost RBAC at download time.
  - Enforces expiry (`expires_at->isPast()` returns HTTP `410`).
  - Frontend uses `downloadAuthorizedBlob` via `apiBaseURL` (`responseType: "blob"`) so bearer auth headers are sent and unauthorized downloads are rejected server-side.
