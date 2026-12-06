<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'category',
        'in_app_enabled',
        'email_enabled',
        'push_enabled',
        'digest_frequency',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'in_app_enabled' => 'boolean',
        'email_enabled' => 'boolean',
        'push_enabled' => 'boolean',
    ];

    public const CATEGORIES = [
        SystemNotification::CATEGORY_SALES => [
            'label' => 'Sales & POS',
            'description' => 'Completed sales, deletions, returns, and payment events.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_INVENTORY => [
            'label' => 'Inventory Alerts',
            'description' => 'Low stock, out of stock, stock adjustments, and transfers.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_PURCHASES => [
            'label' => 'Purchases & Suppliers',
            'description' => 'New purchases and purchase returns.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_CUSTOMERS => [
            'label' => 'Customers',
            'description' => 'Important customer account updates.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_FINANCE => [
            'label' => 'Expenses & Finance',
            'description' => 'Expenses, payments, and payment failures.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_USERS => [
            'label' => 'Users & Security',
            'description' => 'New users, role/permission changes, and security alerts.',
            'locked' => true,
        ],
        SystemNotification::CATEGORY_IMPORTS => [
            'label' => 'Imports & Exports',
            'description' => 'Product/stock import and export completion or failure alerts.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_BACKUP => [
            'label' => 'Backups',
            'description' => 'Store backup completion and failure alerts.',
            'locked' => false,
        ],
        SystemNotification::CATEGORY_SUBSCRIPTION => [
            'label' => 'Subscription & Billing',
            'description' => 'Plan renewals, expiry warnings, and quota notices.',
            'locked' => true,
        ],
        SystemNotification::CATEGORY_SYSTEM => [
            'label' => 'System Alerts',
            'description' => 'Important system warnings and background job failures.',
            'locked' => false,
        ],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
