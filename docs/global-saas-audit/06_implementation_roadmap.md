# Document 6 — Implementation Roadmap

> [!NOTE]
> Effort is expressed as **Relative Complexity (S / M / L / XL)** rather than arbitrary hour estimates, pending team sizing and staging verification. All phases assume clean separation of the existing uncommitted working tree before applying new changes.

---

## P0 — Critical Security, Tenant Isolation & Financial Data Integrity

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P0-1** | **Eliminate `tenant_id` Mass-Assignment & `VariationType` IDOR** | Prevents cross-tenant data injection/corruption | Remove `tenant_id` from `$fillable`; force server `tenant_id` in `Multitenantable::saving`; replace `$request->all()` on 8+ controllers; scope `VariationRepository::update()` by `variation_id` | None | None | Low (verify Super Admin seeders/jobs explicitly pass/bypass) | PHPUnit cross-tenant injection & IDOR regression suite | **M** |
| **P0-2** | **Remove `routes/upgrade.php` & Fix `CouponCodeAPIController` / `UniversalReportService` IDOR** | Closes unauthenticated migration trigger, column tampering, and store PII leakage | Delete `upgrade.php`; use `$couponCode->update($request->validated())`; call `resolveStoreMetaForReport()` in `UniversalReportService` + fix Super Admin query | None | None | Low | Feature tests for 404/403/422 & Super Admin export parity | **S** |
| **P0-3** | **Harden Settings File Inputs, `.env` Injection & Auth Token Lifecycle** | Prevents local image read, `.env` injection, and stale token abuse | Enforce `UploadedFile` in Settings; mask `mail_password`; reject `\r\n\0` in `DotenvEditor`; revoke tokens on password reset/change & role downgrade; tighten auth rate limits | None | Consider `SESSION_DRIVER=database` (`sessions` table migration if absent) | Low–Med | Auth revocation, throttle `429`, and `.env` sanitization tests | **M** |
| **P0-4** | **Enforce Financial Immutability & Payment Idempotency** | Prevents post-void/reversal stock/ledger tampering & double-payments | Block `update` on `reversed`/`voided` returns, adjustments, transfers, expenses; preserve reversed `SalesPayment` audit rows on sale edit; add `Idempotency-Key` + closed-shift guard to `SalesPaymentRepository::storeSalePayment` | Pending Cash Drawer migrations | None | Medium (audit existing edit workflows) | Financial lifecycle & concurrency PHPUnit tests | **M** |
| **P0-5** | **Fix `Handler::render()` HTTP Status Mapping & Unescaped `LIKE`** | Restores accurate 500/410/503 monitoring and prevents SQL error leakage | Preserve `HttpExceptionInterface` status codes; sanitize unexpected 500 messages in production; escape `%`/`_` in search filters | None | None | Low (audit frontend error toast expectations) | Exception handler unit/feature tests | **S** |

---

## P1 — Subscription, Billing & Entitlement Correctness

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P1-1** | **Resolve Grace Period vs. `PlanFeatureService` Conflict** | Prevents paying customers from losing paid permissions during grace period | Update `PlanFeatureService::resolveActiveSubscription()` and `UserAPIController::config()` to use `SubscriptionLifecycleService::resolveGoverningSubscription()`; set `grace_period_ends_at` in `SubscriptionRepository::createSubscription()` | None | None | Medium (directly affects access gating) | Grace-period E2E PHPUnit + Jest config tests | **M** |
| **P1-2** | **Synchronize `PlanRepository` with `plan_entitlements` & Fix Portal Serialization** | Ensures plan edits take immediate effect and customer portal shows accurate features | Sync `plan_entitlements` in `PlanRepository::storePlan`/`updatePlan`; fix `CustomerSubscriptionPortalController::formatPlan()` keys (`pos_management`, `reports`, etc.); filter `getPlans()` by `is_active`/`is_public`; honor `custom_duration_days` | None | Data backfill check for existing plans | Low | Plan update + entitlement resolver integration tests | **M** |
| **P1-3** | **Close Route `plan_feature` Gaps & Webhook Dispute Fencing** | Enforces commercial boundaries consistently across backend & payment disputes | Fix `GET /api/units` route override; add `plan_feature` checks to catalog/coupon/expense/import/backup routes after registering modules; add `assertWebhookOwnership()` to Paystack/Razorpay/PayPal dispute handlers; verify `$plan->is_active` in gateway checkout | P1-2 & P2-1 | Module registration seeding | Medium (ensure existing plans include newly gated base modules) | Route middleware matrix & webhook fencing tests | **M** |
| **P1-4** | **Enable & Verify `enforce_lifecycle_access` & `enforce_quotas` Rollout** | Activates designed SaaS read-only & resource-quota guardrails | Staging verification of `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS=true` and `SUBSCRIPTION_ENFORCE_QUOTAS=true`; add `PaymentIntent` TTL expiry cleanup job | P1-1, P1-2 | None | High if enabled before P1-1 | Full regression + staging smoke tests | **M** |
| **P1-5** | **Fix `PaymentSettings.jsx` & Build Payment Operations Recovery UI** | Enables self-sufficient Super Admin payment config & webhook recovery | Fix JS semicolon typo; support `*_configured` secret preservation + webhook secret inputs; add Sadmin UI for `sadmin/payment-operations/*` | None | None | Low | Jest UI tests + API integration tests | **M** |

