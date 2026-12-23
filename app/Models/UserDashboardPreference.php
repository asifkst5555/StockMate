<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDashboardPreference extends Model
{
    use HasFactory;

    protected $table = 'user_dashboard_preferences';

    public const DATE_RANGE_TODAY = 'today';
    public const DATE_RANGE_YESTERDAY = 'yesterday';
    public const DATE_RANGE_THIS_WEEK = 'this_week';
    public const DATE_RANGE_LAST_WEEK = 'last_week';
    public const DATE_RANGE_THIS_MONTH = 'this_month';
    public const DATE_RANGE_LAST_MONTH = 'last_month';
    public const DATE_RANGE_THIS_YEAR = 'this_year';

    public const ALLOWED_DATE_RANGES = [
        self::DATE_RANGE_TODAY,
        self::DATE_RANGE_YESTERDAY,
        self::DATE_RANGE_THIS_WEEK,
        self::DATE_RANGE_LAST_WEEK,
        self::DATE_RANGE_THIS_MONTH,
        self::DATE_RANGE_LAST_MONTH,
        self::DATE_RANGE_THIS_YEAR,
    ];

    public const ALLOWED_REFRESH_INTERVALS = [0, 30, 60, 300];

    public const LAYOUT_COMFORTABLE = 'comfortable';
    public const LAYOUT_COMPACT = 'compact';

    public const ALLOWED_LAYOUT_DENSITIES = [
        self::LAYOUT_COMFORTABLE,
        self::LAYOUT_COMPACT,
    ];

    public const DEFAULT_VISIBLE_WIDGETS = [
        'kpi_cards' => true,
        'category_shortcuts' => true,
        'profitability_chart' => true,
        'sales_chart' => true,
        'top_selling_products' => true,
        'recent_sales' => true,
        'stock_alerts' => true,
    ];

    protected $fillable = [
        'user_id',
        'default_date_range',
        'remember_last_date_range',
        'last_date_preset',
        'last_start_date',
        'last_end_date',
        'default_warehouse_mode',
        'default_warehouse_id',
        'remember_last_warehouse',
        'auto_refresh_interval',
        'compare_previous_period',
        'layout_density',
        'visible_widgets',
        'store_warehouse_preferences',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'remember_last_date_range' => 'boolean',
        'last_start_date' => 'date:Y-m-d',
        'last_end_date' => 'date:Y-m-d',
        'default_warehouse_id' => 'integer',
        'remember_last_warehouse' => 'boolean',
        'auto_refresh_interval' => 'integer',
        'compare_previous_period' => 'boolean',
        'visible_widgets' => 'array',
        'store_warehouse_preferences' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function defaults(): array
    {
        return [
            'default_date_range' => self::DATE_RANGE_TODAY,
            'remember_last_date_range' => false,
            'last_date_preset' => null,
            'last_start_date' => null,
            'last_end_date' => null,
            'default_warehouse_mode' => 'all',
            'default_warehouse_id' => 'all',
            'remember_last_warehouse' => false,
            'auto_refresh_interval' => 0,
            'compare_previous_period' => false,
            'layout_density' => self::LAYOUT_COMFORTABLE,
            'visible_widgets' => self::DEFAULT_VISIBLE_WIDGETS,
            'store_warehouse_preferences' => [],
        ];
    }
}
