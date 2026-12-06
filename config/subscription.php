<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Free Trial Duration (Days)
    |--------------------------------------------------------------------------
    |
    | Initial trial duration granted to newly registered account owners or
    | upon trial initiation. Can be overridden per plan or offer.
    |
    */
    'default_trial_days' => (int) env('SUBSCRIPTION_DEFAULT_TRIAL_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Default Grace Period Duration (Days)
    |--------------------------------------------------------------------------
    |
    | Buffer period following subscription expiration during which operational
    | access continues with renewal warnings before transitioning to read-only.
    |
    */
    'default_grace_period_days' => (int) env('SUBSCRIPTION_DEFAULT_GRACE_DAYS', 5),

    /*
    |--------------------------------------------------------------------------
    | Maximum Allowed Manual Grace Extension (Days)
    |--------------------------------------------------------------------------
    |
    | Upper bound for a single manual grace period extension granted by Super Admin.
    |
    */
    'max_grace_extension_days' => (int) env('SUBSCRIPTION_MAX_GRACE_EXTENSION_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Maximum Allowed Manual Trial Extension (Days)
    |--------------------------------------------------------------------------
    |
    | Upper bound for a single manual trial days grant by Super Admin.
    |
    */
    'max_trial_extension_days' => (int) env('SUBSCRIPTION_MAX_TRIAL_EXTENSION_DAYS', 60),

    /*
    |--------------------------------------------------------------------------
    | Pricing Precision
    |--------------------------------------------------------------------------
    |
    | Decimal precision for calculated payable amounts and proration credits.
    |
    */
    'pricing_precision' => 2,

    /*
    |--------------------------------------------------------------------------
    | Phase 5A: Lifecycle Access Enforcement Feature Flag
    |--------------------------------------------------------------------------
    |
    | When false (default), CheckSubscription preserves legacy binary behavior.
    | When true, CheckSubscription enforces FULL_ACCESS, GRACE_ACCESS,
    | READ_ONLY, and RESTRICTED modes via SubscriptionAccessService.
    |
    */
    'enforce_lifecycle_access' => (bool) env('SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS', false),

    /*
    |--------------------------------------------------------------------------
    | Phase 5B: Subscription Quota Enforcement Feature Flag
    |--------------------------------------------------------------------------
    |
    | When false (default), resource creation preserves existing behavior
    | (StoreLimitService remains active for stores).
    | When true, SubscriptionQuotaService enforces plan_limits across all 7
    | business resources (stores, products, customers, suppliers, warehouses,
    | users, monthly_sales).
    |
    */
    'enforce_quotas' => (bool) env('SUBSCRIPTION_ENFORCE_QUOTAS', false),

    /*
    |--------------------------------------------------------------------------
    | Phase 5C: Automated Subscription Reminders
    |--------------------------------------------------------------------------
    |
    | When false (default), scheduled reminder dispatch is disabled.
    |
    */
    'reminders_enabled'    => (bool) env('SUBSCRIPTION_REMINDERS_ENABLED', false),
    'reminder_timezone'    => env('SUBSCRIPTION_REMINDER_TIMEZONE', 'UTC'),
    'max_reminder_retries' => (int) env('SUBSCRIPTION_MAX_REMINDER_RETRIES', 3),

    /*
    |--------------------------------------------------------------------------
    | Phase 7: SaaS Trial Management Configuration
    |--------------------------------------------------------------------------
    */
    'trial_self_service_enabled' => (bool) env('SUBSCRIPTION_TRIAL_SELF_SERVICE', true),
    'trial_admin_assign_enabled' => (bool) env('SUBSCRIPTION_TRIAL_ADMIN_ASSIGN', true),
    'trial_durations' => [3, 5, 7],
    'trial_allow_repeat' => (bool) env('SUBSCRIPTION_TRIAL_ALLOW_REPEAT', false),
    'trial_requires_plan' => (bool) env('SUBSCRIPTION_TRIAL_REQUIRES_PLAN', true),
];
