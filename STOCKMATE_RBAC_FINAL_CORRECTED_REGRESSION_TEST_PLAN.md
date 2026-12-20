# STOCKMATE — FINAL CORRECTED RBAC REGRESSION & SECURITY TEST PLAN

**Project:** StockMate SaaS POS & Inventory (`/Users/macminim4/Projects/StockMate_Final`)  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Approved Test Databases ONLY:** SQLite `:memory:` or disposable MySQL `digital_inventory_pos_testing`.  
**STRICT SAFETY RULE:** NEVER run PHPUnit against `digital_inventory_pos` or any production database.

---

## 1. Test Environment & Safety Guardrails

1. Verify `phpunit.xml` / runtime `.env.testing` uses `:memory:` SQLite or `digital_inventory_pos_testing` before executing any backend suite.
2. Add an environment guard test assertion inside base RBAC test helper verifying `DB::connection()->getDatabaseName() !== 'digital_inventory_pos'`.
3. Every negative security test must assert both HTTP status (`401`/`403`/`422`) **and zero database state mutation** (`assertDatabaseMissing` / unchanged pivot counts).

---

## 2. Backend PHPUnit Regression & Security Test Matrix

### Suite A: Permission Payload Integrity, Creator Ceiling & Templates (`tests/Feature/RbacTemplateAndPayloadSecurityTest.php`)
| Test ID | Scenario (Mandated §7) | Execution Steps | Required Assertions |
|---|---|---|---|
| **T-PAY-01** | Reject nested permission array flattening | `POST /api/roles` & `PUT /api/roles/{id}` sending legacy `[{"id":92,"child_permission":[31]}]`. | HTTP `422` validation failure; role not created/modified; `role_has_permissions` contains zero `manage_*` escalation. |
| **T-PAY-02** | Flat granular selection never selects `manage_*` | `POST /api/roles` with `[31, 60]` (`view_products`, `create_sale`). | HTTP `201`; `role_has_permissions` contains **exact** `[31, 60]`; `$role->hasPermissionTo('manage_products') === false`. |
| **T-PAY-03** | Creator permission ceiling enforcement | Delegated Store Admin holding only `[31, 60, 62]` creates/updates a role requesting `92 (manage_products)` or `106 (manage_reports)`. | HTTP `403`; role not persisted; `rbac_audit_logs` records no escalated assignment. |
| **T-PAY-04** | Store Admin cannot become `superadmin` or account-owner `admin` | Store Admin sends `POST /api/roles` named `superadmin`, `ADMIN`, or sends `POST /api/users` with `role_id` of `Role::SUPER_ADMIN` or `Role::ADMIN`. | HTTP `403` / `422`; rejected cleanly; `model_has_roles` unchanged. |
| **T-PAY-05** | Reject nonexistent / forged permission IDs | `POST /api/roles` with `[88, 110, 99999]`. | HTTP `422`; rejected against live `permissions` catalog. |
| **T-TPL-01** | Exact permission persistence for `Store Admin` template | Hydrate `store_admin` template via `GET /api/role-templates`, confirm sensitive prompt, save via `POST /api/roles`. | Exact `103` (pre-extension) / `111` (post-extension) IDs persisted; `email_templates`, `sms_templates`, `sms_apis` excluded by default; `template_key = 'store_admin'`, `is_customized = false`. |
| **T-TPL-02** | Exact permission persistence for `Manager` template | Save `manager` template via `POST /api/roles`. | Exact `48` (pre-extension) / `50` (post-extension) IDs persisted (`view_expenses` + `create_expenses` only; `edit_expenses` excluded); **0 `manage_*` IDs**; **0 `delete_*` IDs**; `template_key = 'manager'`. |
| **T-TPL-03** | Exact permission persistence for `POS Operator` template | Save `pos_operator` template via `POST /api/roles`. | Exact `[19, 23, 31, 37, 39, 55, 60, 62]` (`8` IDs) persisted; **0 `manage_*` IDs**; `template_key = 'pos_operator'`. |

