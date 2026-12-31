<?php

use App\Http\Controllers\API\UserAPIController;
use App\Http\Controllers\BusinessInformationAPIController;
use App\Http\Controllers\Sadmin\CurrencyAPIController;
use App\Http\Controllers\Sadmin\LanguageAPIController;
use App\Http\Controllers\Sadmin\AI\AiBudgetUsageController;
use App\Http\Controllers\Sadmin\AI\AiDashboardController;
use App\Http\Controllers\Sadmin\AI\AiModelController;
use App\Http\Controllers\Sadmin\AI\AiPromptAgentController;
use App\Http\Controllers\Sadmin\AI\AiProviderController;
use App\Http\Controllers\Sadmin\AI\AiRoutingController;
use App\Http\Controllers\Sadmin\AdminAPIController;
use App\Http\Controllers\Sadmin\DashboardAPIController;
use App\Http\Controllers\Sadmin\FaqAPIController;
use App\Http\Controllers\Sadmin\FeatureAPIController;
use App\Http\Controllers\Sadmin\FeatureRegistryController;
use App\Http\Controllers\Sadmin\FrontCMSAPIController;
use App\Http\Controllers\Sadmin\ModuleRegistryController;
use App\Http\Controllers\Sadmin\PartnerAPIController;
use App\Http\Controllers\Sadmin\PaymentOperationsAPIController;
use App\Http\Controllers\Sadmin\PlanAPIController;
use App\Http\Controllers\Sadmin\PrivatePlanOfferAPIController;
use App\Http\Controllers\Sadmin\SadminSettingAPIController;
use App\Http\Controllers\Sadmin\StepAPIController;
use App\Http\Controllers\Sadmin\SubscriptionAPIController;
use App\Http\Controllers\Sadmin\SubscriptionAuditAPIController;
use App\Http\Controllers\Sadmin\SystemBackupController;
use App\Http\Controllers\Sadmin\TenantEntitlementController;
use App\Http\Controllers\API\UniversalDocumentController;
use App\Http\Controllers\API\UniversalReportController;
use App\Http\Controllers\Sadmin\TestimonialAPIController;
use App\Http\Controllers\Sadmin\WhyChooseUsAPIController;
use Illuminate\Support\Facades\Route;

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

Route::middleware(['auth:sanctum', 'verified', 'active_user'])->group(function () {
    Route::get('languages/translation/{language}', [LanguageAPIController::class, 'showTranslation']);
});

