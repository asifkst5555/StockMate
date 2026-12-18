# Phase 5H.6.2 — Payment Security Test Harness Investigation Report

**Project:** StockMate (`/Users/macminim4/Projects/Stock_Mate`)  
**Date:** 2026-11-30  
**Target Suite:** `tests/Feature/SubscriptionAndPaymentSecurityTest.php` (9 tests)  
**Mode:** Read-Only Investigation (no code edits, no migrations, no database writes)

---

## 1. Exact Cause of the SQLite Failure

`tests/Feature/SubscriptionAndPaymentSecurityTest.php` failed all 9 tests in `setUp()` at **line 52** with:

```text
Illuminate\Database\QueryException: SQLSTATE[HY000]: General error: 1 no such table: tenants
(Connection: sqlite, SQL: insert into "tenants" ("created_at", "data", "id", "store_id", "updated_at") values (...))
```

### Root Cause

- Unlike `tests/Feature/SubscriptionCustomerPortalTest.php` (which calls `createSchemaTables()` and `seedInitialData()` in `setUp()` to build and seed its own SQLite `:memory:` tables), `SubscriptionAndPaymentSecurityTest.php` **neither** uses Laravel's `RefreshDatabase` trait **nor** creates any schema/seed data in `setUp()`.
- Instead, `SubscriptionAndPaymentSecurityTest.php` assumes an **already-migrated and seeded** database before `setUp()` runs, and cleans up only the synthetic records it created in `tearDown()`.
- Under the default `phpunit.xml` configuration (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`), the SQLite in-memory database starts completely empty (`0` tables), causing `DB::table('tenants')->insert(...)` on line 52 to fail immediately.

---

## 2. Required Tables & Pre-Seeded Dependencies

Based on direct inspection of `SubscriptionAndPaymentSecurityTest.php` (`setUp()`, `tearDown()`, and all 9 test methods):

### A. Tables Directly Used by `setUp()`, `tearDown()`, and Test Assertions

| Table | Usage in `SubscriptionAndPaymentSecurityTest.php` |
| --- | --- |
| `tenants` | `DB::table('tenants')->insert(...)` in `setUp()` (L52) and `delete()` in `tearDown()` (L158) |
| `users` | `createAdmin()` (L165), `User::withoutGlobalScope('tenant')` queries for `Role::SUPER_ADMIN` (L556, L604, L625), `forceDelete()` in `tearDown()` (L143) |
| `roles`, `permissions`, `role_has_permissions`, `model_has_roles` | Spatie role assignment `$user->assignRole(Role::ADMIN)` (L176), `Role::SUPER_ADMIN` lookups, cleanup in `tearDown()` (L142) |
| `stores` | `Store::create(...)` in `setUp()` (L72, L78), `refresh()` (L565), `delete()` in `tearDown()` (L150) |
| `user_stores` | `UserStore::create(...)` in `setUp()` (L85–L86), `delete()` in `tearDown()` (L141) |
| `currencies` | `Currency::where('code', 'USD')->first() ?: Currency::first()` in `setUp()` (L88) |
| `plans` | `Plan::create(...)` for free, paid, and unlimited (`-1`) plans (L90–L118), `delete()` in `tearDown()` (L155) |
| `sadmin_settings` | Read/backup/restore/update of `stripe_secret`, `razorpay_key`, `razorpay_secret`, `paystack_secret`, `paypal_client_id`, `paypal_secret` (L120–L134, L426, L512, L616) |
| `settings` | Tenant secret stripping check and cleanup (L146, L640) |
| `subscriptions` | Created/queried/updated across all 9 tests and deleted in `tearDown()` (L139) |
| `payment_intents` | `PaymentIntent::create(...)` for Stripe & Razorpay verification tests (L300, L432), deleted in `tearDown()` (L138) |
| `transactions` | Verified for idempotency on Stripe callback (L392) and deleted in `tearDown()` (L140) |
| `products`, `sales`, `customers` | Hit via `GET /api/products`, `GET /api/sales`, `GET /api/customers` in expired-subscription test (L589–L591) |

### B. Pre-Seeded Data Assumed by `setUp()` / Tests

1. **Roles:** `Role::ADMIN` (`admin`) and `Role::SUPER_ADMIN` (`superadmin`) must already exist in `roles`.
2. **Super Admin User:** At least one active `User` with `Role::SUPER_ADMIN` must already exist in `users` (queried via `firstOrFail()` on lines 558, 606, 627).
3. **Currency:** At least one `Currency` row (preferring `code = 'USD'`) must exist in `currencies` (accessed without null guard on line 94: `$this->currency->id`).

---

## 3. SQLite `:memory:` Harness Practicality vs. Disposable MySQL Test Database

### Option A — SQLite `:memory:` Dedicated Test Schema (Practicality Assessment)

- **Practicality:** **Moderate effort, fragile for full-stack integration.**
- **Why:**
  - `SubscriptionAndPaymentSecurityTest` exercises full HTTP routes (`/api/subscription`, `/api/{gw}/generate-session`, `/stripe/payment-success`, `/razorpay/success`, `/paypal/paypal-success`, `/paystack/payment-success`, `/api/sadmin/subscriptions/{id}/status`, `/api/sadmin/payment-settings`, `/api/settings`, `/api/products`, `/api/sales`, `/api/customers`, `/api/stores`).
  - Maintaining a hand-rolled `createSchemaTables()` in PHPUnit for ~16+ tables plus Spatie permissions, `sadmin_settings`, `payment_intents`, `transactions`, `stores`, `user_stores`, and `tenants` duplicates migrations and risks schema drift (e.g., MySQL-specific migration syntax or missing columns in repositories).
  - Running full `RefreshDatabase` with all project migrations on SQLite `:memory:` often hits SQLite incompatibilities in legacy MySQL migrations (e.g., `ALTER TABLE ... MODIFY`, `enum` changes, or `doctrine/dbal` edge cases).

### Option B — Dedicated Disposable MySQL Test Database (`digital_inventory_pos_test`) (**Recommended**)

- **Practicality:** **Safest and most faithful.**
- **Why:**
  - `tests/TestDatabaseGuard.php` explicitly allowlists `digital_inventory_pos_test` (alongside `digital_inventory_pos_restore_test`, `digital_inventory_pos_testing`, `digital_inventory_pos_shadow_test`) on approved local Docker/localhost MySQL hosts (`127.0.0.1`, `localhost`, `mysql`, `mysql_shadow`).
  - `digital_inventory_pos_test` already uses the exact MySQL schema, migrations, `roles`, `currencies`, and `superadmin` seeders without modifying `SubscriptionAndPaymentSecurityTest.php` or duplicating schema definitions in SQLite.
  - Because `SubscriptionAndPaymentSecurityTest` creates isolated random-token tenants (`sub_tA_<token>`, `sub_tB_<token>`) and cleans them up in `tearDown()`, running it against `digital_inventory_pos_test` tests the real MySQL constraints and queries without touching `digital_inventory_pos`.

### Mandatory Pre-Execution Isolation Verification (Before Running Against Disposable MySQL)

Before any test executes against `digital_inventory_pos_test`, verify **all** of the following:

1. **Confirm `TestDatabaseGuard` is active and unmodified:** `tests/TestCase.php` calls `TestDatabaseGuard::enforce($this->app)` in both `setUpTraits()` and `setUp()`.
2. **Verify effective PHPUnit environment variables** (CLI env overrides `phpunit.xml` when passed explicitly, so verify what Laravel resolves before running):
   - `APP_ENV=testing`
   - `DB_CONNECTION=mysql`
   - `DB_HOST=127.0.0.1` (or `mysql` inside `digital_inventory_pos_app` container)
   - `DB_PORT=3306`
   - `DB_DATABASE=digital_inventory_pos_test` (MUST NEVER be `digital_inventory_pos`)
   - `DATABASE_URL` is unset/empty
   - `bootstrap/cache/config.php` does not exist
3. **Verify target database existence & non-production status** (read-only check on the MySQL container): confirm `digital_inventory_pos_test` exists and has `roles`, `currencies`, and a `superadmin` user, and confirm the command explicitly passes `DB_CONNECTION=mysql DB_DATABASE=digital_inventory_pos_test` only for that single invocation.

---

## 4. Payment Security Test Coverage Inspection

Direct inspection of `routes/api.php`, `routes/web.php`, `CheckSubscription.php`, and the 4 payment controllers confirms the following coverage in `SubscriptionAndPaymentSecurityTest.php`:

1. **Server-Side Pricing & Self-Activation (`test_free_plan_activation_works_and_duplicate_is_idempotent`, `test_tenant_cannot_activate_paid_plan_for_free_or_manipulate_status_or_user_id`, `test_server_side_pricing_ignores_client_amount_and_rejects_malformed_values`):**
   - Uses `SubscriptionRepository::calculatePayableAmount()` to verify server-side price/currency derivation.
   - Verifies client-supplied `status`, `is_paid`, `user_id`, `payable_amount` are ignored/forced to `PENDING` / `0` / `99.00` for `adminA`.
   - Verifies negative/non-numeric amounts and `$0` free plans on `/api/{stripe,paypal,razorpay,paystack}/generate-session` return `422`.
2. **Payment Callback & Signature Verification (`test_stripe_callback_verifies_paid_status_amount_currency_and_replay_idempotency`, `test_razorpay_callback_rejects_invalid_signature_and_accepts_valid_hmac`, `test_paypal_and_paystack_reject_incomplete_or_mismatched_callbacks`):**
   - **Stripe (`StripePaymentController::paymentSuccess`):** Verifies `retrieveStripeSession()` `payment_status === 'paid'`, `amount_total`, `currency`, `PaymentIntent` ownership, replay idempotency (no duplicate `Subscription` or `Transaction`), and cross-tenant hijack rejection.
   - **Razorpay (`RazorpayPaymentController::paymentSuccess`):** Verifies `hash_hmac('sha256', $orderId . '|' . $paymentId, $secret)` before calling `fetchRazorpayPaymentAndOrder()`, rejecting invalid signatures without activating.
   - **PayPal (`PaypalPaymentController::paymentSuccess`) & Paystack (`PaystackPaymentController::paymentSuccess`):** Verifies incomplete (`PENDING`) PayPal captures and `failed` Paystack transactions are rejected without creating subscriptions.
3. **Expired Subscription Restrictions (`test_expired_subscription_blocks_protected_get_and_writes_but_allows_renewal`):**
   - Verifies `CheckSubscription` blocks `/api/products`, `/api/sales`, `/api/customers`, and `POST /api/stores` (`403`) while allowing `/api/subscriptions`, `/api/plans`, `/api/current-plan`, `/api/config`, `/api/permissions`, and Super Admin endpoints (`200`).
   - *Important Note:* This test expects `config('subscription.enforce_lifecycle_access') === false` (legacy mode in `CheckSubscription::handleLegacy()`, where expired subscriptions return `403` on both `GET` and `POST`). Under `enforce_lifecycle_access = true`, `EXPIRED` maps to `MODE_READ_ONLY` (`GET` allowed, writes `403`).
4. **Secret Redaction (`test_payment_secrets_are_never_exposed_in_settings_responses`):**
   - Verifies `/api/sadmin/payment-settings` returns `403` to tenant admins, masks `stripe_secret`/`razorpay_secret` for Super Admin, and `/api/settings` strips payment secrets if present in tenant settings.

---

## 5. Additional Role Authorization Findings (Staff & Manager Roles)

Inspected `app/Models/Role.php`, `routes/api.php`, `app/Http/Middleware/EnsureSubscriptionAccountOwner.php`, and `app/Services/Subscription/SubscriptionOwnershipResolver.php`:

- **Defined Role Constants (`Role.php`):** Only `Role::SUPER_ADMIN = 'superadmin'` and `Role::ADMIN = 'admin'` are hardcoded constants; other roles (such as `cashier`, `staff`, `manager`, or custom tenant roles) are dynamic database roles.
- **Route Protection (`routes/api.php` L74–97):** Both legacy subscription/payment-session routes (`/api/subscriptions`, `/api/plans`, `/api/current-plan`, `/api/compare/{plan}`, `/api/subscription/payment-methods`, `/api/subscription`, `/api/{stripe,paypal,razorpay,paystack}/generate-session`) and portal routes (`/api/account/subscription*`) are wrapped in `Route::middleware('subscription_owner')`.
- **Allowlist Enforcement (`EnsureSubscriptionAccountOwner::handle()`):**
  - Permits **only**:
    1. `$this->ownershipResolver->isSuperAdmin($user)` (`hasRole(Role::SUPER_ADMIN)`), OR
    2. `$this->ownershipResolver->isAccountOwner($user)` (`hasRole(Role::ADMIN)`) **and** `resolveSubscriptionOwnerId($user) === $user->id`.
  - Any other role — including **Cashier**, **Staff**, **Manager**, or any custom subuser role — fails this allowlist and receives **HTTP 403** (`"Only Account Owners can access subscription and payment information."`).
- **Test Coverage Gap:** `SubscriptionCustomerPortalTest.php` explicitly instantiates and tests `cashier` (`$this->cashierA`), but does not currently include explicit test fixtures for `staff` or `manager` role names (though they share the exact same `EnsureSubscriptionAccountOwner` allowlist path).

---

## 6. Remaining Risks & Recommendations

1. **Payment Security Suite Unverified Locally on Host:** All 9 tests in `SubscriptionAndPaymentSecurityTest.php` remain unverified in the current SQLite `:memory:` run because of the missing `tenants`/pre-seeded schema.
2. **Recommendation:** Execute `SubscriptionAndPaymentSecurityTest.php` against the isolated disposable MySQL test database `digital_inventory_pos_test` (using Docker `digital_inventory_pos_app` or host PHP with `DB_CONNECTION=mysql DB_DATABASE=digital_inventory_pos_test`), **after** verifying `digital_inventory_pos_test` exists and `TestDatabaseGuard` rejects `digital_inventory_pos`.
3. **Optional Follow-up (Non-Blocking):** Add a parameterized subuser role test case (`cashier`, `staff`, `manager`) in `SubscriptionCustomerPortalTest.php` during a future test hardening pass to document explicit coverage for all subuser role names.
