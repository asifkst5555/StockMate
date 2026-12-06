import { useState, useEffect, useCallback } from "react";
import apiBaseURL from "../config/apiConfig";

// Baseline required fields mapping per module matching DynamicFormFieldRegistry defaults
const DEFAULT_REQUIRED_MAP = {
    customer: ["name", "email", "phone", "country", "city", "address"],
    supplier: ["name", "email", "phone", "country", "city", "address"],
    product: [
        "name",
        "code",
        "product_category_id",
        "product_unit",
        "product_cost",
        "product_price",
        "brand_id",
        "barcode_symbol",
    ],
};

// Protected mandatory fields across all modules (cannot be hidden or optional)
const GLOBAL_PROTECTED_FIELDS = [
    "name",
    "code",
    "product_category_id",
    "product_unit",
];

const useFormFieldConfig = (formKey = "customer", storeId = null) => {
    const [fieldsConfig, setFieldsConfig] = useState({});
    const [loading, setLoading] = useState(true);

    const fetchConfig = useCallback(async () => {
        try {
            setLoading(true);
            const query = new URLSearchParams();
            if (formKey) query.append("form_key", formKey);
            if (storeId) query.append("store_id", storeId);

            const response = await apiBaseURL.get(`form-field-settings/config?${query.toString()}`);
            if (response?.data?.data?.fields) {
                setFieldsConfig(response.data.data.fields);
            }
        } catch (error) {
            console.error("Failed to load form field settings:", error);
        } finally {
            setLoading(false);
        }
    }, [formKey, storeId]);

    useEffect(() => {
        fetchConfig();
    }, [fetchConfig]);

    const isVisible = useCallback(
        (fieldKey) => {
            // Protected mandatory fields are always visible
            if (GLOBAL_PROTECTED_FIELDS.includes(fieldKey)) return true;
            if (!fieldsConfig || !fieldsConfig[fieldKey]) return true;
            if (fieldsConfig[fieldKey].is_protected) return true;
            return fieldsConfig[fieldKey].is_visible !== false;
        },
        [fieldsConfig]
    );

    const isRequired = useCallback(
        (fieldKey) => {
            // Protected mandatory fields are always required
            if (GLOBAL_PROTECTED_FIELDS.includes(fieldKey)) return true;

            // If store configuration has resolved and loaded from API
            if (fieldsConfig && fieldsConfig[fieldKey]) {
                if (fieldsConfig[fieldKey].is_protected) return true;
                return !!fieldsConfig[fieldKey].is_required;
            }

            // Fallback during initial loading, API failure, or missing configuration
            const moduleDefaults = DEFAULT_REQUIRED_MAP[formKey] || [];
            return moduleDefaults.includes(fieldKey);
        },
        [fieldsConfig, formKey]
    );

    const getLabel = useCallback(
        (fieldKey, defaultLabel = "") => {
            if (!fieldsConfig || !fieldsConfig[fieldKey]) return defaultLabel;
            return (
                fieldsConfig[fieldKey].custom_label ||
                fieldsConfig[fieldKey].display_label ||
                fieldsConfig[fieldKey].label ||
                defaultLabel
            );
        },
        [fieldsConfig]
    );

    const getHelpText = useCallback(
        (fieldKey) => {
            if (!fieldsConfig || !fieldsConfig[fieldKey]) return "";
            return fieldsConfig[fieldKey].help_text || "";
        },
        [fieldsConfig]
    );

    return {
        fieldsConfig,
        loading,
        isVisible,
        isRequired,
        getLabel,
        getHelpText,
        refetch: fetchConfig,
    };
};

export default useFormFieldConfig;
