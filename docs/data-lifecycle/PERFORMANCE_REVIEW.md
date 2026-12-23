# Performance Review — Global Data Lifecycle & Transaction Correction Engine

## 1. Indexing Strategy
- **`lifecycle_audit_logs`**: Indexed by `(tenant_id, entity_type, entity_id)` (`lal_tenant_entity_idx`), `(tenant_id, action, created_at)` (`lal_tenant_action_created_idx`), plus `store_id`, `actor_user_id`, `approval_request_id`, and `correlation_id`.
- **`lifecycle_approval_requests`**: Indexed by `(tenant_id, status, entity_type)` (`lar_tenant_status_entity_idx`), `(tenant_id, entity_type, entity_id, status)` (`lar_tenant_target_status_idx`), `requested_by`, `reviewed_by`, and `expires_at`.
- **Master & Transaction Lifecycle Filters**: Explicit `*_is_active_idx` indexes on archiveable master tables and `*_lifecycle_state_idx` indexes on transactional document tables + `sales_payments_entry_type_idx`, `sales_payments_reverses_id_idx`, and `icl_status_idx`.

## 2. Query & Lock Behavior
- **`DependencyInspectorService`**: Uses lightweight `EXISTS`/`COUNT` SQL aggregates scoped by `tenant_id` without hydrating Eloquent collections or introducing N+1 loops.
- **`MainProduct` & `Product`**: Batch dependency inspection gathers all variation `product_id`s in one query and runs `whereIn('product_id', $productIds)` per downstream module instead of looping per variation.
- **Zero Global Eloquent Scopes**: Archive and transaction states are filtered explicitly in API index/dropdown controllers via `AppBaseController::applyMasterLifecycleFilter` and `AppBaseController::applyTransactionLifecycleFilter`, preventing unplanned query slowdowns or regressions on historical invoice lookups.
- **Pessimistic Concurrency & Idempotency**: `LifecycleOrchestratorService` acquires short-lived distributed lock (`lifecycle:{entity}:{id}`) + `DB::transaction` + `lockForUpdate()` on target records and stock rows, preventing double reversal under concurrent retries.
- **Cache Invalidation**: Executed lifecycle mutations trigger `ProfitCalculationService::invalidateCacheForTenant($tenantId)` once on commit so Dashboard and P&L caches stay fresh without clearing unrelated tenants.