---

## P2 — Super Admin Control Center, Global Module Catalog & RBAC

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P2-1** | **Unify Global Module Catalog as Single Source of Truth** | Enables global/plan/tenant/store control over all 15+ modules | Seed missing modules (`expenses`, `recurring_expenses`, `cash_drawer`, `import_wizard`, `lifecycle_governance`, `store_backups`); enforce `parent_id` active cascade; derive `FEATURE_PERMISSION_MAP` dynamically from `saas_features.permission_keys`; build UI for `sadmin/plans/{plan}/entitlements` & module-level overrides | P1-2 | Seeder/idempotent migration | Medium | Registry dependency & resolver unit/feature tests | **L** |
| **P2-2** | **Upgrade Super Admin Dashboard & Platform Health Center** | Gives operators accurate MRR, tenant, subscription, and job visibility | Fix `active_users` (`status=1`), lifecycle-accurate subscription counts, currency-aware/refund-adjusted revenue, tenant/store totals, module adoption, and `failed_jobs`/webhook backlog widgets | P1-1 | None | Low | Dashboard aggregation & multi-currency tests | **M** |
| **P2-3** | **RBAC Polish & Durable Permission Cache Strategy** | Eliminates `PermissionDoesNotExist` errors and completes permission governance | Catch `PermissionDoesNotExist` -> `false` in `User::hasPermissionTo()`; move `forgetCachedPermissions()` to `DB::afterCommit()`; add lifecycle + cash-drawer perms to `PermissionRepository`; protect last active Super Admin; enforce `active_role` on all `role:*` routes; add optional Support Admin tier | None | None | Low–Med | `SettingsAdminRbacTest`, multi-store RBAC & cache tests | **M** |
| **P2-4** | **Store-Level Module Activation & Industry Onboarding Profiles** | Allows multi-industry & per-branch feature tailoring | Add `industry_key` to `stores`/`tenants`; support store-level module toggles via `store_module_settings` or `tenant_entitlement_overrides` UI; bundle industry defaults (`StoreFormFieldSetting` + `PosDisplayOrder`) | P2-1 | Schema migration (`stores.industry_key`) | Medium | Onboarding & multi-store toggle tests | **L** |

---

