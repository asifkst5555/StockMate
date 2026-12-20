# STOCKMATE — LEGACY ACCOUNT REMEDIATION DECISION TEMPLATE (EVIDENCE-BASED)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Audit Package Reference:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Privacy Policy:** Zero PII (`first_name`, `last_name`, `email`, `phone`, `password`, tokens) — identify accounts solely by numeric `user_id`, `store_id`, `role_id`, and `tenant_id`.  
**Strict Rule:** Never auto-guess or bulk-assign roles without owner-verified tenant/store evidence. Do **not** execute any backfill or repair until live V3 audit evidence is recorded and explicitly approved.

---

## 1. Cohort Summary Table (Populate From Pre-Migration V3 Audit `1A–8B`)

| Audit Source | Finding Bucket | Observed Live Count | Certainty (`EXACT` / `ESTIMATE`) | Operational Impact Under P0 + `000001` | Approved Decision Rule |
|---|---|---|---|---|---|
| `1A` | `roleless_no_role_links_at_all` (`status=1`) | `<TBD>` | `EXACT` | Blocked on protected APIs (`403 ROLE_ASSIGNMENT_PENDING`) | Admin assigns verified compatible role OR marks dormant user inactive. |
| `1A` | `roleless_orphaned_links_only` (`status=1`) | `<TBD>` | `EXACT` | Blocked (`NO_ROLE_ASSIGNED`); dead pivot FK link | Clean orphaned `model_has_roles` rows + assign valid role if account active. |
| `1A` | `roleless_non_web_roles_only` | `<TBD>` | `EXACT` | Blocked under `'web'` guard | Verify intended guard; re-provision `'web'` role or retire legacy API-only link. |
| `1A` | `roleless_both_orphaned_and_non_web` | `<TBD>` | `EXACT` | Blocked (`NO_ROLE_ASSIGNED`) | Clean orphans + resolve guard mismatch before cutover. |
| `1B` / `8B` | Duplicate pivots (`mhr`, `mhp`, `user_stores`) | `<TBD>` | `EXACT` | Ambiguous role counts / dirty pivots | Deduplicate exact `(model_id, model_type, role_id)` / `(user_id, store_id)` keeping single row. |
| `2` | `users_direct_perms_only_no_valid_role` | `<TBD>` | `EXACT` | Blocked (direct permissions ignored for staff under P0) | Provision active compatible `Role` matching approved job scope; remove raw `mhp` bypass. |
| `2` | `admin_owners_using_direct_perm_fallback` | `<TBD>` | `EXACT` | Allowed for `admin`, relies on fallback | Verify `admin` role holds all 8 report perms after `000003`; monitor. |
| `4` | Missing parent (`stores.user_id`, `roles.tenant_id`, `users.tenant_id`, `rhp`) | `<TBD>` | `EXACT` | Referential corruption / migration risk | Reconcile parent owner/tenant or archive orphaned records with owner sign-off. |
| `5A-1` / `5A-2` | Duplicate roles in `(tenant_id, name, guard_name)` or 1:1 scope | `<TBD>` | `EXACT` | Unpredictable selection (`MIN(id)`) & `#1062` collision risk | Consolidate user assignments onto surviving `role_id`, deactivate/archive duplicate. |
| `5A-3` | Multi-store tenant custom roles (`store_cnt > 1`) | `<TBD>` | `ESTIMATE` | Un-backfilled `owner_user_id=NULL` kept legacy-compatible in P0; P3 requires store vs owner-global split | Owner classifies each role explicitly as Store-Specific (`store_id`) vs Owner-Global (`store_id=NULL`) in P3. |
| `6A` / `6B` | `MIXED_OWNER_AND_MEMBER`, `owners_missing_admin_or_superadmin`, `foreign_tenant_risk` | `<TBD>` | `EXACT` | Store switching or access denial if `user_stores` incomplete | Verify owned + member store links; confirm `admin` or explicit store-compatible role per store. |
| `8A-Pre` | `LOCKOUT_NO_STORE_MEMBERSHIP` / `LOCKOUT_STAFF_STORE_ROLE_MISMATCH` / `LOCKOUT_ADMIN_STORE_ROLE_MISMATCH` | `<TBD>` | `EXACT` | Active user (`status=1`) locked out of active store | Attach missing `user_stores` membership OR assign store/tenant-compatible role. |
| `8A-Pre` | `WARNING_PRE_000001_PASS_BREAKS_POST_000001` | `<TBD>` | `EXACT` | Owner custom role with `tenant_id IS NULL` passes pre-`000001`, breaks post-`000001` without ownership metadata | Set explicit `owner_user_id` (+ `store_id` or `NULL`) in P3 **or** link `tenant_id` prior to `000001` + enforcement. |
| `8A-Pre` | `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` | `<TBD>` | `ESTIMATE` | `Store::first()` tie in multi-store tenant | Verify per-user `user_stores` + session store header behavior. |

---

## 2. Per-Account Remediation Decision Record (`No PII`)

| `user_id` | `tenant_id` | Owned `store_ids` | `user_stores` IDs | Current Valid `web` `role_ids` | Audit Defect Code | Planned Action Code | Target `role_id` / `store_id` | Owner Sign-Off & Ticket |
|---|---|---|---|---|---|---|---|---|
| `<ID>` | `<TENANT>` | `<LIST>` | `<LIST>` | `<LIST>` | `<e.g. LOCKOUT_NO_ROLE_ASSIGNED>` | `<e.g. ASSIGN_COMPATIBLE_ROLE>` | `<ROLE_ID / STORE_ID>` | `<OWNER_INITIALS / DATE>` |

### Allowed Planned Action Codes
1. `ASSIGN_EXISTING_COMPATIBLE_ROLE` *(attach verified store/tenant-compatible active role)*
2. `CREATE_EXPLICIT_SCOPED_ROLE` *(Store Admin creates Store-Specific or Owner-Global role before assignment)*
3. `ATTACH_USER_STORES_MEMBERSHIP` *(insert verified missing `(user_id, store_id)` link)*
4. `CLEAN_ORPHAN_PIVOT_ROWS` *(delete `model_has_roles`/`model_has_permissions`/`user_stores` rows pointing to nonexistent IDs)*
5. `DEDUPLICATE_PIVOT_ROWS` *(remove duplicate identical pivot rows)*
6. `DEACTIVATE_STALE_USER` *(set `users.status = 0` + revoke tokens for retired/unused accounts)*
7. `REASSIGN_LEGACY_ROLE_SCOPE` *(P3 only: explicit `owner_user_id` / `store_id` assignment verified by owner)*

---

## 3. Pre-/Post-Remediation Sign-Off Gates

- [ ] Every action code has documented evidence (never auto-guessed).
- [ ] Pre-remediation DB snapshot verified.
- [ ] Post-remediation SQL check re-run confirming `LOCKOUT_*` and `WARNING_*` counts dropped to `0` (or explicitly accepted deactivated users).
- [ ] No unintended role permissions (`edit_expenses`, `view_profit_loss_reports`, `admin`, `superadmin`) granted to frontline staff.
