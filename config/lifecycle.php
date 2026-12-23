<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Global Data Lifecycle & Transaction Correction Engine
    |--------------------------------------------------------------------------
    |
    | Controls strict non-destructive reversal behavior and optional
    | maker-checker approval gates across all StockMate modules.
    |
    */

    'strict_reverse_enabled' => env('LIFECYCLE_STRICT_REVERSE_ENABLED', true),

    'approval_workflow_enabled' => env('LIFECYCLE_APPROVAL_WORKFLOW_ENABLED', false),

    'approval_expiration_hours' => (int) env('LIFECYCLE_APPROVAL_EXPIRATION_HOURS', 72),

    'require_reason_for_void_reverse' => true,

    'max_reason_length' => 500,

    'audit_sensitive_keys' => [
        'password',
        'remember_token',
        'api_key',
        'secret',
        'webhook_secret',
        'stripe_secret',
        'stripe_key',
        'paypal_secret',
        'paypal_client_id',
        'razorpay_secret',
        'razorpay_key',
        'paystack_secret',
        'token',
        'access_token',
        'refresh_token',
        'authorization',
        'cvv',
        'card_number',
        'pin',
    ],
];