### Suite B: Least-Privilege Negative Security Matrix (`tests/Feature/RbacLeastPrivilegeEnforcementTest.php`)
| Test ID | Scenario (Mandated §7) | Execution Steps | Required Assertions |
|---|---|---|---|
| **T-MGR-01** | Manager cannot delete records across ALL modules | Authenticate as Manager (`manager` template) and call `DELETE` on `/api/products/{id}`, `/brands/{id}`, `/product-categories/{id}`, `/variations/{id}`, `/units/{id}`, `/warehouses/{id}`, `/customers/{id}`, `/suppliers/{id}`, `/purchases/{id}`, `/sales/{id}`, `/quotations/{id}`, `/expenses/{id}`, `/expense-categories/{id}`, `/adjustments/{id}`, `/transfers/{id}`, `/users/{id}`, `/roles/{id}`. | **Every single `DELETE` request returns HTTP `403`** and database rows remain intact. |
| **T-MGR-02** | Manager cannot access P&L, cost, margin, valuation, or bulk exports | Manager calls `GET /api/profit-loss-report`, `/dashboard-profitability-chart`, `/stock-valuation`, `/warehouse-inventory-valuation`, `/custom-reports/modules`, `/sales-report-excel`, `/get-purchase-product-report`, and `GET /api/products/{id}`. | Financial/valuation/export endpoints return `403`; `GET /api/products/{id}` & `dashboard` omit `product_cost` and profit fields (`null`/redacted). |
| **T-MGR-03** | Manager operational & sales reports work without cost leakage | Manager calls `GET /api/warehouse-report`, `/stock-report`, `/stock-movements`, `/product-stock-alerts`, `/get-sale-product-report`, `/today-sales-overall-report`. | HTTP `200`; responses strip `product_cost` and margin metrics. |
| **T-MGR-04** | Manager expense permissions follow Decision 2B | Manager calls `GET /api/expenses`, `POST /api/expenses`, `PUT /api/expenses/{id}`, `DELETE /api/expenses/{id}`. Opt-in `edit_expenses` tested separately under Account Owner vs delegated Store Admin. | `GET` and `POST` succeed (`200`/`201`); `PUT` and `DELETE` return HTTP `403`. Opt-in grant of `edit_expenses` rejected (`403`) unless authorized by Account Owner. |
| **T-POS-01** | POS Operator checkout, barcode, hold, customer add & register workflow | POS Operator calls `GET /api/products/by-barcode`, `POST /api/customers`, `POST /api/holds`, `POST /api/register-entry`, `POST /api/sales`, `GET /api/get-register-details`, `POST /api/register-close`. | All return `200`/`201`; checkout succeeds without `manage_pos_screen` or `manage_customers`. |
| **T-POS-02** | POS Operator cannot override product prices | POS Operator submits `POST /api/sales` with modified `product_price` differing from catalog price. | HTTP `422`/`403` (price override rejected by `SaleRepository::canOverrideProductPrice()`). |
| **T-POS-03** | POS Operator cannot view cost, P&L, stock/warehouse valuation, reports, imports, exports, or edit/delete sales | POS Operator calls `GET /api/stock-valuation`, `/warehouse-inventory-valuation`, `/profit-loss-report`, `/register-report`, `/users`, `/custom-reports/modules`, `/import-jobs/modules`, `/products-export-excel`, `/sales-report-excel`, `PUT /api/sales/{id}`, `DELETE /api/sales/{id}/payment`, `DELETE /api/customers/{id}`. | **All return HTTP `403`** (`ManageStockAPIController::stockValuation()` & `routes/api.php` enforce hard deny); `GET /api/products` hides `product_cost`. |

