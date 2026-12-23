# Audit Trail & Maker-Checker Approval Workflow

## 1. Immutable Audit Trail (`lifecycle_audit_logs`)

Every executed lifecycle transition, approval creation, approval decision, and controlled sale correction writes an append-only row to `lifecycle_audit_logs`.

### Recorded Fields
- **Tenant & Store:** `tenant_id`, `store_id`
- **Actor:** `actor_user_id`, `actor_name`, `actor_role` (resolved via `RoleResolutionService`)
- **Target:** `entity_type`, `entity_id`, `entity_reference`
- **Action & Rationale:** `action` (`hard_delete`, `archive`, `restore`, `void`, `reverse`, `correct`, `approval_requested`, `approval_approved`, `approval_rejected`), `reason`
- **Snapshots:** `before_values` and `after_values` (passed through `AuditPayloadSanitizer` which redacts `password`, `api_token`, `token`, `secret`, `api_key`, `remember_token`, and truncates strings > 2,000 bytes)
- **Lineage & Approval:** `related_transaction_ids`, `approval_request_id`, `approved_by_user_id`, `approved_by_role`
- **Traceability:** `correlation_id`, `ip_address`, `user_agent`, `created_at`

### Immutability
`App\Models\LifecycleAuditLog` registers Eloquent `updating` and `deleting` hooks that throw `LogicException('Lifecycle audit logs are immutable.')`. Updates (`UPDATED_AT = null`) and deletes are disabled.

## 2. Maker-Checker Approval Workflow (`lifecycle_approval_requests`)

### Trigger Policy
1. Closed POS Register Reversal: Reversing a `Sale` that falls inside a closed `pos_register` window by any non-owner staff role unconditionally requires Maker-Checker approval.
2. Tenant-Configurable Policy: Stores with setting `lifecycle_approval_enabled = 1` (or global `LIFECYCLE_APPROVAL_ENABLED=true`) require approval for sensitive destructive/reversal operations by non-owner roles.
3. Routine low-risk master archiving/unreferenced deletion executes directly when authorized without unnecessary approval friction.

### State Hash Concurrency Protection & Self-Approval Prevention
1. Upon request creation, `ApprovalWorkflowService::computeTargetStateHash()` stores a SHA-256 digest of key target fields (`id`, `updated_at`, `status`, `payment_status`, `lifecycle_state`, `grand_total`, `is_active`).
2. When a reviewer approves (`POST /api/lifecycle/approvals/{id}/approve`):
   - `assertCanReview()` blocks self-approval (`requested_by == reviewer_id`), rejects cross-tenant reviewers (`403`), and rejects expired or already reviewed requests (`409`).
   - `assertTargetStateUnchanged()` recomputes the SHA-256 state hash and fails closed with `409 Conflict` if the document changed while awaiting review.
   - Approval status update and target lifecycle execution occur atomically with pessimistic locking (`lockForUpdate`).
