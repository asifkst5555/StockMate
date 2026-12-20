# StockMate — RBAC V3 Production Operator Handoff

**Document:** `STOCKMATE_RBAC_PRODUCTION_OPERATOR_HANDOFF_V3.md`  
**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Status:** Production Deployment — **NO-GO**  
**Audit Package:** RBAC V3 ([STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md))  
**Purpose:** Safe, read-only production audit preparation and operator guidance.

---

## 1. Current Audit Status

| Area | Status |
|---|---|
| V3 SQL package review | CONDITIONAL PASS |
| Disposable MySQL 8.0.46 execution | PASS |
| MySQL 5.7 compatibility execution | NOT TESTED |
| MariaDB compatibility execution | NOT TESTED |
| Production schema | UNVERIFIED |
| Production data | UNVERIFIED |
| Production deployment | **NO-GO** |

The V3 SQL package was tested against disposable MySQL 8.0.46 databases with `ONLY_FULL_GROUP_BY` enabled. All listed query sections executed without SQL errors in that test environment.

This does not establish production compatibility or prove actual production user access outcomes.

## 2. Authorization Requirements

Before any production access:

1. Obtain explicit written authorization from the responsible StockMate owner.
2. Confirm the exact production environment and approved audit scope.
3. Confirm that the authorization permits read-only database inspection.
4. Confirm the approved operator and maintenance window.
5. Do not obtain, request, extract, or use production credentials under this handoff.

**Current instruction:** No production connection or query is authorized. This document is preparation only.

## 3. Backup and Maintenance Prerequisites

Before an independently authorized production audit:

- Confirm that a recent production backup exists.
- Verify backup completion and integrity through the responsible operator.
- Confirm a suitable maintenance or low-traffic window.
- Record the backup timestamp and verification evidence.
- Confirm that the operator can stop immediately if unexpected schema or engine conditions are found.

A backup is a prerequisite for any separately authorized migration activity. It does not authorize a migration or data modification.

## 4. Query 0A — Preflight and Compatibility Gate

Query `0A` (alongside `0B` and `0C`) must be the first query section executed during an authorized audit.

It establishes the database environment and relevant compatibility information, including:

- MySQL or MariaDB product/version.
- SQL mode, including `ONLY_FULL_GROUP_BY` and `NO_BACKSLASH_ESCAPES`.
- Relevant storage-engine information (`7A`).
- Relevant `model_type` (`0B`) and `guard_name` (`0C`) distributions.

### Compatibility requirements

| Requirement | Minimum version / condition |
|---|---|
| Foreign-key support for migration `000001` | MySQL `5.5` / MariaDB `5.5`; `InnoDB` required |
| Indexed virtual generated column (`000001`) | MySQL `5.7.6` / MariaDB `10.2.0` |
| JSON column support for migration `000002` | MySQL `5.7.8` / MariaDB `10.2.7` |
| Long unique index compatibility (`000001`) | Verify `ROW_FORMAT=DYNAMIC` or `COMPRESSED` where required |

The disposable execution verified MySQL `8.0.46` only. MySQL `5.7` and MariaDB were not independently tested (`NOT TESTED`).

**Stop immediately** if the engine/version is below the documented requirement, `NO_BACKSLASH_ESCAPES` alters literal matching, the required storage engine is unavailable, or the schema does not satisfy the query assumptions.

Do not attempt compatibility fixes during the audit.

## 5. Pre-Migration Inspection Sections

The following sections are intended for inspection against the existing, pre-RBAC-migration schema, subject to Queries `0A–0C` passing and all query assumptions being satisfied:

| Query section | Purpose |
|---|---|
| `0A–0C` | Environment, SQL mode, `model_type`, and `guard_name` preflight |
| `1A–1B` | Mutually exclusive roleless users, orphaned links, non-web roles, and duplicate pivot detection |
| `2` | Distinct valid-role and direct-permission assignment inventory |
| `3A–3B` | Structural role classification (`3A`) and user-specific pre-`000001` runtime compatibility (`3B`) |
| `4` | Orphan assignment and foreign-key compatibility checks |
| `5A-1–5C` | Duplicate role and ownership ambiguity analysis (without store-join multiplication) |
| `6A–6B` | Pure owner, non-owner staff, and mixed owner/member multi-store classification |
| `7A–7D` | Migration source-schema readiness (engine, `ROW_FORMAT`, column types, `admin` multiplicity) |
| `8A-Pre`, `8B` | Pre-`000001` role-resolution lockout simulation (`8A-Pre`) and non-determinism/duplicate pivot summary (`8B`) |

Only execute the exact V3 SQL in [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md) after confirming its referenced tables and columns exist and match the documented assumptions.

## 6. Post-Migration Inspection Sections

The following sections require the RBAC migration schema (`2026_12_20_000001`):

- **`3C`:** Post-migration structural ownership precedence tiers (`owner_user_id`, `store_id`, `is_active`, `archived_at`, `is_system_preset`).
- **`8A-Post`:** Post-migration role-resolution simulation (`Priority 1 > 2 > 3 > 4` + numeric `BIGINT UNSIGNED` ID tie-breaking).
- Any other query referencing columns or tables introduced by migrations `000001–000003`.

Do not run these sections before the required schema exists.

