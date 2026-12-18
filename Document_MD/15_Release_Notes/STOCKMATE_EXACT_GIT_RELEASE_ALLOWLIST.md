# STOCKMATE — EXACT GIT RELEASE ALLOWLIST

**Project:** StockMate Laravel POS  
**Repository Remote:** `origin` (`git@github.com:asifkst5555/StockMate.git`)  
**Target Branch:** `main`  
**Date:** November 25, 2026  
**Auditor:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT AUDIT & PREPARATION ONLY (Zero Git writes, Zero staging)  
**Historical Invariant Verified:** `stock_movements.id = 3234` is **VERIFIED INTACT** (`product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`).  

---

## 1. Release Allowlist Overview

Every single file proposed for the upcoming release is enumerated below by exact path, reconciled directly against `git status` and `git ls-files`.

- **Total Modified Tracked Files in Release:** 172 files
- **Total Untracked Files in Release:** 57 files
- **Grand Total Unique Release Files:** **229 files**

---

## 2. Exact File-by-File Allowlist

### 1. Core Controllers, Middleware & HTTP Infrastructure (44 files)
```
app/Exceptions/Handler.php
app/Exceptions/WebhookOwnershipLostException.php
app/Exports/StockReportExport.php
app/Filters/CustomSearchFilter.php
app/Http/Controllers/API/AdjustmentAPIController.php
app/Http/Controllers/API/AuthController.php
app/Http/Controllers/API/CustomerAPIController.php
app/Http/Controllers/API/MainProductAPIController.php
app/Http/Controllers/API/ProductAPIController.php
app/Http/Controllers/API/PurchaseAPIController.php
app/Http/Controllers/API/PurchaseReturnAPIController.php
app/Http/Controllers/API/QuotationAPIController.php
app/Http/Controllers/API/ReportAPIController.php
app/Http/Controllers/API/SaleAPIController.php
app/Http/Controllers/API/SaleReturnAPIController.php
app/Http/Controllers/API/SalesPaymentAPIController.php
app/Http/Controllers/API/SecureFileController.php
app/Http/Controllers/API/SettingAPIController.php
app/Http/Controllers/API/SubscriptionAPIController.php
app/Http/Controllers/API/SupplierAPIController.php
app/Http/Controllers/API/TransferAPIController.php
app/Http/Controllers/API/UserAPIController.php
app/Http/Controllers/API/WarehouseAPIController.php
app/Http/Controllers/AppBaseController.php
app/Http/Controllers/BusinessInformationAPIController.php
app/Http/Controllers/PaymentWebhookController.php
app/Http/Controllers/PaypalPaymentController.php
app/Http/Controllers/PaystackPaymentController.php
app/Http/Controllers/RazorpayPaymentController.php
app/Http/Controllers/Sadmin/FeatureAPIController.php
app/Http/Controllers/Sadmin/FrontCMSAPIController.php
app/Http/Controllers/Sadmin/PartnerAPIController.php
app/Http/Controllers/Sadmin/PaymentOperationsAPIController.php
app/Http/Controllers/Sadmin/SadminSettingAPIController.php
app/Http/Controllers/Sadmin/StepAPIController.php
app/Http/Controllers/Sadmin/SubscriptionAPIController.php
app/Http/Controllers/Sadmin/TestimonialAPIController.php
app/Http/Controllers/Sadmin/WhyChooseUsAPIController.php
app/Http/Controllers/StoreAPIController.php
app/Http/Controllers/StripePaymentController.php
app/Http/Kernel.php
app/Http/Middleware/CheckPlanFeature.php
app/Http/Middleware/CheckSubscription.php
app/Http/Middleware/EnsureUserIsActive.php
```

