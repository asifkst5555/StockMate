<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AI\CopilotActionController;
use App\Http\Controllers\AI\CopilotConversationController;
use App\Http\Controllers\AI\VoiceController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\StoreAPIController;
use App\Http\Controllers\API\HoldAPIController;
use App\Http\Controllers\API\LifecycleController;
use App\Http\Controllers\API\RoleAPIController;
use App\Http\Controllers\API\SaleAPIController;
use App\Http\Controllers\API\UniversalDocumentController;
use App\Http\Controllers\API\UniversalReportController;
use App\Http\Controllers\API\SecureFileController;
use App\Http\Controllers\API\UnitAPIController;
use App\Http\Controllers\API\UserAPIController;
use App\Http\Controllers\API\BrandAPIController;
use App\Http\Controllers\API\TaxesAPIController;
use App\Http\Controllers\API\CustomReportAPIController;
use App\Http\Controllers\API\ImportJobAPIController;
use App\Http\Controllers\API\ReportAPIController;
use App\Http\Controllers\PaypalPaymentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\StripePaymentController;
use App\Http\Controllers\API\ExpenseAPIController;
use App\Http\Controllers\API\RecurringExpenseAPIController;
use App\Http\Controllers\API\PaymentMethodAPIController;
use App\Http\Controllers\API\PermissionController;
use App\Http\Controllers\API\ProductAPIController;
use App\Http\Controllers\API\SettingAPIController;
use App\Http\Controllers\API\BaseUnitAPIController;
use App\Http\Controllers\API\CustomerAPIController;
use App\Http\Controllers\API\PurchaseAPIController;
use App\Http\Controllers\API\SupplierAPIController;
use App\Http\Controllers\API\TransferAPIController;
use App\Http\Controllers\MailTemplateAPIController;
use App\Http\Controllers\PaystackPaymentController;
use App\Http\Controllers\RazorpayPaymentController;
use App\Http\Controllers\API\DashboardAPIController;
use App\Http\Controllers\API\DashboardPreferenceController;
use App\Http\Controllers\API\PosDisplayOrderController;
use App\Http\Controllers\API\DenominationAPIController;
use App\Http\Controllers\API\PosTerminalAPIController;
use App\Http\Controllers\API\CashDrawerShiftAPIController;
use App\Http\Controllers\API\CashDrawerDeviceAPIController;
use App\Http\Controllers\API\StoreDashboardController;
use App\Http\Controllers\API\FormFieldSettingController;
use App\Http\Controllers\API\QuotationAPIController;
use App\Http\Controllers\API\VariationAPIController;
use App\Http\Controllers\API\WarehouseAPIController;
use App\Http\Controllers\API\AdjustmentAPIController;
use App\Http\Controllers\API\StoreBackupController;
use App\Http\Controllers\API\CouponCodeAPIController;
use App\Http\Controllers\API\SaleReturnAPIController;
use App\Http\Controllers\API\SmsSettingAPIController;
use App\Http\Controllers\API\MainProductAPIController;
use App\Http\Controllers\API\ManageStockAPIController;
use App\Http\Controllers\API\POSRegisterAPIController;
use App\Http\Controllers\API\SmsTemplateAPIController;
use App\Http\Controllers\Sadmin\CurrencyAPIController;
use App\Http\Controllers\Sadmin\LanguageAPIController;
use App\Http\Controllers\API\SalesPaymentAPIController;
use App\Http\Controllers\API\SubscriptionAPIController;
use App\Http\Controllers\API\CustomerSubscriptionPortalController;
use App\Http\Controllers\API\PurchaseReturnAPIController;
use App\Http\Controllers\API\ExpenseCategoryAPIController;
use App\Http\Controllers\API\ProductCategoryAPIController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

//Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//    return $request->user();
//});

Route::get('languages', [LanguageAPIController::class, 'index']);