### Suite C: Multi-Store Ownership, Store Switching & Browser Refresh (`tests/Feature/RbacMultiStoreResolutionTest.php`)
| Test ID | Scenario (Mandated §7) | Execution Steps | Required Assertions |
|---|---|---|---|
| **T-MS-01** | Owner-global custom role works across owned stores (`store_id = NULL`) | Owner creates Store A & Store B, creates Manager role (`store_id = NULL`), creates staff assigned to `[Store A, Store B]` with that role. Staff logs in on Store A, calls `POST /api/change-store/{Store B}`, calls `GET /api/config`. | Login, store switch, and `GET /api/config` succeed with active role & identical permission list (not trapped on `/pending-role`). |
| **T-MS-02** | Store-specific role isolated to assigned store (`store_id = A`) | Role created with `store_id = Store A`. Staff attempts `POST /api/change-store/{Store B}` (even if `UserStore` exists for B) or Store A admin attempts assigning Store A role while provisioning user exclusively on Store B. | Store switch / assignment rejected with `403`/`422`. |
| **T-MS-03** | Deterministic precedence with legacy multi-role rows (No Unioning) | Seed legacy user with Store-A-specific Role R1 (`view_products`) and owner-global Role R2 (`manage_expenses`). Call `GET /api/config` and `GET /api/expenses` under Store A. | Resolver deterministically picks R1 (`store_id = Store A`), **does NOT union R2**, so `GET /api/expenses` returns `403`. |
| **T-MS-04** | Cross-tenant and cross-owner role isolation | Owner X tries to view/edit/assign/delete Owner Y's role or assign Owner Y's store. | HTTP `403`/`404`; cross-owner tenant isolation holds strictly. |
| **T-MS-05** | Store Admin browser refresh preserves routes & config | Store Admin (`store_admin` role) logs in, refreshes `/api/config` across multiple stores owned by same Account Owner. | `/api/config` returns active role & full allowed permissions; zero fallback to `/pending-role`. |

### Suite D: Role-First User Provisioning, Lifecycle, FK Safety & Subscription (`tests/Feature/RbacProvisioningAndLifecycleTest.php`)
| Test ID | Scenario (Mandated §7) | Execution Steps | Required Assertions |
|---|---|---|---|
| **T-PROV-01** | Reject roleless user creation (`role_id` missing/null/empty) | `POST /api/users` omitting `role_id`, sending `role_id = null`, or `role_id = ""`. | HTTP `422`; `users` count unchanged; no partial user row created (transactional rollback). |
| **T-PROV-02** | Reject inactive or archived role on user create/edit | Deactivate role -> attempt `POST /api/users` & `PUT /api/users/{id}` with that `role_id`. | HTTP `422`; assignment rejected. |
| **T-PROV-03** | Edit-user flow requires role when target has no active role | Legacy roleless user edited via `PUT /api/users/{id}` without `role_id` vs with valid active `role_id`. | Without valid `role_id` -> `422`; with valid `role_id` -> `200`, `syncRoles([$role->id])` persists, `model_has_permissions` cleared. |
| **T-PROV-04** | Store Owner registration & restore workflow | `POST /api/register` creates Account Owner (`Role::ADMIN`). `StoreRestoreService` restores backup with missing/unmapped staff role. | Owner gets `Role::ADMIN` + `UserStore`. Restored unmapped staff is disabled (`status = 0`) + flagged in restore warnings — **never** active & roleless. |
| **T-LIFE-01** | Role deactivation revokes active Sanctum tokens & blocks workspace immediately | Staff authenticates with Bearer token, hits `GET /api/products` (`200`). Admin calls `PATCH /api/roles/{id}/status` (`is_active = false`). Same Bearer token hits `GET /api/products` & `GET /api/config`. | Token revoked (`401`/`403 ROLE_ASSIGNMENT_PENDING`); Spatie cache invalidated; `model_has_roles` row preserved cleanly; `rbac_audit_logs` records `role_deactivated`. |
| **T-LIFE-02** | Role hard-delete blocked when users assigned; reassign + archive works | Attempt `DELETE /api/roles/{id}` while 1 user holds role -> then call `POST /api/roles/{id}/reassign` -> then `DELETE`. | First delete -> `422 ROLE_IN_USE`; reassign updates users cleanly & revokes old tokens; subsequent delete/archive succeeds & writes audit snapshot. |
| **T-FK-01** | Store deletion refuses silent `SET NULL` escalation | Create Store B + store-specific role (`store_id = B`) assigned to Staff U. Attempt `StoreRepository::deleteStore(B)`. Repeat after reassigning Staff U (`0` assigned users). | With assigned user -> blocked (`422`); after reassignment -> unassigned role snapshotted to `rbac_audit_logs` and deleted cleanly BEFORE store delete; `store_id` **never** becomes `NULL` on existing role! |
| **T-FK-02** | Account-owner deletion blocked by default (`ON DELETE RESTRICT`) | Attempt raw DB delete / `AdminAPIController::destroy($ownerId)` while stores, roles, or staff remain; then test exceptional audited Super Admin cleanup. | Default `destroy()` returns `422` (blocks deletion while staff/roles/assignments remain); raw DB delete blocked by FK `RESTRICT`; explicit audited cleanup revokes tokens, snapshots roles to `rbac_audit_logs`, cleans stores/roles, and keeps Super Admin platform protections intact. |
| **T-SUB-01** | Subscription entitlement policy on roles & templates | Tenant on plan with `roles_permission = false` & `max_users = 5` calls `GET /api/roles`, `POST /api/roles`, `GET /api/roles/assignable`, and `POST /api/users` with preset role; plus Store Admin template on plan with restricted module features (`pos_management = false` or `reports = false`). | `GET /api/roles` & `POST /api/roles` return `403` (plan paywall preserved); `GET /api/roles/assignable` returns `200` with read-only plan-bounded presets; staff creation succeeds with active preset role; restricted subscription feature endpoints remain blocked (`403`) even when template includes permissions. |
| **T-DIRECT-01** | Direct `model_has_permissions` cannot bypass role resolution | Seed legacy user with direct `model_has_permissions` (`manage_products` or `manage_reports`) while holding an inactive role, missing role, or POS Operator role. | When role is missing/inactive -> `403 ROLE_ASSIGNMENT_PENDING`; when holding POS Operator role -> effective authorization follows active role only (`403` on `/api/stock-valuation` & `/api/products` delete). |
| **T-LEGACY-01** | Legacy roleless user remains blocked until authorized admin assigns active role | Authenticate user with zero `model_has_roles` rows -> call `GET /api/config` and `GET /api/products`; then authorized admin assigns active role via `PUT /api/users/{id}`. | Before assignment: `/api/config` returns `role_status = 'pending'`, `/api/products` returns `403 ROLE_ASSIGNMENT_PENDING`; after authorized assignment: user immediately resolves assigned active role & permissions. |