### 2. Requests, Models, Repositories & Imports (61 files)
```
app/Http/Requests/CraeteAdjustmentRequest.php
app/Http/Requests/CreateExpenseRequest.php
app/Http/Requests/CreateHoldRequest.php
app/Http/Requests/CreateMainProductRequest.php
app/Http/Requests/CreateProductRequest.php
app/Http/Requests/CreatePurchaseRequest.php
app/Http/Requests/CreatePurchaseReturnRequest.php
app/Http/Requests/CreateQuotationRequest.php
app/Http/Requests/CreateSaleRequest.php
app/Http/Requests/CreateSaleReturnRequest.php
app/Http/Requests/CreateTransferRequest.php
app/Http/Requests/StoreCouponCodeRequest.php
app/Http/Requests/UpdateAdjustmentRequest.php
app/Http/Requests/UpdateCouponCodeRequest.php
app/Http/Requests/UpdateExpenseRequest.php
app/Http/Requests/UpdateHoldRequest.php
app/Http/Requests/UpdateMainProductRequest.php
app/Http/Requests/UpdateProductRequest.php
app/Http/Requests/UpdatePurchaseRequest.php
app/Http/Requests/UpdatePurchaseReturnRequest.php
app/Http/Requests/UpdateQuotationRequest.php
app/Http/Requests/UpdateSaleRequest.php
app/Http/Requests/UpdateSaleReturnRequest.php
app/Http/Requests/UpdateTransferRequest.php
app/Imports/ProductImport.php
app/Imports/SupplierImport.php
app/Models/Brand.php
app/Models/MainProduct.php
app/Models/ManageStock.php
app/Models/PaymentIntent.php
app/Models/PaymentLifecycleEvent.php
app/Models/PaymentReconciliation.php
app/Models/PaymentRecoveryAudit.php
app/Models/PaymentWebhookEvent.php
app/Models/Product.php
app/Models/ProductCategory.php
app/Models/PurchaseReturnItem.php
app/Models/SaleItem.php
app/Models/SaleReturn.php
app/Models/Transaction.php
app/Models/Transfer.php
app/Models/TransferItem.php
app/Models/Unit.php
app/Models/User.php
app/Repositories/AdjustmentRepository.php
app/Repositories/AdminRepository.php
app/Repositories/HoldRepository.php
app/Repositories/PermissionRepository.php
app/Repositories/ProductRepository.php
app/Repositories/PurchaseRepository.php
app/Repositories/PurchaseReturnRepository.php
app/Repositories/QuotationRepository.php
app/Repositories/SadminSettingRepository.php
app/Repositories/SaleRepository.php
app/Repositories/SaleReturnRepository.php
app/Repositories/SalesPaymentRepository.php
app/Repositories/SettingRepository.php
app/Repositories/SubscriptionRepository.php
app/Repositories/TransferRepository.php
app/Repositories/UnitRepository.php
app/Repositories/WarehouseRepository.php
```

### 3. Architectural Services, Console Commands, Contracts, Rules & Config (18 files)
```
app/Console/Commands/BackfillProductBarcodesCommand.php
app/Console/Commands/PaymentDeadLettersCommand.php
app/Console/Commands/PaymentReconciliationCommand.php
app/Console/Commands/PaymentReviewQueueCommand.php
app/Contracts/PaymentAlertNotifier.php
app/Rules/TenantExists.php
app/Services/BarcodeService.php
app/Services/CurrencyMinorUnit.php
app/Services/LogPaymentAlertNotifier.php
app/Services/PaymentIntentService.php
app/Services/PaymentLifecycleService.php
app/Services/PaymentMonitoringService.php
app/Services/PlanFeatureService.php
app/Services/ProtectedExportService.php
app/Services/SaleIdempotencyService.php
app/Services/StockMovementService.php
app/helpers.php
config/payment.php
```

### 4. Database Migrations & Seeders (7 files)
```
database/migrations/2026_11_24_140000_add_unique_payment_idempotency_indexes.php
database/migrations/2026_11_24_140100_create_payment_intents_table.php
database/migrations/2026_11_24_140200_create_payment_webhook_events_table.php
database/migrations/2026_11_24_143000_create_payment_lifecycle_events_table.php
database/migrations/2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php
database/migrations/2026_11_24_160000_create_payment_reconciliations_and_audit_tables.php
database/seeders/DefaultSettingSeeder.php
```

### 5. Routing Infrastructure (2 files)
```
routes/api.php
routes/sadmin.php
```

### 6. Pre-Compiled Production Assets (2 files)
```
public/js/app.js
public/mix-manifest.json
```

