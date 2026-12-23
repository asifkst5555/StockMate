# Data Lifecycle Permission Matrix

Seeded via `2026_12_24_000005_seed_lifecycle_permissions.php` and synchronized in `App\Services\Rbac\RoleTemplateRegistry`.

| Permission | Scope / Purpose | Super Admin | Store Admin (`admin`) | Manager (`system_preset_manager`) | Accountant (`system_preset_accountant`) | Inventory Staff (`system_preset_inventory_staff`) | POS Operator (`system_preset_pos_operator`) |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `archive_products` | Archive products & variations | Yes | Yes | Yes | No | Yes | No |
| `restore_products` | Restore archived products | Yes | Yes | Yes | No | Yes | No |
| `delete_customers` | Permanent delete eligible customers | Yes | Yes | No | No | No | No |
| `archive_customers` | Archive/restore customers | Yes | Yes | Yes | No | No | No |
| `archive_suppliers` | Archive/restore suppliers | Yes | Yes | Yes | No | Yes | No |
| `archive_master_data` | Archive categories, brands, units, warehouses, payment methods | Yes | Yes | Yes | No | No | No |
| `restore_master_data` | Restore archived master records | Yes | Yes | Yes | No | No | No |
| `reverse_inventory_transactions` | Reverse posted adjustments & transfers | Yes | Yes | Yes | No | Yes | No |
| `void_purchases` | Void pending/draft purchases | Yes | Yes | Yes | No | No | No |
| `reverse_purchases` | Reverse eligible posted purchases & returns | Yes | Yes | Yes | No | No | No |
| `void_sales` | Void eligible sales & quotations | Yes | Yes | Yes | No | No | No |
| `reverse_sales` | Reverse posted sales, payments & returns | Yes | Yes | Yes | Yes | No | No |
| `reverse_expenses` | Reverse posted expense entries | Yes | Yes | Yes | Yes | No | No |
| `manage_stock_adjustments` | Create/manage compensating stock adjustments | Yes | Yes | Yes | No | Yes | No |
| `approve_sensitive_operations` | Approve/reject Maker-Checker requests | Yes | Yes | Yes | Yes | No | No |
| `view_lifecycle_audit` | View immutable lifecycle audit trail | Yes | Yes | Yes | Yes | No | No |

## Enforcement Guarantees
- Verified in backend API handlers before dependency inspection/execution (`LifecycleOrchestratorService` -> handler `authorize()`).
- Store Admin (`Role::ADMIN`) never receives `Role::SUPER_ADMIN` privileges.
- Non-admin staff must pass active store membership (`RoleResolutionService`) and plan feature checks (`PlanFeatureService`).
- Existing sub-user roles are never silently granted new destructive permissions without explicit role update or preset backfill.