## P3 — Scalability, Performance, Reliability & Observability

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P3-1** | **CI/CD Pipeline Modernization & MySQL Parity Testing** | Catches SQLite/MySQL drift and frontend regressions before merge | Expand `.github/workflows/ci.yml` to run full PHPUnit suite, a MySQL 8/MariaDB service job (incl. concurrency & `CustomReportQueryService` `DATE_FORMAT`), all 104 Jest suites, and `npm run production`; add `"test"` script to `package.json` | None | None | Low | CI green build verification | **M** |
| **P3-2** | **Performance Indexes, N+1 Elimination & Per-Warehouse FIFO Valuation** | Prevents slowdowns at high SKU/ledger volume and ensures accurate branch valuation | Add `(reference_type, reference_id)` and `(tenant_id, created_at)` indexes on `stock_movements`; compute `WarehouseInventoryValuationService` from `inventory_cost_layers` per `warehouse_id`; fix N+1 in `getSupplierReport`/`getCustomerReport` & year filter in `getBestCustomersReport` | None | Index migration on `stock_movements` | Low–Med | Query count & valuation reconciliation tests | **M** |
| **P3-3** | **Observability, `/api/health` Endpoint & Horizontal Scaling Readiness** | Enables proactive outage detection and multi-instance scaling | Add `/api/health` (DB + queue + storage + quiescence); add HTTP correlation-ID middleware + structured logging; evaluate Redis for cache/sessions/queues when moving beyond single-node Hostinger | None | None | Low | Health endpoint & correlation log tests | **M** |
| **P3-4** | **Warehouse/Store Context Unification & Public Barcode Isolation** | Eliminates stale session store mismatch and cross-tenant barcode overwrites | Replace `Session('active_store')` priority in `StoreBackupController` with authoritative user active store; prefix `sales/barcode` paths with `tenant_id` (with fallback migration path for legacy files) | None | Optional asset backfill | Low | Store switch + backup/sale barcode tests | **S** |

---

## P4 — UI/UX, Accessibility & Internationalization

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P4-1** | **Extract Tenant-Specific Hardcoding (`HishnaPiecesUnitService`)** | Removes customer-specific IDs (`1062`/`1063`) from core SaaS code | Replace hardcoded store/tenant IDs with a configurable store setting (`force_canonical_piece_unit` in `settings`), preserving existing behavior for those stores via data migration | None | Setting backfill for stores 1062/1063 | Low | `HishnaPiecesUnitService` unit/feature tests | **S** |
| **P4-2** | **Globalize Currency, Phone, Locale & RTL CSS** | Makes platform truly multi-country without Bangladesh defaults | Remove 46 hardcoded `৳` fallbacks (use store currency code/symbol or neutral fallback); replace forced `"bd"` phone default in `phoneUtils.js` with tenant country; pass real active locale to `<IntlProvider>` + `Intl.NumberFormat`; convert `stockmate-theme.css` directional properties to CSS logical properties; fix `App.js` dynamic RTL CSS switching | None | None | Low–Med | Jest locale/RTL & Arabic PDF visual QA | **L** |
| **P4-3** | **Design System Consistency & WCAG 2.2 AA Polish** | Eliminates styling/timezone inconsistencies across forms and reports | Replace native `<select>` (9 files) with `ThemedSelect` and `<input type="date">` (4 files) with `StockMateDatePicker`; fix `StockMateDatePicker` `ariaLabel` forwarding; add skip-to-content link in `MasterLayout.js` | None | None | Low | Jest component & keyboard accessibility tests | **M** |

---

## P5 — Advanced Multi-Industry & Global SaaS Capabilities

| ID | Initiative | Business Value | Technical Impact | Dependencies | Migration Req. | Risk | Testing Strategy | Complexity |
|---|---|---|---|---|---|---|---|---|
| **P5-1** | **Extensible Custom Attributes & Industry Domain Packs** | Unlocks Pharmacy (lot/batch/expiry), Electronics (IMEI/serial/warranty), Restaurant (tables/KOT/modifiers), Fashion (size/color matrix) | Add `product_batches` (batch/lot expiry FIFO), optional `serial_numbers`, and JSON custom field definitions extending `DynamicFormFieldRegistry` beyond hardcoded columns | P2-1, P2-4 | Additive schema migrations | Medium–High | Industry pack & batch-FIFO feature tests | **XL** |
| **P5-2** | **Formal SaaS Billing Invoices, Tax/VAT Engine & Recurring Auto-Billing** | Automates B2B SaaS invoicing, regional VAT/GST compliance, and renewals | Add SaaS invoice numbering/PDFs, tax rules per country, Stripe/PayPal subscription/mandate renewals, and customer self-service cancellation/proration | P1-4, P1-5 | Billing invoice tables | High | Webhook lifecycle & tax calculation tests | **XL** |
| **P5-3** | **User-Level Scoped Overrides, MFA & Platform Support Admin Tier** | Meets enterprise security governance & delegated support requirements | Implement `user_permission_overrides` (deny/temp grant with expiry), TOTP MFA (`2FA`), and read-only/scoped `support_admin` Sadmin role | P2-3 | Additive auth/RBAC tables | Medium | Security, MFA, and override precedence tests | **L** |