### 7. Frontend POS React Components, Actions & Styles (69 files)
```
resources/pos/src/assets/scss/custom/pages/_barcode.scss
resources/pos/src/components/adjustments/AdjustmentForm.js
resources/pos/src/components/adjustments/DeleteSaleAdjustMents.js
resources/pos/src/components/adjustments/EditAdjustMent.js
resources/pos/src/components/header/ActiveStoreIndicator.css
resources/pos/src/components/printBarcode/PrintButton.js
resources/pos/src/components/printBarcode/PrintTable.js
resources/pos/src/components/product/ProductForm.js
resources/pos/src/components/purchase/PurchaseForm.js
resources/pos/src/components/purchaseReturn/CreatePurchaseReturn.js
resources/pos/src/components/purchaseReturn/DeletePurchaseReturn.js
resources/pos/src/components/purchaseReturn/EditPurchaseReturn.js
resources/pos/src/components/purchaseReturn/EditPurchaseReturnForm.js
resources/pos/src/components/purchaseReturn/PurchaseReturnForm.js
resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js
resources/pos/src/components/report/supplier-report/supplier-tab/PurchaseReturnTabs.js
resources/pos/src/components/report/supplier-report/supplier-tab/PurchaseTabs.js
resources/pos/src/components/saleReturn/DeleteSaleReturn.js
resources/pos/src/components/saleReturn/SaleReturnForm.js
resources/pos/src/components/supplier/SupplierForm.js
resources/pos/src/components/transfers/DeleteTransfer.js
resources/pos/src/components/transfers/EditTransfer.js
resources/pos/src/components/transfers/TransferForm.js
resources/pos/src/components/units/UnitsForm.js
resources/pos/src/frontend/components/PosMainPage.js
resources/pos/src/frontend/components/cart-product/PaymentButton.js
resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js
resources/pos/src/frontend/components/product/ProductSearchbar.js
resources/pos/src/shared/action-buttons/DeleteModel.js
resources/pos/src/shared/calculation/calculation.js
resources/pos/src/shared/components/adjustments/AdjustmentTableBody.js
resources/pos/src/shared/components/product-cart/search/ProductSearch.js
resources/pos/src/shared/components/purchase/PurchaseTable.js
resources/pos/src/shared/components/sales/ProductTableBody.js
resources/pos/src/shared/components/transfers/ProductModal.js
resources/pos/src/shared/downloadProtectedFile.js
resources/pos/src/shared/option-lists/barcode.json
resources/pos/src/shared/requestParam.js
resources/pos/src/shared/sharedMethod.js
resources/pos/src/store/action/adjustMentAction.js
resources/pos/src/store/action/bestCustomerReport.js
resources/pos/src/store/action/customerReportAction.js
resources/pos/src/store/action/downloadSaleReturnPdfAction.js
resources/pos/src/store/action/expenseExcelAction.js
resources/pos/src/store/action/plansAction.js
resources/pos/src/store/action/pos/HoldListAction.js
resources/pos/src/store/action/pos/posCashPaymentAction.js
resources/pos/src/store/action/productExcelAction.js
resources/pos/src/store/action/purchasePdfAction.js
resources/pos/src/store/action/purchaseReturnAction.js
resources/pos/src/store/action/purchaseReturnExcelAction.js
resources/pos/src/store/action/purchaseReturnPdfAction.js
resources/pos/src/store/action/quotationPdfAction.js
resources/pos/src/store/action/salePdfAction.js
resources/pos/src/store/action/salesExcelAction.js
resources/pos/src/store/action/salesReturnAction.js
resources/pos/src/store/action/salesReturnExcelAction.js
resources/pos/src/store/action/stockDetailsPurchaseExcel.js
resources/pos/src/store/action/stockDetailsPurchaseReturnExcel.js
resources/pos/src/store/action/stockDetailsSaleExcel.js
resources/pos/src/store/action/stockDetailsSaleReturnExcel.js
resources/pos/src/store/action/suppliersReportAction.js
resources/pos/src/store/action/topSellingExcelAction.js
resources/pos/src/store/action/totalPurchaseReportExcel.js
resources/pos/src/store/action/totalSaleReportExcel.js
resources/pos/src/store/action/totalStockReportExcel.js
resources/pos/src/store/action/transfersAction.js
resources/pos/src/store/reducers/adjustMentReducer.js
resources/pos/src/store/reducers/transfersReducer.js
```

### 8. Automated PHPUnit Regression Tests (19 files)
```
tests/Feature/BarcodeWorkflowTest.php
tests/Feature/CrossTenantChildIdorTest.php
tests/Feature/CustomSearchFilterIsolationTest.php
tests/Feature/P0SecurityRemediationTest.php
tests/Feature/PaymentGatewayHardeningTest.php
tests/Feature/PaymentRemediationA34Test.php
tests/Feature/PaymentRemediationA36Test.php
tests/Feature/PaymentRemediationA38Test.php
tests/Feature/PhaseC1Batch1SecurityTest.php
tests/Feature/PhaseC1Batch2SecurityTest.php
tests/Feature/PhaseC1Batch3PricingTest.php
tests/Feature/PhaseC1Batch4CheckoutTest.php
tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php
tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php
tests/Feature/PhaseC2Batch4BackendIntegrityTest.php
tests/Feature/PhaseC2Batch5ABackendTest.php
tests/Feature/PhaseC2EmergencyBatch1Test.php
tests/Feature/SecurityAndPosAuditTest.php
tests/Feature/SubscriptionAndPaymentSecurityTest.php
```

### 9. Automated Frontend Jest Test Suites (7 files)
```
resources/pos/src/__tests__/phaseBBarcodeUi.test.js
resources/pos/src/__tests__/phaseC1Batch2Exports.test.js
resources/pos/src/__tests__/phaseC1Batch4Checkout.test.js
resources/pos/src/__tests__/phaseC2Batch3B1Core.test.js
resources/pos/src/__tests__/phaseC2Batch3B2FormsTables.test.js
resources/pos/src/__tests__/phaseC2Batch4BFrontend.test.js
resources/pos/src/__tests__/phaseC2Batch5BFrontend.test.js
```

---

## 3. Explicitly Excluded Files (Never Staged or Committed)

- **Local Test Cache (1 file):** `.phpunit.result.cache`
- **Protected Environment Files:** `.env`, `.env.*` (Ignored by `.gitignore`)
- **Local Database Dumps & Backups:** `storage/backups/*`, `*.sql`, `*.sql.gz` (Ignored by `.gitignore`)
- **Local Runtime Uploads (11 files):** `public/uploads/brand_image/*`, `public/uploads/settings/*`, `public/uploads/user_image/*`
- **Local Feature Documentation (4 files):** `stockMate_feature_doc/*`
- **Ad-hoc Standalone Script (1 file):** `tests/concurrency_batch4a_test.php`
- **Forensic Audit Reports (58 files):** All markdown files matching `STOCKMATE_*.md` (retained locally in workspace)

---
*Allowlist reconciled and verified against Git working tree. Exactly 229 unique paths.*
