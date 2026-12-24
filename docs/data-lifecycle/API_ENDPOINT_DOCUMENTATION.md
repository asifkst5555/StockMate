# StockMate Lifecycle & Correction API Documentation

All endpoints reside under `/api/lifecycle` with `auth:sanctum`, `verified`, `user.active`, `subscription.check`, `active_role`, and `throttle:60,1` middleware.

## 1. Dependency Inspection

- **Endpoint:** `GET /api/lifecycle/{entity}/{id}/eligibility`
- **Response (`200 OK`):**
  - `data.can_delete` (`bool`)
  - `data.can_archive` (`bool`)
  - `data.can_restore` (`bool`)
  - `data.can_void` (`bool`)
  - `data.can_reverse` (`bool`)
  - `data.recommended_action` (`archive` | `restore` | `void` | `reverse` | `null`)
  - `data.blocking_reason` (`string|null`)
  - `data.dependencies` (`array` of `{ type, label, count, quantity, blocks_delete }`)
  - `data.requires_approval_for_reverse` (`bool`)

## 2. Execute Lifecycle State Transition

- **Archive:** `POST /api/lifecycle/{entity}/{id}/archive`
  - Body: `{ "reason": "optional string (max 500)" }`
- **Restore:** `POST /api/lifecycle/{entity}/{id}/restore`
  - Body: `{ "reason": "optional string (max 500)" }`
- **Void:** `POST /api/lifecycle/{entity}/{id}/void`
  - Body: `{ "reason": "required string (2..500 chars)" }`
- **Reverse:** `POST /api/lifecycle/{entity}/{id}/reverse`
  - Body: `{ "reason": "required string (2..500 chars)" }`

### Status Codes
- `200 OK` — Action executed synchronously and logged to `lifecycle_audit_logs`.
- `202 Accepted` — Action queued in `lifecycle_approval_requests` (`data.pending_approval = true`, `data.approval_request_id`).
- `403 Forbidden` — Missing RBAC permission, missing plan feature, or cross-tenant/store denial.
- `404 Not Found` — Record nonexistent or outside caller's tenant.
- `409 Conflict` — Duplicate pending approval or stale target state hash during review.
- `422 Unprocessable Entity` — Blocked by dependency/business rule (returns structured dependency payload and `recommended_action`).

## 3. Approvals & Governance

- `GET /api/lifecycle/approvals?status=pending&entity_type=sale` — Lists tenant-scoped approval requests.
- `POST /api/lifecycle/approvals/{approvalRequestId}/approve` — Body `{ "note": "optional" }` (also accepts `notes`). Executes queued lifecycle action transactionally after verifying `requested_by != reviewer_id` and unchanged `target_state_hash`.
- `POST /api/lifecycle/approvals/{approvalRequestId}/reject` — Body `{ "note": "required string (2..500)" }` (also accepts `notes`). Marks request rejected and logs rejection.
- `GET /api/lifecycle/audit-logs?entity_type=&action=` — Lists append-only tenant-scoped audit history.