---

## 3. Frontend Jest Regression Test Matrix (`resources/pos/src/__tests__/`)

| Test ID | File / Component | Scenarios Verified |
|---|---|---|
| **J-UX-01** | `RoleTemplateEditor.test.js` (`RoleForm.js`) | Renders all 4 cards (`Store Admin`, `Manager`, `POS Operator`, `Blank Custom Role`); clicking `Manager` checks exact `48`/`50` child permissions (`view_expenses` + `create_expenses`, NOT `edit_expenses`) without checking `Full Manage` (`manage_*`) and does NOT auto-save; toggling any checkbox sets `Custom Configuration` badge; clicking `Store Admin` shows `[SENSITIVE]` confirmation prompt before save; collapsible functional categories expand/collapse; submits flat `permissions: number[]` array (never `{id, child_permission}`). |
| **J-UX-02** | `CreateRoleFirstGate.test.js` (`CreateUser.js`, `EditUser.js`, `UserForm.js`) | When `GET /api/roles/assignable` returns `[]`, form disables submission and renders "Create Role First" banner with navigation CTA to `/user/roles/create`; when roles exist, requires active `role_id` before submit; warns & blocks if selected role becomes inactive. |
| **J-UX-03** | `PendingRoleAndRefresh.test.js` (`ProtectedRoute.js`, `PendingRoleAssignmentPage.js`, `authAction.js`) | Re-hydrates active role/permissions cleanly on simulated page refresh for multi-store Store Admin; displays clear diagnostic reason (`ROLE_INACTIVE`, `STORE_ROLE_MISMATCH`, `NO_ROLE_ASSIGNED`) when backend returns `role_block_reason`; never loops infinitely to `/pending-role` when active role is present. |
| **J-UX-04** | `GranularNavigationSync.test.js` (`asideConfig.js`, `asideMenu.js`, `routes.js`) | Verifies Manager (`view_dashboard`, `view_products`, `view_operational_reports`, `view_sales_reports`, no `manage_*`) sees permitted sidebar items while Roles, Users, Settings, and Profit/Loss menus stay hidden; POS Operator sees only POS terminal links. |