Route::middleware(['auth:sanctum', 'verified', 'active_user'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);

    // Global In-App Notification Center & Preferences (strictly scoped to auth user & tenant)
    Route::get('notifications', [\App\Http\Controllers\API\NotificationAPIController::class, 'index']);
    Route::get('notifications/unread-count', [\App\Http\Controllers\API\NotificationAPIController::class, 'unreadCount']);
    Route::patch('notifications/{id}/read', [\App\Http\Controllers\API\NotificationAPIController::class, 'markAsRead'])->whereNumber('id');
    Route::post('notifications/mark-all-read', [\App\Http\Controllers\API\NotificationAPIController::class, 'markAllRead']);
    Route::delete('notifications/{id}', [\App\Http\Controllers\API\NotificationAPIController::class, 'destroy'])->whereNumber('id');
    Route::delete('notifications', [\App\Http\Controllers\API\NotificationAPIController::class, 'clearAll']);
    Route::get('notification-preferences', [\App\Http\Controllers\API\NotificationAPIController::class, 'getPreferences']);
    Route::put('notification-preferences', [\App\Http\Controllers\API\NotificationAPIController::class, 'updatePreferences']);
    Route::middleware('subscription_owner')->group(function () {
        Route::get('subscriptions', [SubscriptionAPIController::class, 'index']);
        Route::get('subscriptions/{subscription}/attachment', [SubscriptionAPIController::class, 'downloadAttachment'])->name('subscription.attachment');
        Route::get('plans', [SubscriptionAPIController::class, 'getPlans']);
        Route::get('current-plan', [SubscriptionAPIController::class, 'getCurrentPlan']);
        Route::get('compare/{plan}', [SubscriptionAPIController::class, 'getComparePlans']);
        Route::get('subscription/payment-methods', [SubscriptionAPIController::class, 'getPaymentMethods']);
        Route::post('subscription', [SubscriptionAPIController::class, 'createSubscription']);
        Route::post('stripe/generate-session', [StripePaymentController::class, 'generateSession'])->name('stripe-generate-session');
        Route::post('paypal/generate-session', [PaypalPaymentController::class, 'generateSession'])->name('paypal-generate-session');
        Route::post('razorpay/generate-session', [RazorpayPaymentController::class, 'generateSession'])->name('razorpay-generate-session');
        Route::post('paystack/generate-session', [PaystackPaymentController::class, 'generateSession'])->name('paystack-generate-session');
    });

    // ─── Phase 4: Customer Subscription Portal ───────────────────────────────
    Route::prefix('account')->middleware('subscription_owner')->group(function () {
        Route::get('subscription', [CustomerSubscriptionPortalController::class, 'currentSubscription']);
        Route::get('subscription/usage', [CustomerSubscriptionPortalController::class, 'usageMetrics']);
        Route::get('subscription/plans', [CustomerSubscriptionPortalController::class, 'publicPlanCatalog']);
        Route::post('subscription/validate-offer', [CustomerSubscriptionPortalController::class, 'validateOffer']);
        Route::post('subscription/redeem-offer', [CustomerSubscriptionPortalController::class, 'redeemOffer']);
        Route::get('subscription/trial-options', [CustomerSubscriptionPortalController::class, 'trialOptions']);
        Route::post('subscription/start-trial', [CustomerSubscriptionPortalController::class, 'startTrial']);
        Route::get('subscription/history', [CustomerSubscriptionPortalController::class, 'subscriptionHistory']);
        Route::get('subscription/payments', [CustomerSubscriptionPortalController::class, 'paymentHistory']);
    });
    // ─────────────────────────────────────────────────────────────────────────

    Route::middleware(['check_subscription'])->group(function () {
        Route::middleware('active_role')->group(function () {
            Route::resource('stores', StoreAPIController::class);
            Route::post('change-store/{store}', [StoreAPIController::class, 'changeStore']);
            Route::post('change-status/{store}', [StoreAPIController::class, 'changeStatus']);
        });

        // Store-wise Backup & Restore (Store Admin / Super Admin only)
        Route::middleware('role:superadmin|admin')->group(function () {
            Route::get('store-backups', [StoreBackupController::class, 'index'])->name('store-backups.index');
            Route::post('store-backups', [StoreBackupController::class, 'store'])->name('store-backups.store');
            Route::get('store-backups/{backup}/download', [StoreBackupController::class, 'download'])->name('store-backups.download');
            Route::post('store-backups/dry-run', [StoreBackupController::class, 'dryRun'])->name('store-backups.dry-run');
            Route::post('store-backups/restore', [StoreBackupController::class, 'restore'])->name('store-backups.restore');
            Route::get('store-backups/audits', [StoreBackupController::class, 'audits'])->name('store-backups.audits');
            Route::delete('store-backups/{backup}', [StoreBackupController::class, 'destroy'])->name('store-backups.destroy');
        });

        // Brands (P0-C: granular CRUD permissions)
        Route::middleware('permission:view_brands|manage_brands|view_products|manage_products|view_pos_screen|manage_pos_screen|view_purchase|create_purchase|edit_purchase|manage_purchase|view_sale|manage_sale|view_operational_reports|manage_reports')->group(function () {
            Route::get('/brands', [BrandAPIController::class, 'index']);
        });
        Route::middleware(['permission:view_brands|manage_brands', 'plan_feature:inventory_management'])->group(function () {
            Route::get('/brands/{id}', [BrandAPIController::class, 'show'])->name('brands.show');
        });
        Route::middleware(['permission:create_brands|manage_brands', 'plan_feature:inventory_management'])->group(function () {
            Route::post('/brands', [BrandAPIController::class, 'store']);
        });
        Route::middleware(['permission:edit_brands|manage_brands', 'plan_feature:inventory_management'])->group(function () {
            Route::post('/brands/{id}', [BrandAPIController::class, 'update']);
            Route::put('/brands/{id}', [BrandAPIController::class, 'update']);
            Route::patch('/brands/{id}', [BrandAPIController::class, 'update']);
        });
        Route::middleware(['permission:delete_brands|manage_brands', 'plan_feature:inventory_management'])->group(function () {
            Route::delete('/brands/{brand}', [BrandAPIController::class, 'destroy']);
        });

        //Dashboard (P0-C: view_dashboard separated from profit metrics)
        Route::middleware('permission:view_dashboard|manage_dashboard')->group(function () {
            Route::get('today-sales-purchases-count', [DashboardAPIController::class, 'getPurchaseSalesCounts']);
            Route::get('all-sales-purchases-count', [DashboardAPIController::class, 'getAllPurchaseSalesCounts']);
            Route::get('recent-sales', [DashboardAPIController::class, 'getRecentSales']);
            Route::get('top-selling-products', [DashboardAPIController::class, 'getTopSellingProducts']);
            Route::get('week-selling-purchases', [DashboardAPIController::class, 'getWeekSalePurchases']);
            Route::get('yearly-top-selling', [DashboardAPIController::class, 'getYearlyTopSelling']);
            Route::get('top-customers', [DashboardAPIController::class, 'getTopCustomer']);
            Route::get('stock-alerts', [DashboardAPIController::class, 'stockAlerts']);
        });
        Route::middleware('role_or_permission:superadmin|admin|view_profit_loss_reports|manage_reports')->group(function () {
            Route::get('dashboard-profitability-chart', [DashboardAPIController::class, 'getProfitabilityChart']);
        });

        // Store Dashboard & Customization
        Route::middleware('role_or_permission:superadmin|view_dashboard|manage_dashboard|manage_setting')->group(function () {
            Route::get('dashboard-store-config', [StoreDashboardController::class, 'getDashboardConfig']);
            Route::get('dashboard-customization', [StoreDashboardController::class, 'getCustomizationData']);
        });
        Route::middleware('role_or_permission:superadmin|manage_dashboard|manage_setting')->group(function () {
            Route::post('dashboard-customization/banner', [StoreDashboardController::class, 'saveBanner']);
            Route::post('dashboard-customization/categories', [StoreDashboardController::class, 'storeCategory']);
            Route::post('dashboard-customization/categories/{id}', [StoreDashboardController::class, 'updateCategory']);
            Route::delete('dashboard-customization/categories/{id}', [StoreDashboardController::class, 'deleteCategory']);
            Route::post('dashboard-customization/categories/{id}/toggle-status', [StoreDashboardController::class, 'toggleCategoryStatus']);
            Route::post('dashboard-customization/categories/reorder', [StoreDashboardController::class, 'reorderCategories']);
        });

        // Personal User Dashboard Preferences (strictly scoped to Auth::user())
        Route::middleware('active_role')->group(function () {
            Route::get('dashboard-preferences', [DashboardPreferenceController::class, 'show']);
            Route::put('dashboard-preferences', [DashboardPreferenceController::class, 'update']);
            Route::patch('dashboard-preferences/session-state', [DashboardPreferenceController::class, 'updateRememberedState']);
            Route::post('dashboard-preferences/reset', [DashboardPreferenceController::class, 'reset']);
        });
        // get all permission (restricted to active users with role management access)
        Route::middleware(['active_role', 'role_or_permission:superadmin|admin|view_roles|create_roles|edit_roles|manage_roles'])->group(function () {
            Route::get('/permissions', [PermissionController::class, 'getPermissions'])->name('get-permissions');
        });

        // roles route (fine-grained backend permission & plan_feature enforcement)
        Route::middleware('permission:create_users|edit_users|manage_users')->group(function () {
            Route::get('roles/assignable', [RoleAPIController::class, 'assignable']);
        });
        Route::middleware(['permission:create_roles|manage_roles', 'plan_feature:roles_permission'])->group(function () {
            Route::post('roles', [RoleAPIController::class, 'store']);
            Route::post('roles/{role}/clone', [RoleAPIController::class, 'clone']);
        });
        Route::middleware(['permission:view_roles|manage_roles|create_users|edit_users|manage_users', 'plan_feature:roles_permission'])->group(function () {
            Route::get('roles', [RoleAPIController::class, 'index']);
        });
        Route::middleware(['permission:view_roles|manage_roles', 'plan_feature:roles_permission'])->group(function () {
            Route::get('roles/{role}', [RoleAPIController::class, 'show'])->name('roles.show');
        });
        Route::middleware(['permission:edit_roles|manage_roles', 'plan_feature:roles_permission'])->group(function () {
            Route::put('roles/{role}', [RoleAPIController::class, 'update']);
            Route::patch('roles/{role}', [RoleAPIController::class, 'update']);
        });
        Route::middleware(['permission:delete_roles|manage_roles', 'plan_feature:roles_permission'])->group(function () {
            Route::delete('roles/{role}', [RoleAPIController::class, 'destroy']);
        });

        // product category route (P0-C: granular CRUD permissions + plan_feature:inventory_management)
        Route::middleware('permission:view_product_categories|manage_product_categories|view_products|manage_products|view_pos_screen|manage_pos_screen|view_purchase|create_purchase|edit_purchase|manage_purchase|view_sale|manage_sale|view_operational_reports|manage_reports')->group(function () {
            Route::get('product-categories', [ProductCategoryAPIController::class, 'index']);
        });
        Route::middleware(['permission:view_product_categories|manage_product_categories', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('product-categories', ProductCategoryAPIController::class)->only(['show']);
        });
        Route::middleware(['permission:create_product_categories|manage_product_categories', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('product-categories', ProductCategoryAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_product_categories|manage_product_categories', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('product-categories', ProductCategoryAPIController::class)->only(['edit', 'update']);
            Route::post(
                'product-categories/{product_category}',
                [ProductCategoryAPIController::class, 'update']
            )->name('product-category');
        });
        Route::middleware(['permission:delete_product_categories|manage_product_categories', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('product-categories', ProductCategoryAPIController::class)->only(['destroy']);
        });
        Route::middleware('permission:create_products|edit_products|manage_products')->group(function () {
            Route::post('products/generate-barcode', [ProductAPIController::class, 'generateStandaloneBarcode']);
            Route::post('products/{product}/ensure-barcode', [ProductAPIController::class, 'ensureBarcode']);
        });
        Route::middleware('active_role')->group(function () {
            Route::get('currencies', [CurrencyAPIController::class, 'index']);
        });

        // warehouses route (B2-01: plan_feature:inventory_management)
        Route::middleware(['permission:view_warehouses|manage_warehouses|view_operational_reports|manage_reports|manage_products|manage_purchase|manage_sale|view_pos_screen|manage_pos_screen|manage_transfers|manage_adjustments|manage_quotations', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('warehouses', WarehouseAPIController::class)->only(['index', 'show']);
            Route::get('warehouse-details/{id}', [WarehouseAPIController::class, 'warehouseDetails']);
            Route::get('warehouse-overview/{id}', [WarehouseAPIController::class, 'warehouseOverview']);
        });
        Route::middleware(['permission:create_warehouses|manage_warehouses', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('warehouses', WarehouseAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_warehouses|manage_warehouses', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('warehouses', WarehouseAPIController::class)->only(['edit', 'update']);
            Route::post('warehouses/{id}/toggle-status', [WarehouseAPIController::class, 'toggleStatus']);
        });
        Route::middleware(['permission:delete_warehouses|manage_warehouses', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('warehouses', WarehouseAPIController::class)->only(['destroy']);
        });

        // units route (B2-01: plan_feature:inventory_management, B5-06 & B5-07)
        Route::middleware(['permission:view_units|manage_units|manage_products|manage_purchase|manage_sale', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('units', UnitAPIController::class)->only(['index', 'show']);
            Route::resource('base-units', BaseUnitAPIController::class)->only(['index', 'show']);
        });
        Route::middleware(['permission:create_units|manage_units', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('units', UnitAPIController::class)->only(['store']);
            Route::resource('base-units', BaseUnitAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_units|manage_units', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('units', UnitAPIController::class)->only(['edit', 'update']);
            Route::resource('base-units', BaseUnitAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_units|manage_units', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('units', UnitAPIController::class)->only(['destroy']);
            Route::resource('base-units', BaseUnitAPIController::class)->only(['destroy']);
        });
        Route::middleware(['active_role', 'permission:view_units|manage_units|view_products|create_products|edit_products|manage_products|view_purchase|create_purchase|edit_purchase|manage_purchase|view_sale|create_sale|edit_sale|manage_sale|view_pos_screen|manage_pos_screen|view_quotations|create_quotations|edit_quotations|manage_quotations|view_transfers|manage_transfers|view_adjustments|manage_adjustments|view_operational_reports|manage_reports'])->group(function () {
            Route::get('units', [UnitAPIController::class, 'index']);
        });

        // products route (B2-01: plan_feature:inventory_management on inventory management mutations, B5-06)
        Route::middleware(['permission:create_products|manage_products', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('products', ProductAPIController::class)->only(['store']);
            Route::resource('main-products', MainProductAPIController::class)->only(['store']);
            Route::post('main-products/{mainProduct}/variations', [ProductAPIController::class, 'addVariation']);
            Route::post('main-products/{mainProduct}/variations/bulk', [ProductAPIController::class, 'bulkAddVariations']);
            Route::post('import-products', [ProductAPIController::class, 'importProducts']);
            Route::get('import-products/active', [ProductAPIController::class, 'getActiveImport']);
            Route::get('import-products/history', [ProductAPIController::class, 'getImportHistory']);
            Route::get('import-products/{id}/status', [ProductAPIController::class, 'getImportStatus']);
            Route::post('import-products/{id}/cancel', [ProductAPIController::class, 'cancelImport']);
            Route::get('import-products/{id}/errors', [ProductAPIController::class, 'getImportErrors']);
            Route::get('import-products/{id}/export-errors', [ProductAPIController::class, 'exportFailedRowsCsv']);
            Route::post('warehouse-stock-import/preview', [ProductAPIController::class, 'previewWarehouseStockImport']);
        });
        Route::middleware(['permission:edit_products|manage_products', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('products', ProductAPIController::class)->only(['edit', 'update']);
            Route::resource('main-products', MainProductAPIController::class)->only(['edit', 'update']);
            Route::get('main-products/{mainProduct}/conversion-preview', [ProductAPIController::class, 'conversionPreview']);
            Route::post('main-products/{mainProduct}/convert-to-variable', [ProductAPIController::class, 'convertToVariable']);
            Route::post('products/bulk-variation-status', [ProductAPIController::class, 'bulkVariationStatus']);
            Route::post('products/{product}/variation', [ProductAPIController::class, 'updateVariation']);
            Route::patch('products/{product}/archive', [ProductAPIController::class, 'toggleVariationArchive']);
            Route::post('products/{product}', [ProductAPIController::class, 'update']);
            Route::patch('products/{product}/quick-prices', [ProductAPIController::class, 'quickUpdatePrices']);
            Route::post('main-products/{product}', [MainProductAPIController::class, 'update']);
            Route::delete('products-image-delete/{mediaId}', [ProductAPIController::class, 'productImageDelete'])->name('products-image-delete');
        });
        Route::middleware(['permission:delete_products', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('products', ProductAPIController::class)->only(['destroy']);
            Route::resource('main-products', MainProductAPIController::class)->only(['destroy']);
        });
        Route::middleware(['permission:export_custom_reports|manage_products|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::get('products-export-excel/{id?}', [ProductAPIController::class, 'getProductExportExcel'])->name('products-export-excel');
        });
        Route::middleware('permission:view_products|manage_products|view_pos_screen|manage_pos_screen|manage_sale|view_purchase|create_purchase|edit_purchase|manage_purchase|manage_quotations|manage_transfers|manage_adjustments|view_operational_reports|manage_reports')->group(function () {
            Route::get('products/by-barcode', [ProductAPIController::class, 'findByBarcode']);
            Route::get('products', [ProductAPIController::class, 'index']);
            Route::get('products/{product}', [ProductAPIController::class, 'show'])->name('products.show');
            Route::get('main-products', [MainProductAPIController::class, 'index']);
            Route::get('main-products/{main_product}', [MainProductAPIController::class, 'show'])->name('main-products.show');
            Route::get('get-all-products', [ProductAPIController::class, 'getAllProducts']);
        });

        // Variations (P0-C: granular CRUD permissions)
        Route::middleware('permission:view_variations|manage_variations|view_products|manage_products|create_products|edit_products|view_pos_screen|manage_pos_screen')->group(function () {
            Route::get('variations', [VariationAPIController::class, 'index']);
        });
        Route::middleware(['permission:view_variations|manage_variations', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('variations', VariationAPIController::class)->only(['show']);
        });
        Route::middleware(['permission:create_variations|manage_variations', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('variations', VariationAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_variations|manage_variations', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('variations', VariationAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_variations|manage_variations', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('variations', VariationAPIController::class)->only(['destroy']);
        });

        Route::middleware(['permission:view_transfers|manage_transfers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('transfers', TransferAPIController::class)->only(['index', 'show']);
        });
        Route::middleware(['permission:create_transfers|manage_transfers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('transfers', TransferAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_transfers|manage_transfers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('transfers', TransferAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_transfers|manage_transfers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('transfers', TransferAPIController::class)->only(['destroy']);
        });

        Route::middleware(['permission:manage_customers', 'plan_feature:pos_management'])->group(function () {
            Route::post('import-customers', [CustomerAPIController::class, 'importCustomers']);
        });

        // customers route (P0-C: granular CRUD permissions + plan_feature:pos_management)
        Route::middleware(['permission:view_customers|manage_customers|view_pos_screen|manage_pos_screen|view_sale|create_sale|edit_sale|manage_sale|view_quotations|manage_quotations|view_sale_return|create_sale_return|edit_sale_return|manage_sale_return|view_customer_supplier_reports|manage_reports|manage_setting', 'plan_feature:pos_management'])->group(function () {
            Route::get('customers', [CustomerAPIController::class, 'index'])->name('customers.index');
        });
        Route::middleware(['permission:view_customers|manage_customers', 'plan_feature:pos_management'])->group(function () {
            Route::resource('customers', CustomerAPIController::class)->only(['show']);
        });
        Route::middleware(['permission:create_customers|manage_customers', 'plan_feature:pos_management'])->group(function () {
            Route::resource('customers', CustomerAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_customers|manage_customers', 'plan_feature:pos_management'])->group(function () {
            Route::resource('customers', CustomerAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_customers|manage_customers', 'plan_feature:pos_management'])->group(function () {
            Route::resource('customers', CustomerAPIController::class)->only(['destroy']);
        });


        // Users routes (P0-C: removed manage_reports bypass)
        Route::middleware('permission:view_users|manage_users')->group(function () {
            Route::get('users', [UserAPIController::class, 'index']);
            Route::get('users/{user}', [UserAPIController::class, 'show'])->name('users.show');
        });
        Route::middleware('permission:create_users|manage_users')->group(function () {
            Route::post('users', [UserAPIController::class, 'store']);
        });
        Route::middleware('permission:edit_users|manage_users')->group(function () {
            Route::put('users/{user}', [UserAPIController::class, 'update']);
            Route::patch('users/{user}', [UserAPIController::class, 'update']);
            Route::post('users/{user}', [UserAPIController::class, 'update']);
            Route::post('users/status/{user_id}', [UserAPIController::class, 'statusUpdate']);
            Route::post('/change-user-password', [UserAPIController::class, 'changeUserPassword']);
        });
        Route::middleware('permission:delete_users|manage_users')->group(function () {
            Route::delete('users/{user}', [UserAPIController::class, 'destroy']);
        });
        // update user profile (active role required so roleless accounts cannot access workspace/store profile metadata)
        Route::middleware('active_role')->group(function () {
            Route::get('edit-profile', [UserAPIController::class, 'editProfile'])->name('edit-profile');
        });
        Route::post('update-profile', [UserAPIController::class, 'updateProfile'])->name('update-profile');
        Route::patch('/change-password', [UserAPIController::class, 'changePassword'])->name('user.changePassword');

        //suppliers route (B5-06, H2-B: plan_feature:inventory_management)
        Route::middleware(['permission:view_suppliers|manage_suppliers|view_purchase|create_purchase|edit_purchase|manage_purchase|view_purchase_return|create_purchase_return|edit_purchase_return|manage_purchase_return|create_products|edit_products|manage_products|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::get('suppliers', [SupplierAPIController::class, 'index'])->name('suppliers.index');
        });
        Route::middleware(['permission:view_suppliers|manage_suppliers|manage_purchase|manage_purchase_return|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('suppliers', SupplierAPIController::class)->only(['show']);
        });
        Route::middleware(['permission:view_suppliers|manage_suppliers|view_purchase|manage_purchase|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::get('suppliers/{supplier}/ledger', [SupplierAPIController::class, 'ledger']);
        });
        Route::middleware(['permission:create_suppliers|manage_suppliers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('suppliers', SupplierAPIController::class)->only(['store']);
            Route::post('import-suppliers', [SupplierAPIController::class, 'importSuppliers']);
        });
        Route::middleware(['permission:edit_suppliers|manage_suppliers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('suppliers', SupplierAPIController::class)->only(['edit', 'update']);
            Route::put('suppliers/{supplier}/opening-balance', [SupplierAPIController::class, 'updateOpeningBalance']);
        });
        Route::middleware(['permission:delete_suppliers|manage_suppliers', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('suppliers', SupplierAPIController::class)->only(['destroy']);
        });
        Route::middleware(['permission:create_purchase|edit_purchase|manage_purchase', 'plan_feature:inventory_management'])->group(function () {
            Route::post('suppliers/{supplier}/payments', [SupplierAPIController::class, 'recordPayment']);
            Route::post('suppliers/{supplier}/apply-credit', [SupplierAPIController::class, 'applyCredit']);
            Route::post('purchase-payments/{payment}/reverse', [SupplierAPIController::class, 'reversePayment']);
            Route::post('purchase-payment-allocations/{allocation}/reverse', [SupplierAPIController::class, 'reverseAllocation']);
        });

        //sale (P0-C: removed manage_pos_screen from edit/delete payments; view_pos_screen allowed for checkout & own sales)
        Route::middleware(['permission:create_sale|manage_sale|view_pos_screen|manage_pos_screen', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales', SaleAPIController::class)->only(['store']);
            Route::post('sales/{sale}/capture-payment', [SalesPaymentAPIController::class, 'createSalePayment']);
        });
        Route::middleware(['permission:edit_sale|manage_sale', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales', SaleAPIController::class)->only(['edit', 'update']);
            Route::post('sales/{salesPayment}/payment', [SalesPaymentAPIController::class, 'updateSalePayment']);
            Route::delete('sales/{id}/payment', [SalesPaymentAPIController::class, 'deletePayment']);
        });
        Route::middleware(['permission:delete_sale|manage_sale', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales', SaleAPIController::class)->only(['destroy']);
        });
        Route::middleware(['permission:view_sale|manage_sale|view_pos_screen|manage_pos_screen|view_sales_reports|manage_reports', 'plan_feature:pos_management'])->group(function () {
            Route::get('sales', [SaleAPIController::class, 'index']);
            Route::get('sales/{sale}', [SaleAPIController::class, 'show'])->name('sales.show');
            Route::get('sale-pdf-download/{sale}', [SaleAPIController::class, 'pdfDownload'])->name('sale-pdf-download');
            Route::get('sale-info/{sale}', [SaleAPIController::class, 'saleInfo'])->name('sale-info');
            Route::get('sales/{sale}/payments', [SalesPaymentAPIController::class, 'getAllPayments']);
        });
        Route::post('documents/pdf', [UniversalDocumentController::class, 'generatePdf'])->name('documents.pdf');
        Route::middleware(['permission:export_custom_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::post('reports/preview', [UniversalReportController::class, 'preview'])->name('reports.preview');
            Route::post('reports/export', [UniversalReportController::class, 'export'])->name('reports.export');
            Route::get('reports/templates', [UniversalReportController::class, 'listTemplates'])->name('reports.templates.index');
            Route::post('reports/templates', [UniversalReportController::class, 'saveTemplate'])->name('reports.templates.store');
            Route::put('reports/templates/{id}', [UniversalReportController::class, 'updateTemplate'])->name('reports.templates.update');
            Route::delete('reports/templates/{id}', [UniversalReportController::class, 'deleteTemplate'])->name('reports.templates.destroy');
        });

        Route::middleware(['permission:view_pos_screen|manage_pos_screen|view_sale|manage_sale', 'plan_feature:pos_management'])->group(function () {
            Route::resource('holds', HoldAPIController::class)->only(['index', 'show']);
        });
        Route::middleware(['permission:view_pos_screen|manage_pos_screen|manage_sale', 'plan_feature:pos_management'])->group(function () {
            Route::resource('holds', HoldAPIController::class)->only(['store', 'edit', 'update', 'destroy']);
        });

        // Quotation (P0-C: granular CRUD permissions + plan_feature:pos_management)
        Route::middleware(['permission:view_quotations|manage_quotations|view_operational_reports|view_sales_reports|manage_reports', 'plan_feature:pos_management'])->group(function () {
            Route::get('quotations', [QuotationAPIController::class, 'index']);
            Route::get('quotations/{quotation}', [QuotationAPIController::class, 'show'])->name('quotations.show');
            Route::get('quotation-info/{quotation}', [QuotationAPIController::class, 'quotationInfo']);
            Route::get('quotation-pdf-download/{quotation}', [QuotationAPIController::class, 'pdfDownload']);
        });
        Route::middleware(['permission:create_quotations|manage_quotations', 'plan_feature:pos_management'])->group(function () {
            Route::resource('quotations', QuotationAPIController::class)->only(['create', 'store']);
        });
        Route::middleware(['permission:edit_quotations|manage_quotations', 'plan_feature:pos_management'])->group(function () {
            Route::resource('quotations', QuotationAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_quotations|manage_quotations', 'plan_feature:pos_management'])->group(function () {
            Route::resource('quotations', QuotationAPIController::class)->only(['destroy']);
        });

        Route::middleware(['permission:edit_email_templates|manage_email_templates', 'plan_feature:emails_support'])->group(function () {
            Route::resource('mail-templates', MailTemplateAPIController::class);
            Route::post('mail-template-status/{id}', [MailTemplateAPIController::class, 'changeActiveStatus']);
        });

        Route::middleware(['permission:edit_sms_templates|manage_sms_templates', 'plan_feature:sms_support'])->group(function () {
            Route::resource('sms-templates', SmsTemplateAPIController::class);
            Route::post('sms-template-status/{id}', [SmsTemplateAPIController::class, 'changeActiveStatus']);
        });

        //sale return (C1.2: manage_reports is strictly read-only, B5-06, H2-B: plan_feature:pos_management)
        Route::middleware(['permission:view_sale_return|manage_sale_return|manage_reports', 'plan_feature:pos_management'])->group(function () {
            Route::get('sales-return', [SaleReturnAPIController::class, 'index']);
            Route::get('sales-return/{sales_return}', [SaleReturnAPIController::class, 'show'])->name('sales-return.show');
            Route::get(
                'sale-return-info/{sales_return}',
                [SaleReturnAPIController::class, 'saleReturnInfo']
            )->name('sale-return-info');
            Route::get(
                'sale-return-pdf-download/{sale_return}',
                [SaleReturnAPIController::class, 'pdfDownload']
            )->name('sale-return-pdf-download');
        });
        Route::middleware(['permission:create_sale_return|manage_sale_return', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales-return', SaleReturnAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_sale_return|manage_sale_return', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales-return', SaleReturnAPIController::class)->only(['edit', 'update']);
            Route::get('sales-return/paid/{id}', [SaleReturnAPIController::class, 'markAsPaid']);
            Route::get('sales-return-edit/{id}', [SaleReturnAPIController::class, 'editBySale']);
        });
        Route::middleware(['permission:delete_sale_return|manage_sale_return', 'plan_feature:pos_management'])->group(function () {
            Route::resource('sales-return', SaleReturnAPIController::class)->only(['destroy']);
        });

        // expense category route (P0-C: granular CRUD permissions)
        Route::middleware('permission:view_expense_categories|manage_expense_categories|view_expenses|create_expenses|edit_expenses|manage_expenses')->group(function () {
            Route::resource('expense-categories', ExpenseCategoryAPIController::class)->only(['index', 'show']);
        });
        Route::middleware('permission:create_expense_categories|manage_expense_categories')->group(function () {
            Route::resource('expense-categories', ExpenseCategoryAPIController::class)->only(['store']);
        });
        Route::middleware('permission:edit_expense_categories|manage_expense_categories')->group(function () {
            Route::resource('expense-categories', ExpenseCategoryAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware('permission:delete_expense_categories|manage_expense_categories')->group(function () {
            Route::resource('expense-categories', ExpenseCategoryAPIController::class)->only(['destroy']);
        });

        // expense route (Decision 2B exact HTTP method split)
        Route::middleware('permission:view_expenses|manage_expenses|view_operational_reports|manage_reports')->group(function () {
            Route::get('expenses', [ExpenseAPIController::class, 'index']);
            Route::get('expenses/{expense}', [ExpenseAPIController::class, 'show'])->name('expenses.show');
        });
        Route::middleware('permission:create_expenses|manage_expenses')->group(function () {
            Route::resource('expenses', ExpenseAPIController::class)->only(['store']);
        });
        Route::middleware('permission:edit_expenses|manage_expenses')->group(function () {
            Route::resource('expenses', ExpenseAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware('permission:delete_expenses|manage_expenses')->group(function () {
            Route::resource('expenses', ExpenseAPIController::class)->only(['destroy']);
        });

        // recurring expenses routes
        Route::middleware('permission:view_expenses|create_expenses|edit_expenses|manage_expenses|view_operational_reports|manage_reports')->group(function () {
            Route::get('recurring-expenses', [RecurringExpenseAPIController::class, 'index']);
            Route::get('recurring-expenses/options', [RecurringExpenseAPIController::class, 'options']);
            Route::get('recurring-expenses/history', [RecurringExpenseAPIController::class, 'history']);
            Route::get('recurring-expenses/failures', [RecurringExpenseAPIController::class, 'failures']);
            Route::get('recurring-expenses/{id}', [RecurringExpenseAPIController::class, 'show'])->whereNumber('id');
        });
        Route::middleware('permission:create_expenses|manage_expenses')->group(function () {
            Route::post('recurring-expenses', [RecurringExpenseAPIController::class, 'store']);
        });
        Route::middleware('permission:edit_expenses|manage_expenses')->group(function () {
            Route::put('recurring-expenses/{id}', [RecurringExpenseAPIController::class, 'update'])->whereNumber('id');
            Route::patch('recurring-expenses/{id}', [RecurringExpenseAPIController::class, 'update'])->whereNumber('id');
            Route::post('recurring-expenses/{id}/pause', [RecurringExpenseAPIController::class, 'pause'])->whereNumber('id');
            Route::post('recurring-expenses/{id}/resume', [RecurringExpenseAPIController::class, 'resume'])->whereNumber('id');
            Route::post('recurring-expenses/{id}/cancel', [RecurringExpenseAPIController::class, 'cancel'])->whereNumber('id');
            Route::post('recurring-expenses/occurrences/{id}/retry', [RecurringExpenseAPIController::class, 'retryOccurrence'])->whereNumber('id');
        });

        //setting route
        Route::middleware(['active_role', 'permission:manage_setting|view_products|create_products|edit_products|manage_products|view_purchase|create_purchase|edit_purchase|manage_purchase|view_sale|create_sale|edit_sale|manage_sale|view_pos_screen|manage_pos_screen|view_quotations|manage_quotations'])->group(function () {
            Route::get('taxes', [TaxesAPIController::class, 'index']);
        });
        Route::middleware('permission:manage_setting')->group(function () {
            Route::resource('taxes', TaxesAPIController::class)->except(['index']);
            Route::get('taxes/status-change/{tax}', [TaxesAPIController::class, 'changeStatus']);
            Route::resource('settings', SettingAPIController::class);
            Route::post('settings', [SettingAPIController::class, 'update']);
            Route::get('states/{id}', [SettingAPIController::class, 'getStates']);
            Route::post('receipt-settings/update', [SettingAPIController::class, 'updateReceiptSetting']);
            Route::get('cache-clear', [SettingAPIController::class, 'clearCache'])->name('cache-clear');

            // B2-02: POS & Dual-Screen settings require plan_feature:pos_management
            Route::middleware('plan_feature:pos_management')->group(function () {
                Route::get('pos-settings', [SettingAPIController::class, 'getPosSettings']);
                Route::post('pos-settings/update', [SettingAPIController::class, 'updatePosSettings']);
                Route::get('dual-screen-settings', [SettingAPIController::class, 'getDualScreenSettings']);
                Route::post('dual-screen-settings/update', [SettingAPIController::class, 'updateDualScreenSettings']);

                Route::middleware('active_role')->prefix('pos-display-order')->group(function () {
                    Route::get('categories', [PosDisplayOrderController::class, 'categories']);
                    Route::post('categories/reorder', [PosDisplayOrderController::class, 'reorderCategories']);
                    Route::post('categories/reset', [PosDisplayOrderController::class, 'resetCategories']);
                    Route::get('products', [PosDisplayOrderController::class, 'products']);
                    Route::post('products/reorder', [PosDisplayOrderController::class, 'reorderProducts']);
                    Route::post('products/reset', [PosDisplayOrderController::class, 'resetProducts']);
                });
            });
        });

        // Payment Methods management (Account Owner / Super Admin only; delegated staff cannot access via manage_setting)
        Route::middleware(['active_role', 'subscription_owner'])->group(function () {
            Route::resource('payment-methods', PaymentMethodAPIController::class)->except(['index']);
            Route::post('payment-methods/status-change/{payment_method}', [PaymentMethodAPIController::class, 'changeStatus']);
        });

        // Dynamic Form Field Settings (Super Admin or authorized Store Admin with manage_setting)
        Route::middleware('role_or_permission:superadmin|manage_setting')->group(function () {
            Route::get('form-field-settings/forms', [FormFieldSettingController::class, 'getForms']);
            Route::get('form-field-settings', [FormFieldSettingController::class, 'getConfiguration']);
            Route::post('form-field-settings', [FormFieldSettingController::class, 'saveConfiguration']);
            Route::post('form-field-settings/reset', [FormFieldSettingController::class, 'resetConfiguration']);
        });

        Route::middleware([
            'active_role',
            'role_or_permission:superadmin|admin|manage_setting|create_products|edit_products|view_products|manage_products|create_customers|edit_customers|view_customers|manage_customers|create_suppliers|edit_suppliers|view_suppliers|manage_suppliers|create_expenses|edit_expenses|manage_expenses|create_warehouses|edit_warehouses|manage_warehouses|view_pos_screen|manage_pos_screen|create_sale|edit_sale|manage_sale|create_purchase|edit_purchase|manage_purchase|create_quotations|edit_quotations|manage_quotations',
        ])->group(function () {
            Route::get('form-field-settings/config', [FormFieldSettingController::class, 'getConfiguration']);
        });

        Route::middleware(['active_role', 'permission:manage_setting|view_pos_screen|manage_pos_screen|view_sale|create_sale|edit_sale|manage_sale|view_purchase|create_purchase|edit_purchase|manage_purchase|manage_sale_return|manage_purchase_return|view_quotations|manage_quotations|view_suppliers|manage_suppliers|view_customers|manage_customers|view_sales_reports|view_operational_reports|view_customer_supplier_reports|manage_reports'])->group(function () {
            Route::get('payment-methods', [PaymentMethodAPIController::class, 'index']);
        });

        Route::middleware(['permission:edit_sms_apis|manage_sms_apis', 'plan_feature:sms_support'])->group(function () {
            Route::resource('sms-settings', SmsSettingAPIController::class);
            Route::post('sms-settings', [SmsSettingAPIController::class, 'update']);
        });

        Route::middleware(['active_role', 'role_or_permission:superadmin|admin|manage_setting|view_pos_screen|manage_pos_screen|view_sale|create_sale|edit_sale|manage_sale'])->group(function () {
            Route::get('settings', [SettingAPIController::class, 'index']);
        });

        //purchase routes (C1.2: manage_reports is strictly read-only, B5-06, H2-B: plan_feature:inventory_management)
        Route::middleware(['permission:view_purchase|manage_purchase|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::get('purchases', [PurchaseAPIController::class, 'index']);
            Route::get('purchases/{purchase}', [PurchaseAPIController::class, 'show'])->name('purchases.show');
            Route::get(
                'purchase-pdf-download/{purchase}',
                [PurchaseAPIController::class, 'pdfDownload']
            )->name('purchase-pdf-download');
            Route::get('purchase-info/{purchase}', [PurchaseAPIController::class, 'purchaseInfo'])->name('purchase-info');
        });
        Route::middleware(['permission:create_purchase|manage_purchase', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases', PurchaseAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_purchase|manage_purchase', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases', PurchaseAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_purchase|manage_purchase', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases', PurchaseAPIController::class)->only(['destroy']);
        });

        Route::middleware(['permission:view_adjustments|manage_adjustments', 'plan_feature:adjustments'])->group(function () {
            Route::resource('adjustments', AdjustmentAPIController::class)->only(['index', 'show']);
        });
        Route::middleware(['permission:create_adjustments|manage_adjustments', 'plan_feature:adjustments'])->group(function () {
            Route::resource('adjustments', AdjustmentAPIController::class)->only(['store']);
            Route::post('warehouse-stock-import/apply', [ProductAPIController::class, 'applyWarehouseStockImport']);
        });
        Route::middleware(['permission:edit_adjustments|manage_adjustments', 'plan_feature:adjustments'])->group(function () {
            Route::resource('adjustments', AdjustmentAPIController::class)->only(['edit', 'update']);
        });
        Route::middleware(['permission:delete_adjustments|manage_adjustments', 'plan_feature:adjustments'])->group(function () {
            Route::resource('adjustments', AdjustmentAPIController::class)->only(['destroy']);
        });

        //purchase return routes (C1.2: manage_reports is strictly read-only, B5-06, H2-B: plan_feature:inventory_management)
        Route::middleware(['permission:view_purchase_return|manage_purchase_return|manage_reports', 'plan_feature:inventory_management'])->group(function () {
            Route::get('purchases-return', [PurchaseReturnAPIController::class, 'index']);
            Route::get('purchases-return/{purchases_return}', [PurchaseReturnAPIController::class, 'show'])->name('purchases-return.show');
            Route::get(
                'purchase-return-info/{purchase_return}',
                [PurchaseReturnAPIController::class, 'purchaseReturnInfo']
            )->name('purchase-return-info');
            Route::get(
                'purchase-return-pdf-download/{purchase_return}',
                [PurchaseReturnAPIController::class, 'pdfDownload']
            )->name('purchase-return-pdf-download');
        });
        Route::middleware(['permission:create_purchase_return|manage_purchase_return', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases-return', PurchaseReturnAPIController::class)->only(['store']);
        });
        Route::middleware(['permission:edit_purchase_return|manage_purchase_return', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases-return', PurchaseReturnAPIController::class)->only(['edit', 'update']);
            Route::get('purchase-return-edit/{id}', [PurchaseReturnAPIController::class, 'editByPurchase']);
        });
        Route::middleware(['permission:delete_purchase_return|manage_purchase_return', 'plan_feature:inventory_management'])->group(function () {
            Route::resource('purchases-return', PurchaseReturnAPIController::class)->only(['destroy']);
        });

        //Language Change
        Route::post('change-language', [UserAPIController::class, 'updateLanguage']);

        // Reports (P0-C: granular report permissions; removed manage_dashboard and manage_pos_screen bypasses)
        Route::middleware(['permission:view_operational_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::get('warehouse-report', [WarehouseAPIController::class, 'warehouseReport'])->name('report-warehouse');
            Route::get('top-selling-product-report', [ReportAPIController::class, 'getSellingProductReport']);
            Route::get('product-stock-alerts/{warehouse_id?}', [ReportAPIController::class, 'stockAlerts']);
            Route::get('stock-report', [ManageStockAPIController::class, 'stockReport'])->name('report-stockReport');
            Route::get('stock-movements', [ManageStockAPIController::class, 'stockMovements'])->name('report-stockMovements');
            Route::get('get-product-count', [ReportAPIController::class, 'getProductQuantity']);
        });

        Route::middleware(['permission:view_sales_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::get('get-sale-product-report', [SaleAPIController::class, 'getSaleProductReport'])->name('report-get-sale-product-report');
            Route::get('get-sale-return-product-report', [SaleReturnAPIController::class, 'getSaleReturnProductReport']);
            Route::get('today-sales-overall-report', [ReportAPIController::class, 'getTodaySalesOverallReport']);
            Route::get('payment-report', [ReportAPIController::class, 'getPaymentReport']);
        });

        Route::middleware(['permission:view_profit_loss_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::get('profit-loss-report', [ReportAPIController::class, 'getProfitLossReport']);
        });

        Route::middleware(['permission:view_cost_margin_reports|manage_reports|manage_purchase', 'plan_feature:reports'])->group(function () {
            Route::get('get-purchase-product-report', [PurchaseAPIController::class, 'getPurchaseProductReport'])->name('report-get-purchase-product-report');
            Route::get('get-purchase-return-product-report', [PurchaseReturnAPIController::class, 'getPurchaseReturnProductReport']);
        });

        Route::middleware(['permission:view_stock_valuation_reports|manage_reports|manage_products|manage_purchase', 'plan_feature:reports'])->group(function () {
            Route::get('stock-valuation', [ManageStockAPIController::class, 'stockValuation'])->name('report-stockValuation');
        });

        Route::middleware(['permission:view_warehouse_valuation_reports|manage_reports|manage_products|manage_purchase', 'plan_feature:reports'])->group(function () {
            Route::get('warehouse-inventory-valuation', [WarehouseAPIController::class, 'inventoryValuation'])->name('report-warehouse-inventory-valuation');
        });

        Route::middleware(['permission:view_customer_supplier_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::get('supplier-report', [ReportAPIController::class, 'getSupplierReport']);
            Route::get('supplier-pdf-download/{supplier}', [SupplierAPIController::class, 'pdfDownload']);
            Route::get('supplier-purchases-report/{supplier_id}', [ReportAPIController::class, 'getSupplierPurchasesReport']);
            Route::get('supplier-purchases-return-report/{supplier_id}', [ReportAPIController::class, 'getSupplierPurchasesReturnReport']);
            Route::get('supplier-report-info/{supplier_id}', [ReportAPIController::class, 'getSupplierInfo']);
            Route::get('best-customers-report', [ReportAPIController::class, 'getBestCustomersReport']);
            Route::get('best-customers-pdf-download', [CustomerAPIController::class, 'bestCustomersPdfDownload']);
            Route::get('customer-report', [ReportAPIController::class, 'getCustomerReport']);
            Route::get('customer-payments-report/{customer}', [ReportAPIController::class, 'getCustomerPaymentsReport']);
            Route::get('customer-info/{customer}', [ReportAPIController::class, 'getCustomerInfo']);
            Route::get('customer-pdf-download/{customer}', [CustomerAPIController::class, 'pdfDownload']);
            Route::get('customer-sales-pdf-download/{customer}', [CustomerAPIController::class, 'customerSalesPdfDownload']);
            Route::get('customer-quotations-pdf-download/{customer}', [CustomerAPIController::class, 'customerQuotationsPdfDownload']);
            Route::get('customer-returns-pdf-download/{customer}', [CustomerAPIController::class, 'customerReturnsPdfDownload']);
            Route::get('customer-payments-pdf-download/{customer}', [CustomerAPIController::class, 'customerPaymentsPdfDownload']);
        });

        Route::middleware(['permission:export_custom_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::middleware(['permission:view_sales_reports|manage_reports'])->group(function () {
                Route::get('sales-report-excel', [ReportAPIController::class, 'getWarehouseSaleReportExcel'])->name('report-getSaleReportExcel');
                Route::get('payment-report-excel', [ReportAPIController::class, 'getPaymentReportExcel']);
                Route::get('sales-return-report-excel', [ReportAPIController::class, 'getWarehouseSaleReturnReportExcel'])->name('report-getSaleReturnReportExcel');
                Route::get('total-sale-report-excel', [ReportAPIController::class, 'getSalesReportExcel'])->name('report-getSalesReportExcel');
                Route::get('get-product-sale-report-excel', [ReportAPIController::class, 'getProductSaleReportExport']);
                Route::get('get-product-sale-return-report-excel', [ReportAPIController::class, 'getSaleReturnProductReportExport']);
            });

            Route::middleware(['permission:view_cost_margin_reports|manage_purchase|manage_reports'])->group(function () {
                Route::get('purchases-report-excel', [ReportAPIController::class, 'getWarehousePurchaseReportExcel']);
                Route::get('purchases-return-report-excel', [ReportAPIController::class, 'getWarehousePurchaseReturnReportExcel'])->name('report-getPurchaseReturnReportExcel');
                Route::get('total-purchase-report-excel', [ReportAPIController::class, 'getPurchaseReportExcel']);
                Route::get('get-product-purchase-report-excel', [ReportAPIController::class, 'getPurchaseProductReportExport']);
                Route::get('get-product-purchase-return-report-excel', [ReportAPIController::class, 'getPurchaseReturnProductReportExport']);
            });

            Route::middleware(['permission:view_operational_reports|manage_reports'])->group(function () {
                Route::get('top-selling-product-report-excel', [ReportAPIController::class, 'getSellingProductReportExcel']);
                Route::get('stock-report-excel', [ReportAPIController::class, 'stockReportExcel'])->name('report-stockReportExcel');
            });

            Route::middleware(['permission:view_operational_reports|manage_expenses|manage_reports'])->group(function () {
                Route::get('expense-report-excel', [ReportAPIController::class, 'getWarehouseExpenseReportExcel'])->name('report-getExpenseReportExcel');
            });

            // Phase 4B-4 Custom Data Export, Custom Report Builder, Templates & Schedules
            Route::get('custom-reports/modules', [CustomReportAPIController::class, 'modules']);
            Route::post('custom-reports/preview', [CustomReportAPIController::class, 'preview']);
            Route::post('custom-reports/export', [CustomReportAPIController::class, 'export']);
            Route::get('custom-reports/exports', [CustomReportAPIController::class, 'listExports']);
            Route::get('custom-reports/exports/{id}', [CustomReportAPIController::class, 'exportStatus']);
            Route::get('custom-reports/exports/{id}/download', [CustomReportAPIController::class, 'downloadExport']);
            Route::get('custom-reports/templates', [CustomReportAPIController::class, 'listTemplates']);
            Route::post('custom-reports/templates', [CustomReportAPIController::class, 'createTemplate']);
            Route::put('custom-reports/templates/{id}', [CustomReportAPIController::class, 'updateTemplate']);
            Route::post('custom-reports/templates/{id}/duplicate', [CustomReportAPIController::class, 'duplicateTemplate']);
            Route::delete('custom-reports/templates/{id}', [CustomReportAPIController::class, 'deleteTemplate']);
            Route::get('custom-reports/schedules', [CustomReportAPIController::class, 'listSchedules']);
            Route::post('custom-reports/schedules', [CustomReportAPIController::class, 'createSchedule']);
            Route::delete('custom-reports/schedules/{id}', [CustomReportAPIController::class, 'deleteSchedule']);
        });

        // Phase 4B-5 Unified Import Wizard API (gated via ImportModuleRegistry module permissions, never POS walk-in create_customers/view_pos_screen/manage_dashboard)
        Route::middleware(['permission:create_products|manage_products|manage_product_categories|manage_brands|manage_units|manage_customers|create_suppliers|manage_suppliers|create_warehouses|manage_warehouses|manage_adjustments|manage_transfers|create_purchase|manage_purchase|manage_purchase_return|manage_sale|manage_sale_return|manage_expenses|manage_reports'])->group(function () {
            Route::get('import-jobs/modules', [ImportJobAPIController::class, 'modules']);
            Route::get('import-jobs', [ImportJobAPIController::class, 'index']);
            Route::post('import-jobs', [ImportJobAPIController::class, 'store']);
            Route::post('import-jobs/{id}/preview', [ImportJobAPIController::class, 'preview']);
            Route::post('import-jobs/{id}/process', [ImportJobAPIController::class, 'process']);
            Route::get('import-jobs/{id}', [ImportJobAPIController::class, 'show']);
            Route::get('import-jobs/{id}/errors', [ImportJobAPIController::class, 'errors']);
            Route::get('import-jobs/{id}/failed-csv', [ImportJobAPIController::class, 'failedCsv']);
            Route::get('import-jobs/{id}/reconcile', [ImportJobAPIController::class, 'reconcile']);
            Route::post('import-jobs/{id}/rollback', [ImportJobAPIController::class, 'rollback']);
        });

        Route::get('config', [UserAPIController::class, 'config']);

        // Centralized Global Data Lifecycle & Transaction Correction Engine
        Route::middleware(['active_role', 'throttle:60,1'])->prefix('lifecycle')->group(function () {
            Route::get('approvals', [LifecycleController::class, 'approvals']);
            Route::post('approvals/{approvalRequestId}/approve', [LifecycleController::class, 'approve'])->whereNumber('approvalRequestId');
            Route::post('approvals/{approvalRequestId}/reject', [LifecycleController::class, 'reject'])->whereNumber('approvalRequestId');
            Route::get('audit-logs', [LifecycleController::class, 'auditLogs']);
            Route::get('{entity}/{id}/eligibility', [LifecycleController::class, 'eligibility']);
            Route::post('{entity}/{id}/archive', [LifecycleController::class, 'archive']);
            Route::post('{entity}/{id}/restore', [LifecycleController::class, 'restore']);
            Route::post('{entity}/{id}/void', [LifecycleController::class, 'void']);
            Route::post('{entity}/{id}/reverse', [LifecycleController::class, 'reverse']);
        });

        // POS Register routes (view_pos_screen allowed on own shift entry/close/details; register-report restricted to sales reports)
        Route::middleware(['permission:view_pos_screen|manage_pos_screen|manage_sale', 'plan_feature:pos_management'])->group(function () {
            Route::get('get-register-details/{user?}', [POSRegisterAPIController::class, 'getRegisterDetails']);
            Route::post('register-entry', [POSRegisterAPIController::class, 'entry']);
            Route::post('register-close', [POSRegisterAPIController::class, 'closeRegister']);
        });
        Route::middleware(['permission:view_sales_reports|manage_reports', 'plan_feature:reports'])->group(function () {
            Route::get('register-report', [POSRegisterAPIController::class, 'registerReport']);
        });

        // Phase A Cash Drawer & Denomination Foundation routes
        Route::middleware(['active_role', 'plan_feature:pos_management'])->group(function () {
            Route::middleware('permission:view_pos_screen|manage_pos_screen|manage_setting')->group(function () {
                Route::get('denominations', [DenominationAPIController::class, 'index']);
                Route::get('pos-terminals', [PosTerminalAPIController::class, 'index']);
                Route::get('cash-drawer/device-settings', [CashDrawerDeviceAPIController::class, 'index']);
            });

            Route::middleware('permission:manage_setting')->group(function () {
                Route::post('denominations', [DenominationAPIController::class, 'store']);
                Route::put('denominations/{id}', [DenominationAPIController::class, 'update']);
                Route::post('denominations/reset-defaults', [DenominationAPIController::class, 'resetDefaults']);
                Route::post('pos-terminals', [PosTerminalAPIController::class, 'store']);
                Route::put('pos-terminals/{id}', [PosTerminalAPIController::class, 'update']);
                Route::post('cash-drawer/device-settings', [CashDrawerDeviceAPIController::class, 'upsert']);
                Route::post('cash-drawer/device-settings/health', [CashDrawerDeviceAPIController::class, 'recordHealth']);
            });

            Route::middleware('permission:view_pos_screen|manage_pos_screen|manage_sale')->group(function () {
                Route::get('pos-shifts/current', [CashDrawerShiftAPIController::class, 'current']);
                Route::post('pos-shifts/open', [CashDrawerShiftAPIController::class, 'open']);
                Route::post('pos-shifts/{id}/close', [CashDrawerShiftAPIController::class, 'close']);
            });

            Route::middleware('permission:record_cash_drawer_in_out|manage_pos_screen')->group(function () {
                Route::post('pos-shifts/cash-movement', [CashDrawerShiftAPIController::class, 'recordMovement']);
            });

            Route::middleware('permission:open_cash_drawer_manual|manage_pos_screen|view_pos_screen')->group(function () {
                Route::post('cash-drawer/events', [CashDrawerShiftAPIController::class, 'recordEvent']);
            });

            Route::middleware('permission:approve_shift_reconciliation')->group(function () {
                Route::post('pos-shifts/{id}/reconcile', [CashDrawerShiftAPIController::class, 'reconcile']);
            });

            Route::middleware('permission:view_pos_screen|manage_pos_screen|manage_sale|view_all_pos_shifts|view_sales_reports|manage_reports')->group(function () {
                Route::get('pos-shifts', [CashDrawerShiftAPIController::class, 'index']);
                Route::get('pos-shifts/{id}', [CashDrawerShiftAPIController::class, 'show']);
                Route::get('cash-drawer/reports', [CashDrawerShiftAPIController::class, 'reports']);
            });
        });

        // Coupon Code Routes
        Route::middleware('permission:manage_sale|manage_pos_screen')->group(function () {
            Route::resource('coupon-codes', CouponCodeAPIController::class);
        });
        Route::get('front-setting', [SettingAPIController::class, 'getFrontSettingsValue'])->name('front-settings');
        Route::get('private-files/{path}', [SecureFileController::class, 'download'])->where('path', '.*')->name('private-files.download');

        // StockMate AI Copilot Routes (Tenant + Subscription + PlanFeature + User-Wise AI Policy + Rate-Limited)
        Route::middleware(['active_role', 'plan_feature:ai_copilot', 'ai_access'])
            ->prefix('ai')
            ->group(function () {
                Route::middleware('throttle:ai-chat')->group(function () {
                    Route::get('conversations', [CopilotConversationController::class, 'index']);
                    Route::post('conversations', [CopilotConversationController::class, 'store']);
                    Route::get('conversations/{uuid}', [CopilotConversationController::class, 'show']);
                    Route::delete('conversations/{uuid}', [CopilotConversationController::class, 'destroy']);
                    Route::post('conversations/{uuid}/messages', [CopilotConversationController::class, 'sendMessage']);
                    Route::post('conversations/{uuid}/stream', [CopilotConversationController::class, 'streamMessage']);
                    Route::post('messages/{aiMessage}/feedback', [CopilotConversationController::class, 'feedback'])->whereNumber('aiMessage');
                    Route::get('store-settings', [CopilotConversationController::class, 'getStoreSettings']);
                    Route::put('store-settings', [CopilotConversationController::class, 'updateStoreSettings']);

                    Route::middleware('role_or_permission:superadmin|admin|manage_users|edit_users|manage_roles|edit_roles|manage_setting')->group(function () {
                        Route::get('user-access', [\App\Http\Controllers\AI\AiUserAccessController::class, 'index']);
                        Route::put('user-access/{user}', [\App\Http\Controllers\AI\AiUserAccessController::class, 'update'])->whereNumber('user');
                    });

                    Route::get('actions', [CopilotActionController::class, 'index']);
                    Route::middleware('plan_feature:ai_actions')->group(function () {
                        Route::post('actions/{uuid}/confirm', [CopilotActionController::class, 'confirm']);
                        Route::post('actions/{uuid}/cancel', [CopilotActionController::class, 'cancel']);
                    });
                });

                Route::middleware(['plan_feature:ai_voice', 'ai_access:voice', 'throttle:ai-voice'])->prefix('voice')->group(function () {
                    Route::post('transcribe', [VoiceController::class, 'transcribe']);
                    Route::post('synthesize', [VoiceController::class, 'synthesize']);
                    Route::post('live/session', [\App\Http\Controllers\AI\VoiceLiveController::class, 'startSession']);
                    Route::post('live/session/{sessionId}/tool-call', [\App\Http\Controllers\AI\VoiceLiveController::class, 'executeToolCall']);
                    Route::post('live/session/{sessionId}/end', [\App\Http\Controllers\AI\VoiceLiveController::class, 'endSession']);
                });
            });
    });
});

Route::post('login', [AuthController::class, 'login'])->name('login');
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');

Route::post(
    '/forgot-password',
    [AuthController::class, 'sendPasswordResetLinkEmail']
)->middleware('throttle:5,1')->name('password.email');

// Route::get(
//     '/email/verify',
//     [AuthController::class, 'sendEmailVerificationNotification']
// )->middleware('throttle:5,1')->name('verification.verify');

Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');

Route::get('front-cms', [SettingAPIController::class, 'getFrontCms']);

Route::post('validate-auth-token', [AuthController::class, 'isValidToken']);

// Signed asynchronous payment gateway webhooks (verified cryptographically per provider)
Route::prefix('webhooks')->group(function () {
    Route::post('stripe', [PaymentWebhookController::class, 'handleStripe'])->name('webhooks.stripe');
    Route::post('paypal', [PaymentWebhookController::class, 'handlePaypal'])->name('webhooks.paypal');
    Route::post('razorpay', [PaymentWebhookController::class, 'handleRazorpay'])->name('webhooks.razorpay');
    Route::post('paystack', [PaymentWebhookController::class, 'handlePaystack'])->name('webhooks.paystack');
});
