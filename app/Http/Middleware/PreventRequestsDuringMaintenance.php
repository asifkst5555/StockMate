<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;

class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * The URIs that should be reachable while maintenance mode is enabled.
     *
     * @var array<int, string>
     */
    protected $except = [
        'health',
        'health/*',
        'up',
        'api/health',
        'stockmate/status',
        'stockmate/quiescence-status',
        '_ignition/health-check',
        'terms-and-conditions',
        'privacy-policy',
        'return-policy',
        'faqs',
        'sanctum/csrf-cookie',
        'tenancy/assets*',
        'api/languages',
        'test-quiesce-approved-get*',
    ];
}
