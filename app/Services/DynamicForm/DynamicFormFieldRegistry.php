<?php

namespace App\Services\DynamicForm;

class DynamicFormFieldRegistry
{
    /**
     * Complete registry of configurable forms and their fields.
     */
    protected static array $forms = [
        'customer' => [
            'name' => 'Customer Form',
            'description' => 'Customer creation and edit forms (Admin CRUD & POS Modal)',
            'category' => 'People & Parties',
            'fields' => [
                'name' => [
                    'label' => 'Customer Name',
                    'type' => 'text',
                    'is_protected' => true, // Protected mandatory: cannot be hidden or optional
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Full legal or business name of the customer.',
                ],
                'email' => [
                    'label' => 'Email Address',
                    'type' => 'email',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['email', 'max:191'],
                    'help_text' => 'Primary email address for invoices and receipts.',
                ],
                'phone' => [
                    'label' => 'Phone Number',
                    'type' => 'tel',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:50'],
                    'help_text' => 'Primary contact or mobile telephone number.',
                ],
                'dob' => [
                    'label' => 'Date of Birth',
                    'type' => 'date',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['date'],
                    'help_text' => 'Customer date of birth for loyalty or age verification.',
                ],
                'country' => [
                    'label' => 'Country',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:100'],
                    'help_text' => 'Country of residence or registration.',
                ],
                'city' => [
                    'label' => 'City',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:100'],
                    'help_text' => 'City or locality.',
                ],
                'address' => [
                    'label' => 'Address',
                    'type' => 'textarea',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string'],
                    'help_text' => 'Street address or postal delivery line.',
                ],
            ],
        ],
        'supplier' => [
            'name' => 'Supplier Form',
            'description' => 'Supplier creation and edit forms',
            'category' => 'People & Parties',
            'fields' => [
                'name' => [
                    'label' => 'Supplier Name',
                    'type' => 'text',
                    'is_protected' => true, // Protected mandatory: cannot be hidden or optional
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Full legal or business name of the supplier.',
                ],
                'email' => [
                    'label' => 'Email Address',
                    'type' => 'email',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['email', 'max:191'],
                    'help_text' => 'Primary contact or order confirmation email address.',
                ],
                'phone' => [
                    'label' => 'Phone Number',
                    'type' => 'tel',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:50'],
                    'help_text' => 'Primary contact telephone number.',
                ],
                'country' => [
                    'label' => 'Country',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:100'],
                    'help_text' => 'Country of supplier residence or origin.',
                ],
                'city' => [
                    'label' => 'City',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:100'],
                    'help_text' => 'City or locality.',
                ],
                'address' => [
                    'label' => 'Address',
                    'type' => 'textarea',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string'],
                    'help_text' => 'Street address or warehouse dispatch location.',
                ],
            ],
        ],
        'product' => [
            'name' => 'Product Form',
            'description' => 'Product catalog creation and edit forms (Single & Variant items)',
            'category' => 'Catalog & Inventory',
            'fields' => [
                'name' => [
                    'label' => 'Product Name',
                    'type' => 'text',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Product title displayed across POS, catalog and receipts.',
                ],
                'code' => [
                    'label' => 'Product Code / SKU',
                    'type' => 'text',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Unique SKU barcode identifier for scanning and inventory lookup.',
                ],
                'product_category_id' => [
                    'label' => 'Product Category',
                    'type' => 'select',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['integer'],
                    'help_text' => 'Primary category for catalog filtering and POS tabs.',
                ],
                'product_unit' => [
                    'label' => 'Product Unit',
                    'type' => 'select',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['integer'],
                    'help_text' => 'Measurement unit for inventory quantities and ledger tracking.',
                ],
                'product_cost' => [
                    'label' => 'Product Cost',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['numeric', 'min:0'],
                    'help_text' => 'Base purchase unit cost for valuation and margin analysis.',
                ],
                'product_price' => [
                    'label' => 'Product Price',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['numeric', 'min:0'],
                    'help_text' => 'Base selling unit price used during POS checkout and billing.',
                ],
                'showroom_price' => [
                    'label' => 'Showroom Price',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['nullable', 'numeric', 'min:0'],
                    'help_text' => 'Optional showroom selling unit price.',
                ],
                'wholesale_price' => [
                    'label' => 'Wholesale Price',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['nullable', 'numeric', 'min:0'],
                    'help_text' => 'Optional wholesale selling unit price.',
                ],
                'brand_id' => [
                    'label' => 'Brand',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['integer'],
                    'help_text' => 'Manufacturer or brand association.',
                ],
                'barcode_symbol' => [
                    'label' => 'Barcode Symbology',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['integer'],
                    'help_text' => 'Symbology format (e.g. CODE128, CODE39, EAN13). Defaults to CODE128.',
                ],
                'order_tax' => [
                    'label' => 'Order Tax (%)',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['numeric', 'min:0', 'max:100'],
                    'help_text' => 'Applicable sales tax percentage rate.',
                ],
                'tax_type' => [
                    'label' => 'Tax Type',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string'],
                    'help_text' => 'Exclusive or Inclusive tax calculation method.',
                ],
                'notes' => [
                    'label' => 'Notes',
                    'type' => 'textarea',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string'],
                    'help_text' => 'Internal inventory or product description notes.',
                ],
                'stock_alert' => [
                    'label' => 'Stock Alert Threshold',
                    'type' => 'number',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['numeric'],
                    'help_text' => 'Minimum inventory level to trigger low-stock alerts.',
                ],
            ],
        ],
        'expense' => [
            'name' => 'Expense Form',
            'description' => 'Store-level and warehouse expense creation and edit forms',
            'category' => 'Finance & Operations',
            'fields' => [
                'date' => [
                    'label' => 'Date',
                    'type' => 'date',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['required', 'date'],
                    'help_text' => 'Accounting date when the expense occurred.',
                ],
                'title' => [
                    'label' => 'Expense Title',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Optional short description or name for this expense.',
                ],
                'warehouse_id' => [
                    'label' => 'Warehouse',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['integer'],
                    'help_text' => 'Optional warehouse; leave blank for a store-level expense.',
                ],
                'expense_category_id' => [
                    'label' => 'Expense Category',
                    'type' => 'select',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['integer'],
                    'help_text' => 'Primary accounting category for this expense.',
                ],
                'user_id' => [
                    'label' => 'User',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['integer'],
                    'help_text' => 'Optional staff member associated with this expense.',
                ],
                'amount' => [
                    'label' => 'Amount',
                    'type' => 'number',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['required', 'numeric', 'gt:0'],
                    'help_text' => 'Total expense amount in store currency.',
                ],
                'details' => [
                    'label' => 'Details',
                    'type' => 'textarea',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string'],
                    'help_text' => 'Optional remarks, vendor reference, or receipt notes.',
                ],
            ],
        ],
        'warehouse' => [
            'name' => 'Warehouse Form',
            'description' => 'Warehouse creation and edit forms',
            'category' => 'Warehouses & Logistics',
            'fields' => [
                'name' => [
                    'label' => 'Warehouse Name',
                    'type' => 'text',
                    'is_protected' => true,
                    'default_visible' => true,
                    'default_required' => true,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Unique warehouse name displayed across inventory, POS, and transfers.',
                ],
                'code' => [
                    'label' => 'Warehouse Code',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'max:50'],
                    'help_text' => 'Optional short code (auto-uppercased, unique per store).',
                ],
                'warehouse_type' => [
                    'label' => 'Warehouse Type',
                    'type' => 'select',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'in:branch,retail,backroom,distribution,storage,central,pos,godown'],
                    'help_text' => 'Operational classification (defaults to Branch).',
                ],
                'phone' => [
                    'label' => 'Phone Number',
                    'type' => 'tel',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['numeric'],
                    'help_text' => 'Warehouse contact telephone number.',
                ],
                'email' => [
                    'label' => 'Email Address',
                    'type' => 'email',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['email', 'max:191'],
                    'help_text' => 'Optional warehouse contact email address.',
                ],
                'address' => [
                    'label' => 'Address',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'max:500'],
                    'help_text' => 'Street address, floor, or loading dock details.',
                ],
                'city' => [
                    'label' => 'City',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'City or locality where the warehouse operates.',
                ],
                'zip_code' => [
                    'label' => 'Zip Code',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['numeric'],
                    'help_text' => 'Optional postal or ZIP code.',
                ],
                'country' => [
                    'label' => 'Country',
                    'type' => 'text',
                    'is_protected' => false,
                    'default_visible' => true,
                    'default_required' => false,
                    'rules' => ['string', 'max:191'],
                    'help_text' => 'Country of warehouse location.',
                ],
            ],
        ],
    ];

    /**
     * Get all registered forms.
     */
    public static function getAllForms(): array
    {
        return self::$forms;
    }

    /**
     * Get metadata for all registered forms (without field details).
     */
    public static function getFormsList(): array
    {
        $list = [];
        foreach (self::$forms as $key => $form) {
            $list[] = [
                'key' => $key,
                'name' => $form['name'],
                'description' => $form['description'] ?? '',
                'category' => $form['category'] ?? 'General',
                'field_count' => count($form['fields'] ?? []),
            ];
        }
        return $list;
    }

    /**
     * Get definition of a specific form.
     */
    public static function getFormDefinition(string $formKey): ?array
    {
        return self::$forms[$formKey] ?? null;
    }

    /**
     * Get definition of a specific field.
     */
    public static function getFieldDefinition(string $formKey, string $fieldKey): ?array
    {
        return self::$forms[$formKey]['fields'][$fieldKey] ?? null;
    }

    /**
     * Check if a field is marked as protected (cannot be hidden or optional).
     */
    public static function isProtected(string $formKey, string $fieldKey): bool
    {
        $field = self::getFieldDefinition($formKey, $fieldKey);
        return $field ? (bool)($field['is_protected'] ?? false) : false;
    }

    /**
     * Check if form and field key exist in the registry.
     */
    public static function isValidField(string $formKey, string $fieldKey): bool
    {
        return isset(self::$forms[$formKey]['fields'][$fieldKey]);
    }

    /**
     * Get baseline default configuration for a form.
     */
    public static function getDefaultSettings(string $formKey): array
    {
        $form = self::getFormDefinition($formKey);
        if (!$form) {
            return [];
        }

        $defaults = [];
        foreach ($form['fields'] as $fieldKey => $field) {
            $defaults[$fieldKey] = [
                'field_key' => $fieldKey,
                'label' => $field['label'],
                'custom_label' => null,
                'help_text' => $field['help_text'] ?? null,
                'type' => $field['type'],
                'is_protected' => (bool)($field['is_protected'] ?? false),
                'is_visible' => (bool)($field['default_visible'] ?? true),
                'is_required' => (bool)($field['default_required'] ?? false),
                'default_value' => null,
            ];
        }

        return $defaults;
    }
}