Route::middleware(['auth:sanctum', 'role:superadmin', 'verified', 'active_user'])->group(function () {
    Route::post('languages/translation/{language}/update', [LanguageAPIController::class, 'updateTranslation']);
    Route::get('dashboard', [DashboardAPIController::class, 'dashboard']);

    Route::resource('admin-users', AdminAPIController::class);
    Route::post('admin-users/email-verify/{admin_user}', [AdminAPIController::class, 'emailVerify']);
    Route::post('admin-users/status/{admin_user}', [AdminAPIController::class, 'statusUpdate']);
    Route::post('admin-users/{admin_user}/store-limit', [AdminAPIController::class, 'updateStoreLimit']);
    Route::post('admin-users/change-password', [UserAPIController::class, 'changeUserPassword']);

    // Dedicated Super Admin management workflow (Super Admin only)
    Route::get('super-admins', [AdminAPIController::class, 'superAdmins']);
    Route::post('super-admins', [AdminAPIController::class, 'storeSuperAdmin']);
    Route::post('super-admins/{admin_user}/status', [AdminAPIController::class, 'statusUpdate']);
    Route::delete('super-admins/{admin_user}', [AdminAPIController::class, 'destroy']);
    Route::get('plans/dashboard', [PlanAPIController::class, 'dashboard']);
    Route::resource('plans', PlanAPIController::class);
    Route::get('plan-features', [PlanAPIController::class, 'planFeatures']);
    Route::get('plans/default/{plan}', [PlanAPIController::class, 'changeDefaultPlan']);
    Route::post('plans/{plan}/toggle-active', [PlanAPIController::class, 'toggleActive']);
    Route::post('plans/{plan}/toggle-public', [PlanAPIController::class, 'togglePublic']);
    Route::post('change-user-plan', [PlanAPIController::class, 'changeUserPlan']);

    // Private Plan Offers (Super Admin only)
    Route::resource('private-offers', PrivatePlanOfferAPIController::class);
    Route::post('private-offers/{private_offer}/toggle-status', [PrivatePlanOfferAPIController::class, 'toggleStatus']);
    Route::post('private-offers/{private_offer}/assign', [PrivatePlanOfferAPIController::class, 'assignTargets']);
    Route::post('private-offers/{private_offer}/revoke', [PrivatePlanOfferAPIController::class, 'revokeTarget']);

    // currencies route
    Route::resource('currencies', CurrencyAPIController::class);

    // languages route
    Route::resource('languages', LanguageAPIController::class);
    Route::post('languages/{language}/toggle-status', [LanguageAPIController::class, 'toggleStatus']);


    Route::get('settings', [SadminSettingAPIController::class, 'index']);
    Route::post('settings', [SadminSettingAPIController::class, 'update']);
    Route::get('states/{id}', [SadminSettingAPIController::class, 'getStates']);

    //Payment Settings
    Route::get('payment-settings', [SadminSettingAPIController::class, 'getPaymentSettings']);
    Route::post('payment-settings', [SadminSettingAPIController::class, 'updatePaymentSettings']);
    Route::get('mail-settings', [SadminSettingAPIController::class, 'getMailSettings']);
    Route::post('mail-settings/update', [SadminSettingAPIController::class, 'updateMailSettings']);
    Route::post('send-test-email', [SadminSettingAPIController::class, 'sendTestEmail']);

    // Trial Settings
    Route::get('trial-settings', [SadminSettingAPIController::class, 'getTrialSettings']);
    Route::post('trial-settings', [SadminSettingAPIController::class, 'updateTrialSettings']);

    //clear cache route
    Route::get('cache-clear', [SadminSettingAPIController::class, 'clearCache']);

    //Subscription
    Route::get('transactions', [SubscriptionAPIController::class, 'getTransactions']);
    Route::get('cash-payments', [SubscriptionAPIController::class, 'getCashPaymentRequests']);
    Route::get('subscriptions', [SubscriptionAPIController::class, 'getActiveSubscriptions']);
    Route::get('subscriptions/{subscription}', [SubscriptionAPIController::class, 'show'])->name('subscriptions.show');
    Route::post('subscriptions/{subscription}/status', [SubscriptionAPIController::class, 'updateStatus']);
    Route::post('subscriptions/{subscription}/update', [SubscriptionAPIController::class, 'endDateUpdate']);
    Route::post('subscriptions/assign-trial', [SubscriptionAPIController::class, 'assignTrial']);
    Route::post('subscriptions/{subscription}/extend-trial', [SubscriptionAPIController::class, 'extendTrial']);
    Route::post('subscriptions/{subscription}/revoke-trial', [SubscriptionAPIController::class, 'revokeTrial']);
    Route::post('subscriptions/{subscription}/extend-grace', [SubscriptionAPIController::class, 'extendGrace']);
    Route::post('subscriptions/{subscription}/suspend', [SubscriptionAPIController::class, 'suspend']);
    Route::post('subscriptions/{subscription}/reactivate', [SubscriptionAPIController::class, 'reactivate']);
    Route::post('subscriptions/{subscription}/cancel', [SubscriptionAPIController::class, 'cancel']);
    Route::get('subscriptions/{subscription}/history', [SubscriptionAPIController::class, 'history']);

    // Subscription Audit History (Super Admin only - Read Only)
    Route::get('subscription-audit-logs', [SubscriptionAuditAPIController::class, 'index']);
    Route::get('subscription-audit-logs/{subscription_audit_log}', [SubscriptionAuditAPIController::class, 'show']);

    // Payment Operational Review & Auditable Recovery (Super Admin only)
    Route::get('payment-operations/review-queue', [PaymentOperationsAPIController::class, 'reviewQueue']);
    Route::post('payment-operations/webhooks/{webhookEvent}/requeue', [PaymentOperationsAPIController::class, 'requeueWebhook']);
    Route::post('payment-operations/reconciliations/{reconciliation}/resolve', [PaymentOperationsAPIController::class, 'resolveReconciliation']);
    Route::post('payment-operations/lifecycle-events/{lifecycleEvent}/review', [PaymentOperationsAPIController::class, 'markLifecycleReviewed']);

    // Front CMS
    Route::get('hero-section', [FrontCMSAPIController::class, 'getHeroSection']);
    Route::post('hero-section', [FrontCMSAPIController::class, 'updateHeroSection']);

    Route::get('pages', [FrontCMSAPIController::class, 'getPages']);
    Route::post('pages', [FrontCMSAPIController::class, 'updatePages']);

    Route::get('services', [FrontCMSAPIController::class, 'getServices']);
    Route::get('services/{service}', [FrontCMSAPIController::class, 'getService']);
    Route::post('services/{service}', [FrontCMSAPIController::class, 'updateServices']);

    Route::get('contact-us', [FrontCMSAPIController::class, 'contactUs']);
    Route::get('contact-us/{contact}', [FrontCMSAPIController::class, 'deleteContactUs']);

    Route::resource('partners', PartnerAPIController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('business-information', BusinessInformationAPIController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('why-choose-us', WhyChooseUsAPIController::class)->only(['index', 'update']);
    Route::resource('testimonials', TestimonialAPIController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('steps', StepAPIController::class)->only(['index', 'update']);
    Route::resource('features', FeatureAPIController::class)->only(['index', 'update']);
    Route::resource('faqs', FaqAPIController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

    // Super Admin Full System Backup (Phase 2A - Backup & Verification Only)
    Route::get('system-backups', [SystemBackupController::class, 'index'])->name('sadmin.system-backups.index');
    Route::post('system-backups', [SystemBackupController::class, 'store'])->name('sadmin.system-backups.store');
    Route::get('system-backups/{systemBackup}', [SystemBackupController::class, 'show'])->name('sadmin.system-backups.show');
    Route::get('system-backups/{systemBackup}/download', [SystemBackupController::class, 'download'])->name('sadmin.system-backups.download');
    Route::post('system-backups/{systemBackup}/verify', [SystemBackupController::class, 'verify'])->name('sadmin.system-backups.verify');
    Route::delete('system-backups/{systemBackup}', [SystemBackupController::class, 'destroy'])->name('sadmin.system-backups.destroy');

    // Phase 2: Dynamic Module & Feature Registry + Entitlement Overrides
    Route::get('modules', [ModuleRegistryController::class, 'index'])->name('sadmin.modules.index');
    Route::post('modules', [ModuleRegistryController::class, 'store'])->name('sadmin.modules.store');
    Route::put('modules/{saasModule}', [ModuleRegistryController::class, 'update'])->name('sadmin.modules.update');
    Route::patch('modules/{saasModule}/toggle', [ModuleRegistryController::class, 'toggle'])->name('sadmin.modules.toggle');

    Route::get('features', [FeatureRegistryController::class, 'index'])->name('sadmin.features.index');
    Route::post('features', [FeatureRegistryController::class, 'store'])->name('sadmin.features.store');
    Route::put('features/{saasFeature}', [FeatureRegistryController::class, 'update'])->name('sadmin.features.update');
    Route::patch('features/{saasFeature}/toggle', [FeatureRegistryController::class, 'toggle'])->name('sadmin.features.toggle');
    Route::put('features/{saasFeature}/dependencies', [FeatureRegistryController::class, 'syncDependencies'])->name('sadmin.features.dependencies');

    Route::get('plans/{plan}/entitlements', [TenantEntitlementController::class, 'planEntitlements'])->name('sadmin.plans.entitlements.index');
    Route::put('plans/{plan}/entitlements', [TenantEntitlementController::class, 'syncPlanEntitlements'])->name('sadmin.plans.entitlements.update');

    Route::get('tenant-entitlements', [TenantEntitlementController::class, 'index'])->name('sadmin.tenant-entitlements.index');
    Route::post('tenant-entitlements', [TenantEntitlementController::class, 'store'])->name('sadmin.tenant-entitlements.store');
    Route::delete('tenant-entitlements/{tenantEntitlementOverride}', [TenantEntitlementController::class, 'destroy'])->name('sadmin.tenant-entitlements.destroy');

    Route::get('entitlement-audit-logs', [TenantEntitlementController::class, 'auditLogs'])->name('sadmin.entitlement-audit-logs.index');
    Route::post('documents/pdf', [UniversalDocumentController::class, 'generatePdf'])->name('sadmin.documents.pdf');
    Route::post('reports/preview', [UniversalReportController::class, 'preview'])->name('sadmin.reports.preview');
    Route::post('reports/export', [UniversalReportController::class, 'export'])->name('sadmin.reports.export');
    Route::get('reports/templates', [UniversalReportController::class, 'listTemplates'])->name('sadmin.reports.templates.index');
    Route::post('reports/templates', [UniversalReportController::class, 'saveTemplate'])->name('sadmin.reports.templates.store');
    Route::put('reports/templates/{id}', [UniversalReportController::class, 'updateTemplate'])->name('sadmin.reports.templates.update');
    Route::delete('reports/templates/{id}', [UniversalReportController::class, 'deleteTemplate'])->name('sadmin.reports.templates.destroy');

    // StockMate AI Copilot — Super Admin AI Management Control Center
    Route::prefix('ai')->group(function () {
        Route::get('dashboard', [AiDashboardController::class, 'index'])->name('sadmin.ai.dashboard');

        Route::get('providers', [AiProviderController::class, 'index'])->name('sadmin.ai.providers.index');
        Route::post('providers', [AiProviderController::class, 'store'])->name('sadmin.ai.providers.store');
        Route::put('providers/{aiProvider}', [AiProviderController::class, 'update'])->name('sadmin.ai.providers.update');
        Route::patch('providers/{aiProvider}/toggle', [AiProviderController::class, 'toggle'])->name('sadmin.ai.providers.toggle');
        Route::post('providers/{aiProvider}/rotate-key', [AiProviderController::class, 'rotateKey'])->name('sadmin.ai.providers.rotate-key');
        Route::post('providers/{aiProvider}/test', [AiProviderController::class, 'testConnection'])->name('sadmin.ai.providers.test');
        Route::post('providers/{aiProvider}/test-voice', [AiProviderController::class, 'testVoice'])->name('sadmin.ai.providers.test-voice');
        Route::delete('providers/{aiProvider}', [AiProviderController::class, 'destroy'])->name('sadmin.ai.providers.destroy');

        Route::get('models', [AiModelController::class, 'index'])->name('sadmin.ai.models.index');
        Route::post('models', [AiModelController::class, 'store'])->name('sadmin.ai.models.store');
        Route::put('models/{aiModel}', [AiModelController::class, 'update'])->name('sadmin.ai.models.update');
        Route::patch('models/{aiModel}/toggle', [AiModelController::class, 'toggle'])->name('sadmin.ai.models.toggle');
        Route::delete('models/{aiModel}', [AiModelController::class, 'destroy'])->name('sadmin.ai.models.destroy');

        Route::get('routing', [AiRoutingController::class, 'index'])->name('sadmin.ai.routing.index');
        Route::put('routing/route', [AiRoutingController::class, 'updateRoute'])->name('sadmin.ai.routing.update-route');
        Route::put('routing/settings', [AiRoutingController::class, 'updateSettings'])->name('sadmin.ai.routing.update-settings');

        Route::get('prompts-agents', [AiPromptAgentController::class, 'index'])->name('sadmin.ai.prompts-agents.index');
        Route::post('prompts', [AiPromptAgentController::class, 'savePrompt'])->name('sadmin.ai.prompts.store');
        Route::post('prompts/{aiPromptTemplate}/activate', [AiPromptAgentController::class, 'activatePromptVersion'])->name('sadmin.ai.prompts.activate');
        Route::put('agents/{aiAgentConfig}', [AiPromptAgentController::class, 'updateAgent'])->name('sadmin.ai.agents.update');

        Route::get('usage', [AiBudgetUsageController::class, 'usage'])->name('sadmin.ai.usage');
        Route::get('budgets', [AiBudgetUsageController::class, 'budgets'])->name('sadmin.ai.budgets.index');
        Route::post('budgets', [AiBudgetUsageController::class, 'saveBudget'])->name('sadmin.ai.budgets.store');
        Route::delete('budgets/{aiBudgetRule}', [AiBudgetUsageController::class, 'deleteBudget'])->name('sadmin.ai.budgets.destroy');
        Route::get('logs', [AiBudgetUsageController::class, 'logs'])->name('sadmin.ai.logs');

        Route::get('permissions', [\App\Http\Controllers\Sadmin\AI\AiPermissionController::class, 'index'])->name('sadmin.ai.permissions.index');
        Route::put('permissions/roles/{role}', [\App\Http\Controllers\Sadmin\AI\AiPermissionController::class, 'updateRolePermissions'])->whereNumber('role')->name('sadmin.ai.permissions.roles.update');
        Route::put('permissions/users/{user}', [\App\Http\Controllers\Sadmin\AI\AiPermissionController::class, 'updateUserAccess'])->whereNumber('user')->name('sadmin.ai.permissions.users.update');
    });
});