The pre-migration and post-migration simulations must remain separate. Do not treat one as a substitute for the other.

**Important:** The current task does not authorize running migrations to make post-migration queries executable.

## 7. Result Classification

Every reported result must use one of these labels:

### EXACT

Use only when the query's assumptions are satisfied and the result is deterministically supported by the inspected schema and data.

`EXACT` describes the query result within its documented scope. It does not automatically prove that a real user can log in or access a resource.

### ESTIMATE

Use when the result depends on ambiguity, incomplete runtime context, multiple possible active stores (`ESTIMATE_AMBIGUOUS_ACTIVE_STORE`), multi-store scope uncertainty (`5A-3`), or an explicitly documented approximation.

Examples include ambiguous multi-store assignments and scenarios where active-store resolution (`Store::where('tenant_id', ...)->first()`) cannot be determined deterministically in SQL.

### UNVERIFIED

Use when required evidence is unavailable, the relevant schema is missing, the engine is unsupported or untested, or the query cannot safely establish the result.

Never convert `ESTIMATE` or `UNVERIFIED` into `EXACT` without additional evidence.

## 8. Lockout-Risk Reporting

The audit may identify:

- Roleless users (split into mutually exclusive `roleless_no_role_links_at_all`, `roleless_orphaned_links_only`, `roleless_non_web_roles_only`, and `roleless_both_orphaned_and_non_web`).
- Orphaned role assignments (`4`).
- Duplicate pivot records (`1B`, `8B`).
- Cross-tenant or incompatible role assignments (`3B`, `5C`).
- Ambiguous multi-store ownership (`5A-3`, `5B`).
- Potential role-resolution failures (`8A-Pre` / `8A-Post`).
- Users potentially affected by migration or authorization changes (`WARNING_PRE_000001_PASS_BREAKS_POST_000001`, `DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS`).

Report findings without modifying user or role records.

For each finding, include:

1. Query section and result classification (`EXACT`, `ESTIMATE`, or `UNVERIFIED`).
2. Affected record count.
3. Relevant user/store/role numeric identifiers only where permitted by the approved audit scope (zero PII).
4. The condition that creates the potential lockout.
5. Whether the finding is confirmed or only estimated.
6. Recommended investigation or approval required.

Do not assign roles, change ownership, deactivate accounts, revoke tokens, repair pivots, or perform backfills.

Area `8` is a SQL simulation of documented resolution behavior (`RoleResolutionService.php` & `EnsureActiveRole.php`). It is not proof of actual production login outcomes.

## 9. Partial Migration State

Use [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md) as the reference if a previous migration attempt may have stopped partway through migration `2026_12_20_000001`.

Important safeguards:

- Inspect migration state (`migrations`) and relevant columns, indexes, row formats, and foreign keys (`information_schema`) before deciding what happened.
- A partially applied DDL migration may have changed the schema without recording the migration as completed.
- Do not assume that `migrate:rollback --step=1` will reverse the incomplete migration (if `000001` failed before recording completion, `--step=1` targets the preceding unrelated migration `2026_12_19_000004`).
- Do not blindly run `php artisan migrate --force` (`HasColumn('roles', 'store_scope_id')` skips `ADD UNIQUE INDEX` if `store_scope_id` already exists).
- Do not assume that a missing unique index is the only possible partial state.
- Any recovery requires a verified backup, explicit authorization, complete schema reconciliation, and a separately approved recovery plan.

**This handoff does not authorize partial migration recovery or any schema modification.**

## 10. Production Query Safety Rules

All production audit queries must remain strictly `SELECT`-only.

Prohibited operations include:

- `INSERT`
- `UPDATE`
- `DELETE`
- `REPLACE`
- `ALTER`
- `CREATE`
- `DROP`
- `TRUNCATE`
- Stored procedure execution or other write-capable operations

Do not run migrations, seeders, backfills, repairs, or data-cleanup scripts.

If a query is not demonstrably read-only, do not execute it.

## 11. Mandatory Stop Conditions

Stop the audit and report the reason if:

- Explicit authorization is absent.
- Production credentials or approved access are unavailable.
- Query `0A` identifies an unsupported or unverified engine/version, or `NO_BACKSLASH_ESCAPES` incompatibility.
- The production schema does not match the V3 query assumptions (`0B`, `0C`, `7A–7D`).
- Required migration columns or tables are missing for a selected section.
- A query produces an unexpected error or ambiguous result.
- A query would require a write or schema change to continue.

Do not improvise SQL modifications against production.

## 12. Current Restrictions and Final Decision

For this handoff task:

- No production connection.
- No production queries.
- No production credentials obtained or used.
- No application source changes.
- No migration changes or executions.
- No database writes, seeders, backfills, or repairs.
- No commits, pushes, merges, resets, stashes, cleanups, or deployments.
- All existing application changes, reports, V2/V3 SQL files, POS All Categories pagination work, branch `fix/profit-calculation-and-user-role`, and `HEAD 69d79b7d579c14450138bf62db176d45f99558bf` remain preserved untouched.

### Final Decision

**Production Deployment Status: `NO-GO`**

Deployment remains blocked until an authorized operator completes the `SELECT`-only production inspection under explicit authorization, resolves any engine/schema stop conditions, and obtains separate sign-off for legacy reconciliation and rollout.
