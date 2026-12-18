# STOCKMATE — PHASE 2A: TABLE COVERAGE MATRIX

**Audit & Generation Date:** 2026-11-26  
**Environment:** Local Development (`digital_inventory_pos`)  
**Total Discovered Tables:** 84

---

## 1. Classification & Coverage Decision Summary

Every active table in the StockMate database has an explicit backup decision.

- **Total Discovered Tables:** 84
- **Included Tables (Exported):** 81 tables
- **Excluded Tables (Documented Rationale):** 3 tables (`jobs`, `failed_jobs`, `password_reset_tokens`)
- **Metadata Preserved Only:** 1 table (`migrations` schema metadata captured in manifest; raw table exported as well)

---

## 2. Table-by-Table Inventory Matrix

| # | Table Name | Classification | Primary Key | Row Count | Decision | Exclusion / Special Handling Rationale |
|---|---|---|---|---|---|---|
| 1 | `adjustment_items` | Stock & Inventory | `id` | 19 | **INCLUDED** | Relational items for inventory adjustments. |
| 2 | `adjustments` | Stock & Inventory | `id` | 19 | **INCLUDED** | Parent adjustment records. |
| 3 | `base_units` | Catalog & Inventory | `id` | 180 | **INCLUDED** | Unit measurement foundations. |
| 4 | `brands` | Catalog & Inventory | `id` | 539 | **INCLUDED** | Product brand references. |
| 5 | `business_information` | CMS & General | `id` | 0 | **INCLUDED** | Platform landing business information. |
| 6 | `contact_us` | CMS & General | `id` | 0 | **INCLUDED** | Contact form submissions. |
| 7 | `countries` | Global Platform | `id` | 246 | **INCLUDED** | Country master records. |
| 8 | `coupon_codes` | Commerce & POS | `id` | 0 | **INCLUDED** | Store discount coupons. |
| 9 | `coupon_product` | Commerce & POS | Composite / None | 0 | **INCLUDED** | Pivot linking coupons to products. Exported via scan. |
| 10 | `currencies` | Global Platform | `id` | 3 | **INCLUDED** | Global currencies (USD, BDT, EUR). |
| 11 | `customers` | Core Commerce | `id` | 91 | **INCLUDED** | Tenant customer accounts. |
| 12 | `domains` | Global Platform | `id` | 0 | **INCLUDED** | Custom domain mappings for tenants. |
| 13 | `expense_categories` | Financial Ledger | `id` | 33 | **INCLUDED** | Expense categorization trees. |
| 14 | `expenses` | Financial Ledger | `id` | 70 | **INCLUDED** | Operational expense records. |
| 15 | `failed_jobs` | Framework Ephemeral | `id` | 0 | **EXCLUDED** | Ephemeral failed background jobs. Stale jobs must not be restored into fresh environments. |
| 16 | `faqs` | CMS & General | `id` | 13 | **INCLUDED** | Public landing FAQs. |
| 17 | `features` | CMS & General | `id` | 4 | **INCLUDED** | SaaS feature promotional highlights. |
| 18 | `hold_items` | Core Commerce | `id` | 0 | **INCLUDED** | POS register held order items. |
| 19 | `holds` | Core Commerce | `id` | 0 | **INCLUDED** | POS register held orders. |
| 20 | `jobs` | Framework Ephemeral | `id` | 0 | **EXCLUDED** | Active queue jobs. Ephemeral execution state. |
| 21 | `languages` | Global Platform | `id` | 8 | **INCLUDED** | System languages and localization keys. |
| 22 | `mail_templates` | Communications | `id` | 20 | **INCLUDED** | Email notification templates. |
| 23 | `main_products` | Catalog & Inventory | `id` | 1004 | **INCLUDED** | Master product catalog entries. |
| 24 | `manage_stocks` | Stock & Inventory | `id` | 1001 | **INCLUDED** | Warehouse stock level snapshots. |
| 25 | `media` | Filesystem & Media | `id` | 34 | **INCLUDED** | Spatie media library records. |
| 26 | `migrations` | Framework Metadata | `id` | 137 | **INCLUDED** | Included in backup data and summarized in manifest for compatibility checks. |
| 27 | `model_has_permissions` | Authentication & RBAC | Composite | 40 | **INCLUDED** | Spatie direct permission assignments. Bounded chunked streaming. |
| 28 | `model_has_roles` | Authentication & RBAC | Composite | 1319 | **INCLUDED** | Spatie user role assignments across all tenants and Super Admins. |
| 29 | `partners` | CMS & General | `id` | 4 | **INCLUDED** | Landing page partner logos. |
| 30 | `password_reset_tokens` | Authentication Ephemeral | None | 0 | **EXCLUDED** | Transient reset tokens. Never export or restore expired/active password reset tokens. |
| 31 | `payment_intents` | Financial & Gateways | `id` | 6 | **INCLUDED** | Payment intents across Stripe, PayPal, Razorpay, Paystack. |
| 32 | `payment_lifecycle_events`| Financial & Gateways | `id` | 0 | **INCLUDED** | Audit trail of payment webhook and transition events. |
| 33 | `payment_methods` | Financial & Gateways | `id` | 55 | **INCLUDED** | Store and platform payment methods. |
| 34 | `payment_reconciliations` | Financial & Gateways | `id` | 0 | **INCLUDED** | Reconciled transaction records. |
| 35 | `payment_recovery_audits` | Financial & Gateways | `id` | 0 | **INCLUDED** | Recovery audits for payment states. |
| 36 | `payment_webhook_events` | Financial & Gateways | `id` | 0 | **INCLUDED** | Incoming webhook payloads and idempotency tokens. |
| 37 | `permissions` | Authentication & RBAC | `id` | 109 | **INCLUDED** | Global Spatie system permissions. |
| 38 | `personal_access_tokens` | Authentication Tokens | `id` | 54 | **INCLUDED** | Laravel Sanctum bearer tokens. (Exported for complete audit state; tokens can be revoked upon restore). |
| 39 | `plan_features` | Global SaaS Plans | `id` | 73 | **INCLUDED** | SaaS subscription tier feature limits. |
| 40 | `plans` | Global SaaS Plans | `id` | 85 | **INCLUDED** | SaaS pricing and subscription plans. |
| 41 | `pos_register` | Core Commerce | `id` | 1 | **INCLUDED** | Cash drawer and POS shift register sessions. |
| 42 | `product_categories` | Catalog & Inventory | `id` | 176 | **INCLUDED** | Product category taxonomy. |
| 43 | `products` | Catalog & Inventory | `id` | 1100 | **INCLUDED** | Product SKU, barcode, unit, pricing, and stock items. |
| 44 | `purchase_items` | Core Commerce | `id` | 283 | **INCLUDED** | Purchase order line items. |
| 45 | `purchases` | Core Commerce | `id` | 99 | **INCLUDED** | Supplier purchase orders. |
| 46 | `purchases_return` | Core Commerce | `id` | 3 | **INCLUDED** | Purchase return transactions. |
| 47 | `purchases_return_items` | Core Commerce | `id` | 3 | **INCLUDED** | Purchase return line items. |
| 48 | `quotation_items` | Core Commerce | `id` | 0 | **INCLUDED** | Customer quotation line items. |
| 49 | `quotations` | Core Commerce | `id` | 0 | **INCLUDED** | Customer quotations. |
| 50 | `role_has_permissions` | Authentication & RBAC | Composite | 225 | **INCLUDED** | Role-to-permission mappings. |
| 51 | `roles` | Authentication & RBAC | `id` | 29 | **INCLUDED** | Global and tenant-specific RBAC roles. |
| 52 | `sadmin_settings` | Global Platform | `id` | 42 | **INCLUDED** | Super Admin platform configuration (email verification, app name, etc.). |
| 53 | `sale_items` | Core Commerce | `id` | 629 | **INCLUDED** | POS and sales invoice line items. |
| 54 | `sale_return_items` | Core Commerce | `id` | 13 | **INCLUDED** | Sales return line items. |
| 55 | `sales` | Core Commerce | `id` | 192 | **INCLUDED** | Completed sales invoices. |
| 56 | `sales_payments` | Financial Ledger | `id` | 192 | **INCLUDED** | Customer payment transactions for sales. |
| 57 | `sales_return` | Core Commerce | `id` | 13 | **INCLUDED** | Sales return records. |
| 58 | `services` | CMS & General | `id` | 5 | **INCLUDED** | Landing page service offerings. |
| 59 | `settings` | Store Platform | `id` | 396 | **INCLUDED** | Tenant and store configuration records. |
| 60 | `sms_settings` | Communications | `id` | 40 | **INCLUDED** | Tenant SMS gateway configurations. |
| 61 | `sms_templates` | Communications | `id` | 20 | **INCLUDED** | Tenant SMS notification templates. |
| 62 | `states` | Global Platform | `id` | 4108 | **INCLUDED** | State / province geographic records. |
| 63 | `steps` | CMS & General | `id` | 4 | **INCLUDED** | How-it-works steps for landing page. |
| 64 | `stock_movements` | Stock & Inventory | `id` | 1855 | **INCLUDED** | Complete immutable inventory ledger. Contains protected row `id = 3234`. |
| 65 | `store_backups` | Backup Management | `id` | 0 | **INCLUDED** | Store Admin Phase 1 backup history records. |
| 66 | `store_restore_audits` | Backup Management | `id` | 0 | **INCLUDED** | Store Admin Phase 1 restore audit records. |
| 67 | `stores` | Tenant & Store Structure | `id` | 163 | **INCLUDED** | Tenant physical and virtual stores. |
| 68 | `subscriptions` | Financial & Gateways | `id` | 150 | **INCLUDED** | SaaS tenant subscription contracts. |
| 69 | `suppliers` | Core Commerce | `id` | 133 | **INCLUDED** | Vendor and supplier records. |
| 70 | `taxes` | Core Commerce | `id` | 0 | **INCLUDED** | Tax rate definitions. |
| 71 | `tenants` | Tenant Structure | `id` (UUID) | 163 | **INCLUDED** | Root tenant accounts. Non-integer UUID primary key. |
| 72 | `testimonials` | CMS & General | `id` | 5 | **INCLUDED** | Customer testimonials on landing page. |
| 73 | `transactions` | Financial & Gateways | `id` | 0 | **INCLUDED** | Tenant subscription billing transactions. |
| 74 | `transfer_items` | Stock & Inventory | `id` | 19 | **INCLUDED** | Warehouse transfer line items. |
| 75 | `transfers` | Stock & Inventory | `id` | 19 | **INCLUDED** | Warehouse inventory transfer records. |
| 76 | `units` | Catalog & Inventory | `id` | 291 | **INCLUDED** | Product unit conversion definitions. |
| 77 | `user_stores` | Tenant & Store Structure | `id` | 237 | **INCLUDED** | Pivot linking staff users to authorized stores. |
| 78 | `users` | Authentication & Users | `id` | 567 | **INCLUDED** | All Super Admins, Store Admins, and store staff. |
| 79 | `variation_products` | Catalog & Inventory | `id` | 0 | **INCLUDED** | Product variation combinations. |
| 80 | `variation_types` | Catalog & Inventory | `id` | 0 | **INCLUDED** | Product variation attribute types. |
| 81 | `variations` | Catalog & Inventory | `id` | 0 | **INCLUDED** | Product variation options (color, size, etc.). |
| 82 | `warehouses` | Catalog & Inventory | `id` | 96 | **INCLUDED** | Physical warehouse locations. |
| 83 | `why_choose_us` | CMS & General | `id` | 4 | **INCLUDED** | Landing page promotional selling points. |
| 84 | *`system_backups`* | System Backup (New) | `id` | New | **INCLUDED** | Table created in Phase 2A for full-system backup history. |
