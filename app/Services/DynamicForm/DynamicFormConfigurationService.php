<?php

namespace App\Services\DynamicForm;

use App\Models\StoreFormFieldSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class DynamicFormConfigurationService
{
    /**
     * Cache TTL in seconds (1 hour).
     */
    protected const CACHE_TTL = 3600;

    /**
     * Get the resolved configuration for a store and form.
     */
    public function getStoreConfiguration(int $storeId, string $formKey): array
    {
        $cacheKey = $this->getCacheKey($storeId, $formKey);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($storeId, $formKey) {
            return $this->resolveConfiguration($storeId, $formKey);
        });
    }

    /**
     * Save configuration for a store and form.
     *
     * @param int $storeId
     * @param string $formKey
     * @param array $fieldsSettings Array of settings keyed by field_key or array of items with field_key
     * @param string|null $tenantId
     * @return array
     */
    public function saveStoreConfiguration(int $storeId, string $formKey, array $fieldsSettings, ?string $tenantId = null): array
    {
        $formDef = DynamicFormFieldRegistry::getFormDefinition($formKey);
        if (!$formDef) {
            throw new \InvalidArgumentException("Form '{$formKey}' is not registered.");
        }

        if (! Schema::hasTable('store_form_field_settings')) {
            throw new \RuntimeException("Database table 'store_form_field_settings' does not exist. Please run migration '2026_11_29_180000_create_store_form_field_settings_table' to persist field settings.");
        }

        foreach ($fieldsSettings as $key => $setting) {
            $fieldKey = is_numeric($key) ? ($setting['field_key'] ?? null) : $key;
            if (!$fieldKey || !DynamicFormFieldRegistry::isValidField($formKey, $fieldKey)) {
                continue;
            }

            $isProtected = DynamicFormFieldRegistry::isProtected($formKey, $fieldKey);

            $isVisible = $isProtected ? true : (bool)($setting['is_visible'] ?? true);
            $isRequired = $isProtected ? true : ($isVisible ? (bool)($setting['is_required'] ?? false) : false);
            $customLabel = !empty($setting['custom_label']) ? trim($setting['custom_label']) : null;
            $helpText = isset($setting['help_text']) ? trim($setting['help_text']) : null;
            $defaultValue = isset($setting['default_value']) ? trim($setting['default_value']) : null;

            StoreFormFieldSetting::updateOrCreate(
                [
                    'store_id' => $storeId,
                    'form_key' => $formKey,
                    'field_key' => $fieldKey,
                ],
                [
                    'tenant_id' => $tenantId,
                    'is_visible' => $isVisible,
                    'is_required' => $isRequired,
                    'custom_label' => $customLabel,
                    'help_text' => $helpText,
                    'default_value' => $defaultValue,
                ]
            );
        }

        $this->clearCache($storeId, $formKey);

        return $this->resolveConfiguration($storeId, $formKey);
    }

    /**
     * Preserve existing database values for hidden fields during entity update.
     *
     * @param string $formKey Registry form key (customer, supplier, product)
     * @param array $input Sanitized input attributes from FormRequest
     * @param \Illuminate\Database\Eloquent\Model|null $existingModel
     * @param int|null $storeId Explicit or resolved store ID
     * @return array Sanitized input with hidden fields preserved
     */
    public function preserveHiddenFields(string $formKey, array $input, ?\Illuminate\Database\Eloquent\Model $existingModel, ?int $storeId = null): array
    {
        if (! $existingModel) {
            return $input;
        }

        $resolvedStoreId = DynamicFormValidationService::resolveStoreId($storeId);
        if (! $resolvedStoreId) {
            return $input;
        }

        $config = $this->getStoreConfiguration($resolvedStoreId, $formKey);
        $fields = $config['fields'] ?? [];

        foreach ($fields as $fieldKey => $fieldConf) {
            // Check if field is explicitly configured as hidden
            if (isset($fieldConf['is_visible']) && ! $fieldConf['is_visible']) {
                // If omitted, null, or empty string in incoming input
                if (! isset($input[$fieldKey]) || $input[$fieldKey] === null || $input[$fieldKey] === '') {
                    // Check if existing model has this attribute
                    if (array_key_exists($fieldKey, $existingModel->getAttributes()) || isset($existingModel->{$fieldKey})) {
                        $input[$fieldKey] = $existingModel->{$fieldKey};
                    }
                }
            }
        }

        return $input;
    }

    /**
     * Reset store form configuration to system defaults.
     */
    public function resetToDefault(int $storeId, string $formKey): array
    {
        if (Schema::hasTable('store_form_field_settings')) {
            StoreFormFieldSetting::where('store_id', $storeId)
                ->where('form_key', $formKey)
                ->delete();
        }

        $this->clearCache($storeId, $formKey);

        return $this->resolveConfiguration($storeId, $formKey);
    }

    /**
     * Clear configuration cache for a store and form.
     */
    public function clearCache(int $storeId, string $formKey): void
    {
        Cache::forget($this->getCacheKey($storeId, $formKey));
    }

    /**
     * Resolve configuration by merging database overrides onto registry defaults.
     */
    protected function resolveConfiguration(int $storeId, string $formKey): array
    {
        $defaults = DynamicFormFieldRegistry::getDefaultSettings($formKey);
        if (empty($defaults)) {
            return [
                'form_key' => $formKey,
                'store_id' => $storeId,
                'fields' => [],
            ];
        }

        $dbSettings = Schema::hasTable('store_form_field_settings')
            ? StoreFormFieldSetting::where('store_id', $storeId)
                ->where('form_key', $formKey)
                ->get()
                ->keyBy('field_key')
            : collect([]);

        $resolvedFields = [];
        foreach ($defaults as $fieldKey => $default) {
            $isProtected = (bool)($default['is_protected'] ?? false);

            if ($dbSettings->has($fieldKey)) {
                $dbItem = $dbSettings->get($fieldKey);
                $resolvedFields[$fieldKey] = [
                    'field_key' => $fieldKey,
                    'label' => $default['label'],
                    'custom_label' => $dbItem->custom_label,
                    'display_label' => $dbItem->custom_label ?: $default['label'],
                    'help_text' => $dbItem->help_text ?? $default['help_text'],
                    'type' => $default['type'],
                    'is_protected' => $isProtected,
                    'is_visible' => $isProtected ? true : (bool)$dbItem->is_visible,
                    'is_required' => $isProtected ? true : (bool)$dbItem->is_required,
                    'default_value' => $dbItem->default_value,
                ];
            } else {
                $resolvedFields[$fieldKey] = [
                    'field_key' => $fieldKey,
                    'label' => $default['label'],
                    'custom_label' => null,
                    'display_label' => $default['label'],
                    'help_text' => $default['help_text'],
                    'type' => $default['type'],
                    'is_protected' => $isProtected,
                    'is_visible' => (bool)$default['is_visible'],
                    'is_required' => (bool)$default['is_required'],
                    'default_value' => null,
                ];
            }
        }

        return [
            'form_key' => $formKey,
            'store_id' => $storeId,
            'fields' => $resolvedFields,
        ];
    }

    /**
     * Generate cache key.
     */
    protected function getCacheKey(int $storeId, string $formKey): string
    {
        return "store_form_config_{$storeId}_{$formKey}";
    }
}
