# Post-Deployment QA Checklist — Global Data Lifecycle Engine

- **Target Environment:** `https://pos.ddgbd.com` (`694a6f0`)
- **Rule:** Test in a dedicated QA store/test-account or non-destructive inspection first; **never execute destructive test deletions or mutations against real customer/tenant production data without clean test fixtures created & reversed within QA verification.**

---

## 1. Authentication & Session Integrity
- [ ] Existing Store Admin, Staff, and Super Admin accounts log in cleanly on `https://pos.ddgbd.com`.
- [ ] Logout invalidates active session cleanly (`HTTP 200`); `GET /api/config` returns active role & permissions without `500`.

## 2. Products, Archive/Restore & POS Lookup
- [ ] Create test product -> verify image upload & display (`public_html/pos/storage` symlink works).
- [ ] Edit test product -> saves cleanly without losing price/unit/warehouse stock.
- [ ] Archive unreferenced or referenced test product via `LifecycleActionModal` (`reason` saved) -> switches badge to `Archived`, disappears from active POS barcode/product search, remains visible when switching table filter to `Archived` or `All`.
- [ ] Restore archived test product -> immediately reappears in active product search & POS selector; `lifecycle_audit_logs` records both `archive` and `restore`.
- [ ] Attempt hard-delete on product **with historical purchase/sale** -> blocked with `422` showing exact dependency counts & `Archive` option.
- [ ] Attempt hard-delete on clean unreferenced QA product (as Admin) -> allowed after explicit confirmation.

## 3. Inventory (Warehouses, Adjustments, Transfers, FIFO)
- [ ] Create QA stock addition/subtraction adjustment -> verify `manage_stocks`, `stock_movements`, and `inventory_cost_layers` match exact quantities.
- [ ] Create QA warehouse transfer (`Pending`, `Sent`, `Completed`) -> verify source/destination stock balances & movement counts.
- [ ] Void `Pending` transfer & reverse `Completed` transfer -> original row preserved (`voided`/`reversed`), compensating movement restores stock cleanly.
- [ ] Attempt transfer reversal after destination stock was consumed -> blocked safely (`422`), zero negative stock created.

## 4. Sales, Purchases, Returns & Reversals
- [ ] POS Checkout creates sale + payment + stock deduction cleanly without duplicate transactions or barcode I/O failure.
- [ ] Legacy `DELETE` action on posted sale/purchase triggers `LifecycleActionModal` inspecting dependencies (never silent delete).
- [ ] Create QA purchase (`Received`) -> verify FIFO layer created -> reverse unconsumed QA purchase -> compensating stock movement + `inventory_cost_layers.status = reversed`.
- [ ] Create sale against purchase stock -> confirm purchase reversal is now blocked (`422` explaining FIFO consumption).
- [ ] Reverse a `Received` Sale Return and confirm parent Sale/Purchase reversal becomes unblocked afterward, with all quotas restored cleanly.

## 5. Lifecycle Engine, Maker-Checker Approvals & Audit Viewer
- [ ] Verify Dependency Summary shows exact counts & blocking reasons before confirming action.
- [ ] Trigger Maker-Checker approval (`closed register` or `lifecycle_approval_enabled`): Manager submission returns `202 Pending Approval`, requester self-approval returns `403`/`422`, second approver approval executes reversal (`200`), audit row links `approval_request_id` & `approved_by_user_id`.
- [ ] Inspect `/user/lifecycle-audit` (`LifecycleAuditViewer`): filters (`Pending`, `Approved`, `Rejected`, entity type, action) render with actor, role, reason, correlation ID, and sanitized before/after JSON (zero passwords/tokens).

## 6. RBAC Verification Across All 5 Predefined Roles & Super Admin
- [ ] **Admin (`system_preset_admin` / Owner):** Can delete clean unreferenced product, archive/restore, reverse, approve maker-checker requests, view audit logs.
- [ ] **Manager (`system_preset_manager`):** Can archive/restore products, void/reverse transactions, view audit logs; receives **`403`** on `delete_products` and self-approval.
- [ ] **POS Operator (`system_preset_pos_operator`):** Can complete POS sales/returns; receives **`403`** on archive/restore/delete/reverse and lifecycle audit viewer.
- [ ] **Inventory Staff (`system_preset_inventory_staff`):** Can archive products & manage adjustments; receives **`403`** on `restore_products`, `delete_products`, sale/purchase reversal, and audit logs.
- [ ] **Accountant (`system_preset_accountant`):** Can view audit logs & financial reports; receives **`403`** on archive/restore/delete products and sale/inventory reversals.
- [ ] **Super Admin:** Platform administration remains isolated; tenant isolation enforced across stores.

## 7. Cross-Tenant Isolation
- [ ] Store A user requesting `/api/lifecycle/{entity}/{storeBRecordId}/eligibility|archive|restore|void|reverse` receives **`404` / `403`** with zero record leak.

## 8. Financial, Profit & Stock Reports + Responsive Check
- [ ] Sales Report, Purchase Report, Profitability / P&L Dashboard, Warehouse Valuation Report, and Supplier Ledger load (`200`), include historical archived product names, exclude/net reversed transactions without double counting, and match stock valuation.
- [ ] **Desktop (`1440x900`), Tablet (`768x1024`), Mobile (`390x844`):** Lifecycle modals, dependency chips, status filter dropdowns, and `LifecycleAuditViewer` tables render cleanly with no clipped buttons, broken assets, JS console errors, or HTTP `500`s.
